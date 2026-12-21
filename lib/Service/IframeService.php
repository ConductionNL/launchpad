<?php

/**
 * IframeService
 *
 * Server-side allow-list enforcement for the `iframe` dashboard widget
 * (REQ-IFRAME-002, REQ-IFRAME-003). Mirrors {@see LiveTileService}'s
 * `url`-mode allow-list shape: a JSON array of hostnames stored under
 * `iframe_allowed_hosts` (IAppConfig), enforced FAIL-CLOSED — an empty or
 * missing list permits NO host, never "allow all" (REQ-IFRAME-002 "Allow-
 * list default is empty and denies all").
 *
 * This is the single source of truth the CSP contribution
 * ({@see \OCA\LaunchPad\Listener\CspListener}) and the save-time /
 * render-time validation both read from, so a host removed from the list
 * is refused everywhere in one place (REQ-IFRAME-002 "Host removed after
 * configuration is refused at render").
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Allow-list validation + CSP-source-of-truth for the `iframe` widget.
 *
 * @spec openspec/specs/iframe-embed-widget/spec.md
 */
class IframeService {

	/**
	 * IAppConfig key — JSON array of hostnames permitted as embed targets.
	 * FAIL-CLOSED: empty or missing means NO host is permitted
	 * (REQ-IFRAME-002).
	 *
	 * @var string
	 */
	public const CONFIG_KEY_ALLOWED_HOSTS = 'iframe_allowed_hosts';

	/**
	 * Sandbox token(s) an author can never grant — the frame must not be
	 * able to navigate the host page (REQ-IFRAME-004 "the sandbox MUST
	 * NEVER include allow-top-navigation"). Matched as a prefix so both
	 * `allow-top-navigation` and `allow-top-navigation-by-user-activation`
	 * are blocked.
	 *
	 * @var string
	 */
	private const FORBIDDEN_SANDBOX_PREFIX = 'allow-top-navigation';

	/**
	 * The sandbox tokens an author may toggle. Anything outside this set
	 * (including any `allow-top-navigation*` variant) is stripped, never
	 * merely flagged, so a malformed/tampered payload can't slip a
	 * forbidden token through (REQ-IFRAME-004).
	 *
	 * @var array<int,string>
	 */
	private const PERMITTED_SANDBOX_TOKENS = [
		'allow-scripts',
		'allow-same-origin',
		'allow-forms',
		'allow-popups',
		'allow-popups-to-escape-sandbox',
		'allow-presentation',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Admin config: allow-listed hosts.
	 * @param IClientService $clientService HTTP client used for the server-side framability probe.
	 * @param LoggerInterface $logger Logger for probe failures.
	 * @param PublicAddressGuard|null $guard The public address check for the probe under Allow all; null uses DNS.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IClientService $clientService,
		private readonly LoggerInterface $logger,
		private readonly ?PublicAddressGuard $guard = null,
	) {
	}//end __construct()

	/**
	 * Server-side check of whether a URL can actually be framed
	 * (REQ-IFRAME-003 "graceful degradation"). The browser cannot reliably
	 * distinguish an `X-Frame-Options: DENY` / `frame-ancestors 'none'`
	 * refusal from a normal cross-origin embed — both leave the iframe's
	 * `contentDocument` null — so the client cannot detect the block on its
	 * own. This performs a server-side request and inspects the target's
	 * framing headers, letting the widget render the fallback card up front
	 * instead of a permanently blank frame.
	 *
	 * FAIL-CLOSED on the allow-list: a host not on `iframe_allowed_hosts` is
	 * never fetched and reports `framable: false`. Network/parse failures
	 * report `framable: false` with the corresponding reason — a target we
	 * cannot verify is treated as un-framable rather than gambling on a
	 * blank frame.
	 *
	 * @param string $url The candidate embed URL.
	 *
	 * @return array{framable: bool, reason: string} Whether the URL may be framed and why.
	 *
	 * @spec openspec/specs/iframe-embed-widget/spec.md
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-allow-all-never-reaches-the-servers-own-network-req-aset-023
	 */
	public function checkFramable(string $url): array {
		$refusal = $this->probeRefusal(url: $url);
		if ($refusal !== null) {
			return ['framable' => false, 'reason' => $refusal];
		}

		$response = $this->probeResponse(url: $url);
		if ($response === null) {
			return ['framable' => false, 'reason' => 'unreachable'];
		}

		$xfo = strtolower(string: trim(string: (string)$response->getHeader('X-Frame-Options')));
		if ($this->xfoRefusesFraming(xfo: $xfo) === true) {
			return ['framable' => false, 'reason' => 'x_frame_options'];
		}

		$csp = strtolower(string: (string)$response->getHeader('Content-Security-Policy'));
		if ($this->cspRefusesFraming(csp: $csp) === true) {
			return ['framable' => false, 'reason' => 'frame_ancestors'];
		}

		return ['framable' => true, 'reason' => 'ok'];
	}//end checkFramable()

