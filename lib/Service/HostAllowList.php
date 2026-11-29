<?php

/**
 * HostAllowList
 *
 * The fail-closed outbound host allow-list and the http(s) scheme check
 * shared by the services that fetch admin-configured URLs.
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
use OCP\IAppConfig;

/**
 * One admin-configured list of hosts an outbound request may reach: a JSON
 * list stored under an app config key. FAIL-CLOSED: an empty, missing, or
 * unparseable list permits NO host — the admin must explicitly opt hosts in.
 *
 * @spec openspec/specs/service-health-ping/spec.md
 */
final class HostAllowList {
	/**
	 * Constructor
	 *
	 * @param IAppConfig $appConfig The app config holding the list.
	 * @param string     $configKey The config key of the list.
	 * @param string     $purpose   The purpose on the allowed-websites list
	 *                              (`embed` or `fetch`) whose hosts this list
	 *                              also admits; '' for none (REQ-ASET-021).
	 * @param PublicAddressGuard|null $guard The public address check
	 *                              under Allow all (REQ-ASET-023); null
	 *                              uses DNS.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly string $configKey,
		private readonly string $purpose = '',
		private readonly ?PublicAddressGuard $guard = null,
	) {
	}//end __construct()

	/**
	 * Whether a URL's scheme is `http` or `https`.
	 *
	 * @param string $url The URL to check.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/service-health-ping/spec.md
	 */
	public static function hasHttpScheme(string $url): bool {
		$scheme = strtolower(string: (string)parse_url(url: $url, component: PHP_URL_SCHEME));
		return in_array(needle: $scheme, haystack: ['http', 'https'], strict: true);
	}//end hasHttpScheme()

	/**
	 * Whether a URL may be reached: {@see self::refusal()} gives no reason.
	 *
	 * @param string $url The URL to check.
	 *
	 * @return boolean True only when the host is allowed.
	 *
	 * @spec openspec/specs/service-health-ping/spec.md
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	public function permits(string $url): bool {
		return $this->refusal(url: $url) === null;
	}//end permits()

	/**
	 * Why a URL may not be reached, or null when it may.
	 *
	 * A list without a purpose keeps its own rule: only its hosts pass. A list
	 * with a purpose follows the allowed websites mode (REQ-ASET-022): under
	 * Allow none nothing passes, its own hosts included (`sites_none`); a host
	 * on this list or on the allowed websites for the purpose passes under
	 * Only this list and Allow all (listing it is the administrator's explicit
	 * choice); under Allow all any other `https` URL passes only when its host
	 * is public (REQ-ASET-023, `private_address`).
	 *
	 * @param string $url The URL to check.
	 *
	 * @return string|null `sites_none`, `host_not_allowed`, `private_address`, or null.
	 *
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-a-refused-website-says-why-req-aset-024
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-allow-all-never-reaches-the-servers-own-network-req-aset-023
	 */
	public function refusal(string $url): ?string {
		$host = parse_url(url: $url, component: PHP_URL_HOST);
		if (is_string(value: $host) === false || $host === '') {
			return AllowedSitesService::REASON_HOST_NOT_ALLOWED;
		}

		$sites = new AllowedSitesService(appConfig: $this->appConfig);
		$mode  = AllowedSitesService::MODE_LIST;
		if ($this->purpose !== '') {
			$mode = $sites->mode();
		}

		if ($mode === AllowedSitesService::MODE_NONE) {
			return AllowedSitesService::REASON_SITES_NONE;
		}

		// FAIL-CLOSED — no configured list means no host is allowed.
		$decoded = json_decode(json: $this->rawList(), associative: true);
		if (is_array(value: $decoded) === true && $this->listsHost(allowed: $decoded, host: $host) === true) {
			return null;
		}

		if ($this->purpose === '') {
			return AllowedSitesService::REASON_HOST_NOT_ALLOWED;
		}

		if (in_array(needle: strtolower(string: $host), haystack: $sites->hostsFor(purpose: $this->purpose), strict: true) === true) {
			return null;
		}

		if ($mode !== AllowedSitesService::MODE_ALL) {
			return AllowedSitesService::REASON_HOST_NOT_ALLOWED;
		}

		if (strtolower(string: (string)parse_url(url: $url, component: PHP_URL_SCHEME)) !== 'https') {
			return AllowedSitesService::REASON_HOST_NOT_ALLOWED;
		}

		if (($this->guard ?? new PublicAddressGuard())->isPublicHost(host: $host) === false) {
			return AllowedSitesService::REASON_PRIVATE_ADDRESS;
		}

		return null;
	}//end refusal()

	/**
	 * The hosts on the list: trimmed, deduplicated, non-string and blank
	 * entries dropped, then the allowed-websites hosts for this list's
	 * purpose. Empty when nothing is configured, and for a list with a
	 * purpose under Allow none.
	 *
	 * @return string[]
	 *
	 * @spec openspec/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	public function hosts(): array {
		if ($this->purpose !== ''
			&& (new AllowedSitesService(appConfig: $this->appConfig))->mode() === AllowedSitesService::MODE_NONE
		) {
			// Allow none admits no host, the merged per-feature lists included (REQ-ASET-022).
			return [];
		}

		$hosts = $this->ownHosts();
		if ($this->purpose !== '') {
			$hosts = array_merge($hosts, (new AllowedSitesService(appConfig: $this->appConfig))->hostsFor(purpose: $this->purpose));
		}

		return array_values(array: array_unique(array: $hosts));
	}//end hosts()

	/**
	 * The hosts stored under this list's own config key.
	 *
	 * @return string[]
	 */
	private function ownHosts(): array {
		$decoded = json_decode(json: $this->rawList(), associative: true);
		if (is_array(value: $decoded) === false) {
			return [];
		}

		$hosts = [];
		foreach ($decoded as $entry) {
			if (is_string(value: $entry) === true && trim(string: $entry) !== '') {
				$hosts[] = trim(string: $entry);
			}
		}

		return $hosts;
	}//end ownHosts()

	/**
	 * The stored JSON list, '' when unset.
	 *
	 * @return string The raw list.
	 */
	private function rawList(): string {
		return $this->appConfig->getValueString(
			app: Application::APP_ID,
			key: $this->configKey,
			default: ''
		);
	}//end rawList()

	/**
	 * Whether a decoded list carries the host (case-insensitive); non-string
	 * entries never match.
	 *
	 * @param array<mixed> $allowed The decoded list.
	 * @param string       $host    The URL's host.
	 *
	 * @return boolean
	 */
	private function listsHost(array $allowed, string $host): bool {
		$needle = strtolower(string: $host);
		foreach ($allowed as $entry) {
			if (is_string(value: $entry) === true && strtolower(string: $entry) === $needle) {
				return true;
			}
		}

		return false;
	}//end listsHost()
}//end class