	/**
	 * Request a URL for its headers only, or null when it cannot be reached.
	 *
	 * @param string $url The embed URL, already allowed.
	 *
	 * @return IResponse|null The response, or null when the request failed.
	 */
	private function probeResponse(string $url): ?IResponse {
		try {
			return $this->clientService->newClient()->get(
				uri: $url,
				options: [
					'timeout' => 8,
					'connect_timeout' => 5,
					'allow_redirects' => false,
					'nextcloud' => ['allow_local_address' => EgressGuard::mayReachPrivate(appConfig: $this->appConfig)],
					// Never surface upstream bodies; we only need the headers.
					'headers' => ['Accept' => 'text/html'],
				]
			);
		} catch (Throwable $exception) {
			$this->logger->info(
				message: 'IframeService: framable check could not reach target, treating as un-framable',
				context: ['app' => Application::APP_ID, 'exception' => $exception->getMessage()]
			);
			return null;
		}
	}//end probeResponse()

	/**
	 * Why the framable probe may not request a URL, or null when it may: the
	 * embed allow-list, the Allow all public-host rule (REQ-ASET-023) and the
	 * egress guard (REQ-ASET-022).
	 *
	 * @param string $url The candidate embed URL.
	 *
	 * @return string|null The refusal reason, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-allow-all-never-reaches-the-servers-own-network-req-aset-023
	 */
	private function probeRefusal(string $url): ?string {
		// The probe is a server-side request: under Allow all an unlisted
		// host must be public (REQ-ASET-023).
		$refusal = $this->refusalOf(url: $url) ?? (new HostAllowList(
			appConfig: $this->appConfig,
			configKey: self::CONFIG_KEY_ALLOWED_HOSTS,
			purpose: AllowedSitesService::PURPOSE_EMBED,
			guard: $this->guard
		))->refusal(url: $url);
		if ($refusal !== null) {
			return $refusal;
		}

		// The probe is a server-side request: it passes the egress guard in
		// every mode and follows no redirect (REQ-ASET-022).
		$blocked = (new EgressGuard())->refusal(url: $url, reachPrivate: EgressGuard::mayReachPrivate(appConfig: $this->appConfig));
		if ($blocked !== null) {
			$this->logger->info(
				message: 'IframeService: framable check refused: '.(string) parse_url(url: $url, component: PHP_URL_HOST).': '.$blocked,
				context: ['app' => Application::APP_ID]
			);
		}

		return $blocked;
	}//end probeRefusal()

	/**
	 * Whether an `X-Frame-Options` header value refuses our frame.
	 *
	 * Any XFO value refuses: `DENY` outright, and `SAMEORIGIN` /`ALLOW-FROM`
	 * too, because the embedding LaunchPad page is always a different origin
	 * than the target.
	 *
	 * @param string $xfo The lower-cased, trimmed header value (`''` if absent).
	 *
	 * @return bool True when the header refuses framing.
	 */
	private function xfoRefusesFraming(string $xfo): bool {
		if ($xfo === '') {
			return false;
		}

		return str_contains(haystack: $xfo, needle: 'deny') === true
			|| str_contains(haystack: $xfo, needle: 'sameorigin') === true
			|| str_contains(haystack: $xfo, needle: 'allow-from') === true;
	}//end xfoRefusesFraming()

	/**
	 * Whether a `Content-Security-Policy` header's `frame-ancestors`
	 * directive refuses our frame.
	 *
	 * `frame-ancestors 'none'` refuses all framing. A `'self'` or a host-list
	 * that does not name our origin also refuses us; since LaunchPad embeds
	 * arbitrary third parties, anything other than a wildcard is treated as a
	 * refusal (fail-closed).
	 *
	 * @param string $csp The lower-cased header value (`''` if absent).
	 *
	 * @return bool True when the directive refuses framing.
	 */
	private function cspRefusesFraming(string $csp): bool {
		$matches = [];
		if ($csp === '' || preg_match(pattern: '/frame-ancestors\s+([^;]*)/', subject: $csp, matches: $matches) !== 1) {
			return false;
		}

		$directive = trim(string: $matches[1]);
		if ($directive !== '' && $directive !== '*' && str_contains(haystack: $directive, needle: 'http') === false) {
			return true;
		}

		return str_contains(haystack: $directive, needle: "'none'") === true;
	}//end cspRefusesFraming()

	/**
	 * Validate a candidate iframe placement config at save time
	 * (REQ-IFRAME-002 "rejected at save time"). FAIL-CLOSED: a URL whose
	 * host is not on the (possibly empty) allow-list is always rejected.
	 *
	 * @param array<string,mixed> $config The candidate `{url, title, height, aspect, sandbox}` config.
	 *
	 * @return string[] Validation error codes; empty when the config is valid.
	 *
	 * @spec openspec/specs/iframe-embed-widget/spec.md
	 */
	public function validateConfig(array $config): array {
		$errors = [];
		$url = trim(string: (string)($config['url'] ?? ''));

		if ($url === '') {
			$errors[] = 'url_required';
		} elseif ($this->hasValidScheme(url: $url) === false) {
			$errors[] = 'invalid_url';
		} elseif ($this->isHostAllowed(url: $url) === false) {
			// FAIL-CLOSED — never "allow all" on an empty/missing list.
			$errors[] = 'host_not_allowed';
		}

		if (trim(string: (string)($config['title'] ?? '')) === '') {
			// REQ-IFRAME-004 "Accessible frame title" — an iframe with no
			// title cannot expose one to screen readers.
			$errors[] = 'title_required';
		}

		$sandbox = $config['sandbox'] ?? [];
		if (is_array(value: $sandbox) === true && $this->containsForbiddenSandboxToken(tokens: $sandbox) === true) {
			$errors[] = 'forbidden_sandbox_token';
		}

		return $errors;
	}//end validateConfig()

	/**
	 * Whether a candidate URL's host is currently allow-listed
	 * (REQ-IFRAME-002 / used at render time to refuse a placement whose
	 * host was later removed from the list).
	 *
	 * @param string $url The URL to check.
	 *
	 * @return boolean True only when the host is explicitly allow-listed.
	 *
	 * @spec openspec/specs/iframe-embed-widget/spec.md
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	public function isHostAllowed(string $url): bool {
		$host = parse_url(url: $url, component: PHP_URL_HOST);
		if (is_string(value: $host) === false || $host === '') {
			return false;
		}

		// Allow all embeds every https page; the frame loads in the reader's
		// browser, so no address check applies here (REQ-ASET-022).
		if ($this->sitesMode() === AllowedSitesService::MODE_ALL) {
			return strtolower(string: (string)parse_url(url: $url, component: PHP_URL_SCHEME)) === 'https';
		}

		$needle = strtolower(string: $host);
		foreach ($this->getAllowedHosts() as $allowed) {
			if (strtolower(string: $allowed) === $needle) {
				return true;
			}
		}

		return false;
	}//end isHostAllowed()

	/**
	 * Why the mode and the list refuse to embed a URL (REQ-ASET-023), or
	 * null when they allow it: `blocked-none` under Allow none, otherwise
	 * `blocked-list`.
	 *
	 * @param string $url The candidate embed URL.
	 *
	 * @return string|null `blocked-none`, `blocked-list`, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
	 */
	public function refusalOf(string $url): ?string {
		if ($this->isHostAllowed(url: $url) === true) {
			return null;
		}

		if ($this->sitesMode() === AllowedSitesService::MODE_NONE) {
			return AllowedSitesService::REASON_SITES_NONE;
		}

		return AllowedSitesService::REASON_HOST_NOT_ALLOWED;
	}//end refusalOf()

	/**
	 * The full admin-configured allow-list, decoded and normalised. Empty
	 * (never null) when the config key is missing/blank/malformed —
	 * FAIL-CLOSED (REQ-IFRAME-002, REQ-IFRAME-003 "Non-allow-listed hosts
	 * are never added").
	 *
	 * Also holds the allowed websites with purpose embed (REQ-ASET-021).
	 *
	 * @return string[] Lower-case-safe hostnames (original casing preserved), deduplicated.
	 *
	 * @spec openspec/specs/iframe-embed-widget/spec.md
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 */
	public function getAllowedHosts(): array {
		return (new HostAllowList(
			appConfig: $this->appConfig,
			configKey: self::CONFIG_KEY_ALLOWED_HOSTS,
			purpose: AllowedSitesService::PURPOSE_EMBED
		))->hosts();
	}//end getAllowedHosts()

	/**
	 * The allowed websites mode (REQ-ASET-022), for the CSP.
	 *
	 * @return string `all`, `none` or `list`.
	 *
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/iframe-embed-widget/spec.md#requirement-req-iframe-003-contribute-allow-listed-hosts-to-the-frame-src-csp
	 */
	public function sitesMode(): string {
		return (new AllowedSitesService(appConfig: $this->appConfig))->mode();
	}//end sitesMode()

	/**
	 * Strip any forbidden token (defence-in-depth — the config form never
	 * offers `allow-top-navigation*`, but a save request is not required
	 * to have gone through the form) and any token outside the permitted
	 * set from a candidate sandbox token list.
	 *
	 * @param mixed $tokens The candidate sandbox token list.
	 *
	 * @return string[] The sanitised token list.
	 *
	 * @spec openspec/specs/iframe-embed-widget/spec.md
	 */
	public function sanitiseSandboxTokens(mixed $tokens): array {
		if (is_array(value: $tokens) === false) {
			return [];
		}

		$clean = [];
		foreach ($tokens as $token) {
			if (is_string(value: $token) === false) {
				continue;
			}

			if (str_starts_with(haystack: $token, needle: self::FORBIDDEN_SANDBOX_PREFIX) === true) {
				continue;
			}

			if (in_array(needle: $token, haystack: self::PERMITTED_SANDBOX_TOKENS, strict: true) === true) {
				$clean[] = $token;
			}
		}

		return array_values(array: array_unique(array: $clean));
	}//end sanitiseSandboxTokens()

	/**
	 * Whether a candidate sandbox token list contains a forbidden token
	 * (REQ-IFRAME-004).
	 *
	 * @param array<int,mixed> $tokens The candidate sandbox token list.
	 *
	 * @return boolean
	 */
	private function containsForbiddenSandboxToken(array $tokens): bool {
		foreach ($tokens as $token) {
			if (is_string(value: $token) === true
				&& str_starts_with(haystack: $token, needle: self::FORBIDDEN_SANDBOX_PREFIX) === true
			) {
				return true;
			}
		}

		return false;
	}//end containsForbiddenSandboxToken()

	/**
	 * Validate a URL's scheme is `http` or `https`.
	 *
	 * @param string $url The URL to check.
	 *
	 * @return boolean
	 */
	private function hasValidScheme(string $url): bool {
		$scheme = strtolower(string: (string)parse_url(url: $url, component: PHP_URL_SCHEME));
		return in_array(needle: $scheme, haystack: ['http', 'https'], strict: true);
	}//end hasValidScheme()
}//end class
