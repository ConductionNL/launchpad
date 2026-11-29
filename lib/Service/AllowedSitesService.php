<?php

/**
 * AllowedSitesService
 *
 * One admin list of the outside websites launchpad may embed or fetch from,
 * each host with its purpose (REQ-ASET-021).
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
use OCA\LaunchPad\Exception\InvalidAllowedSiteException;
use OCP\IAppConfig;

/**
 * Reads and stores `allowed_sites`: a JSON list of `{host, embed, fetch}`.
 *
 * Embed allows a host for the embedded page widget and for images from
 * outside; fetch allows it for live tiles, health pings and external calendar
 * feeds. Reading is FAIL-CLOSED: an unset, empty or unparseable list allows
 * nothing, and an entry for one purpose never allows the other.
 *
 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
 */
class AllowedSitesService {

	/**
	 * IAppConfig key: the JSON list of allowed sites.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'allowed_sites';

	/**
	 * Purpose: embed a page or show an image from the host.
	 *
	 * @var string
	 */
	public const PURPOSE_EMBED = 'embed';

	/**
	 * Purpose: fetch data from the host (live tile, health ping, calendar feed).
	 *
	 * @var string
	 */
	public const PURPOSE_FETCH = 'fetch';

	/**
	 * IAppConfig key: the mode of the allowed websites (REQ-ASET-022).
	 *
	 * @var string
	 */
	public const MODE_KEY = 'allowed_sites_mode';

	/**
	 * Mode: every https host is allowed, within the public address guard.
	 *
	 * @var string
	 */
	public const MODE_ALL = 'all';

	/**
	 * Mode: no outside host is allowed, listed or not.
	 *
	 * @var string
	 */
	public const MODE_NONE = 'none';

	/**
	 * Mode: only the hosts on the list (REQ-ASET-021). Unset reads this.
	 *
	 * @var string
	 */
	public const MODE_LIST = 'list';

	/**
	 * The three modes.
	 *
	 * @var string[]
	 */
	public const MODES = [self::MODE_ALL, self::MODE_NONE, self::MODE_LIST];

	/**
	 * Refusal reason: the mode is Allow none (REQ-ASET-024).
	 *
	 * @var string
	 */
	public const REASON_SITES_NONE = 'sites_none';

	/**
	 * Refusal reason: the host is not on the list for the purpose.
	 *
	 * @var string
	 */
	public const REASON_HOST_NOT_ALLOWED = 'host_not_allowed';

	/**
	 * Refusal reason: the host is on the server's own network (REQ-ASET-023).
	 *
	 * @var string
	 */
	public const REASON_PRIVATE_ADDRESS = 'private_address';

	/**
	 * A bare lower-case hostname: no scheme, path, port or wildcard.
	 *
	 * @var string
	 */
	private const HOST_PATTERN = '~^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$~';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Holds the list.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The mode of the allowed websites. No stored mode (every install from
	 * before REQ-ASET-022) and an unknown value read Only this list, so an
	 * upgrade changes nothing.
	 *
	 * @return string `all`, `none` or `list`.
	 *
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	public function mode(): string {
		$mode = $this->appConfig->getValueString(app: Application::APP_ID, key: self::MODE_KEY, default: '');
		if (in_array(needle: $mode, haystack: [self::MODE_ALL, self::MODE_NONE], strict: true) === true) {
			return $mode;
		}

		return self::MODE_LIST;
	}//end mode()

	/**
	 * Whether a mode has been stored at all (the install step only sets one
	 * on an install that has none).
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	public function hasStoredMode(): bool {
		return $this->appConfig->getValueString(app: Application::APP_ID, key: self::MODE_KEY, default: '') !== '';
	}//end hasStoredMode()

	/**
	 * Store the mode. The list is kept whatever the mode.
	 *
	 * @param mixed $mode `all`, `none` or `list`.
	 *
	 * @return string The stored mode.
	 *
	 * @throws InvalidAllowedSiteException When the mode is not one of the three.
	 *
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	public function setMode(mixed $mode): string {
		if (in_array(needle: $mode, haystack: self::MODES, strict: true) === false) {
			throw new InvalidAllowedSiteException(message: 'Choose Allow all, Allow none or Only this list.');
		}

		$this->appConfig->setValueString(app: Application::APP_ID, key: self::MODE_KEY, value: $mode);

		return $mode;
	}//end setMode()

	/**
	 * The stored sites, each `{host, embed, fetch}`. Entries that are not a
	 * valid site are left out; empty when the list is unset or unparseable.
	 *
	 * @return list<array{host: string, embed: bool, fetch: bool}>
	 *
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 */
	public function getSites(): array {
		$raw     = $this->appConfig->getValueString(app: Application::APP_ID, key: self::CONFIG_KEY, default: '');
		$decoded = json_decode(json: $raw, associative: true);
		if (is_array(value: $decoded) === false) {
			return [];
		}

		$sites = [];
		foreach ($decoded as $entry) {
			$site = $this->readStoredSite(entry: $entry);
			if ($site !== null) {
				$sites[$site['host']] = $this->mergeSite(existing: $sites[$site['host']] ?? null, site: $site);
			}
		}

		return array_values(array: $sites);
	}//end getSites()

	/**
	 * The hosts allowed for one purpose, lower case.
	 *
	 * @param string $purpose `embed` or `fetch`; anything else allows nothing.
	 *
	 * @return string[]
	 *
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 */
	public function hostsFor(string $purpose): array {
		if (in_array(needle: $purpose, haystack: [self::PURPOSE_EMBED, self::PURPOSE_FETCH], strict: true) === false) {
			return [];
		}

		$hosts = [];
		foreach ($this->getSites() as $site) {
			if ($site[$purpose] === true) {
				$hosts[] = $site['host'];
			}
		}

		return $hosts;
	}//end hostsFor()

	/**
	 * Whether a URL's host is allowed for a purpose (case-insensitive, exact).
	 *
	 * @param string $url     The URL to check.
	 * @param string $purpose `embed` or `fetch`.
	 *
	 * @return bool True when the mode allows the URL for that purpose.
	 *
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	public function permits(string $url, string $purpose): bool {
		return $this->refusal(url: $url, purpose: $purpose) === null;
	}//end permits()

	/**
	 * Why the allowed websites refuse a URL for a purpose, or null when they
	 * allow it (REQ-ASET-024). Under Allow all every `https` URL with a host
	 * passes here; a server-side request also runs {@see PublicAddressGuard}
	 * (REQ-ASET-023, done by {@see HostAllowList::refusal()}).
	 *
	 * @param string $url     The URL to check.
	 * @param string $purpose `embed` or `fetch`; anything else allows nothing.
	 *
	 * @return string|null `sites_none`, `host_not_allowed`, or null.
	 *
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-a-refused-website-says-why-req-aset-024
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	public function refusal(string $url, string $purpose): ?string {
		if (in_array(needle: $purpose, haystack: [self::PURPOSE_EMBED, self::PURPOSE_FETCH], strict: true) === false) {
			return self::REASON_HOST_NOT_ALLOWED;
		}

		$listed = in_array(needle: (new SiteRefusal())->hostOf(url: $url), haystack: $this->hostsFor(purpose: $purpose), strict: true);

		return (new SiteRefusal())->forMode(mode: $this->mode(), url: $url, listed: $listed);
	}//end refusal()

	/**
	 * Replace the list. Every host is normalised (lower case, scheme, path and
	 * port dropped); a host listed twice keeps both purposes.
	 *
	 * @param mixed $sites The submitted list of `{host, embed, fetch}`.
	 *
	 * @return list<array{host: string, embed: bool, fetch: bool}> The stored list.
	 *
	 * @throws InvalidAllowedSiteException When an entry is not a site with a host and a purpose.
	 *
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 */
	public function setSites(mixed $sites): array {
		if (is_array(value: $sites) === false) {
			throw new InvalidAllowedSiteException(message: 'The allowed websites must be a list.');
		}

		$clean = [];
		foreach ($sites as $entry) {
			$site = $this->readSubmittedSite(entry: $entry);
			if ($site !== null) {
				$clean[$site['host']] = $this->mergeSite(existing: $clean[$site['host']] ?? null, site: $site);
			}
		}

		$clean = array_values(array: $clean);
		$this->store(sites: $clean);

		return $clean;
	}//end setSites()

	/**
	 * Add hosts for one purpose to the stored list, keeping what is there.
	 * Entries that do not normalise to a host are skipped.
	 *
	 * @param string[] $hosts   The hosts to add.
	 * @param string   $purpose `embed` or `fetch`.
	 *
	 * @return int The number of hosts that gained the purpose.
	 *
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 */
	public function addHosts(array $hosts, string $purpose): int {
		$sites = [];
		foreach ($this->getSites() as $site) {
			$sites[$site['host']] = $site;
		}

		$added = 0;
		foreach ($hosts as $raw) {
			if (is_string(value: $raw) === false) {
				continue;
			}

			$host = self::normaliseHost(raw: $raw);
			if ($host === null || ($sites[$host][$purpose] ?? false) === true) {
				continue;
			}

			$sites[$host] = $this->mergeSite(
				existing: $sites[$host] ?? null,
				site: [
					'host'  => $host,
					'embed' => $purpose === self::PURPOSE_EMBED,
					'fetch' => $purpose === self::PURPOSE_FETCH,
				]
			);
			$added++;
		}

		if ($added > 0) {
			$this->store(sites: array_values(array: $sites));
		}

		return $added;
	}//end addHosts()

	/**
	 * Replace the hosts that carry one purpose, keeping the other purpose of
	 * every site; a site left with no purpose leaves the list. This backs the
	 * `/api/admin/image-hosts` alias of the Embed list (REQ-IMG-006), so an
	 * entry must be a bare host name: a scheme, path, port, wildcard or space
	 * is refused rather than stripped.
	 *
	 * @param mixed  $hosts   The submitted host names.
	 * @param string $purpose `embed` or `fetch`.
	 *
	 * @return string[] The hosts that carry the purpose after the change.
	 *
	 * @throws InvalidAllowedSiteException When the list or an entry is not a host name.
	 *
	 * @spec openspec/changes/admin-security-tab/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
	 */
	public function setHostsFor(mixed $hosts, string $purpose): array {
		if (is_array(value: $hosts) === false
			|| in_array(needle: $purpose, haystack: [self::PURPOSE_EMBED, self::PURPOSE_FETCH], strict: true) === false
		) {
			throw new InvalidAllowedSiteException(message: 'The hosts must be a list of host names.');
		}

		$wanted = [];
		foreach ($hosts as $raw) {
			if (is_string(value: $raw) === false) {
				throw new InvalidAllowedSiteException(message: 'The hosts must be a list of host names.');
			}

			$host = strtolower(string: trim(string: $raw));
			if ($host === '') {
				continue;
			}

			if (preg_match(pattern: self::HOST_PATTERN, subject: $host) !== 1) {
				throw new InvalidAllowedSiteException(
					message: sprintf('"%s" is not a host name. Enter a host such as www.example.com, without https:// or a path.', trim(string: $raw))
				);
			}

			$wanted[$host] = true;
		}//end foreach

		$sites = [];
		foreach ($this->getSites() as $site) {
			$site[$purpose] = isset($wanted[$site['host']]);
			unset($wanted[$site['host']]);
			if ($site['embed'] === true || $site['fetch'] === true) {
				$sites[] = $site;
			}
		}

		foreach (array_keys(array: $wanted) as $host) {
			$sites[] = [
				'host'  => $host,
				'embed' => $purpose === self::PURPOSE_EMBED,
				'fetch' => $purpose === self::PURPOSE_FETCH,
			];
		}

		$this->store(sites: $sites);

		return $this->hostsFor(purpose: $purpose);
	}//end setHostsFor()

	/**
	 * Normalise an entered host: trimmed, lower case, without scheme, path,
	 * query or port. Null when what is left is not a host name.
	 *
	 * @param string $raw The entered value, e.g. `https://App.PowerBI.com/x`.
	 *
	 * @return string|null The host, e.g. `app.powerbi.com`.
	 *
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 */
	public static function normaliseHost(string $raw): ?string {
		$value = strtolower(string: trim(string: $raw));
		$value = (string)preg_replace(pattern: '~^[a-z][a-z0-9+.-]*://~', replacement: '', subject: $value);
		$value = (string)preg_replace(pattern: '~[/?#].*$~', replacement: '', subject: $value);
		$value = (string)preg_replace(pattern: '~:[0-9]{1,5}$~', replacement: '', subject: $value);

		if ($value === '' || preg_match(pattern: self::HOST_PATTERN, subject: $value) !== 1) {
			return null;
		}

		return $value;
	}//end normaliseHost()

	/**
	 * A stored entry as a site, or null when it is not one.
	 *
	 * @param mixed $entry The decoded entry.
	 *
	 * @return array{host: string, embed: bool, fetch: bool}|null
	 */
	private function readStoredSite(mixed $entry): ?array {
		if (is_array(value: $entry) === false || is_string(value: $entry['host'] ?? null) === false) {
			return null;
		}

		$host  = self::normaliseHost(raw: $entry['host']);
		$embed = ($entry['embed'] ?? false) === true;
		$fetch = ($entry['fetch'] ?? false) === true;
		if ($host === null || ($embed === false && $fetch === false)) {
			return null;
		}

		return ['host' => $host, 'embed' => $embed, 'fetch' => $fetch];
	}//end readStoredSite()

	/**
	 * A submitted entry as a site; null for an entry with a blank host.
	 *
	 * @param mixed $entry The submitted entry.
	 *
	 * @return array{host: string, embed: bool, fetch: bool}|null
	 *
	 * @throws InvalidAllowedSiteException When the entry is not a site with a host and a purpose.
	 */
	private function readSubmittedSite(mixed $entry): ?array {
		if (is_array(value: $entry) === false || is_string(value: $entry['host'] ?? null) === false) {
			throw new InvalidAllowedSiteException(message: 'Every allowed website needs a host and a purpose.');
		}

		if (trim(string: $entry['host']) === '') {
			return null;
		}

		$host = self::normaliseHost(raw: $entry['host']);
		if ($host === null) {
			throw new InvalidAllowedSiteException(
				message: sprintf('"%s" is not a host name. Enter a host such as www.example.com.', trim(string: $entry['host']))
			);
		}

		$embed = ($entry['embed'] ?? false) === true;
		$fetch = ($entry['fetch'] ?? false) === true;
		if ($embed === false && $fetch === false) {
			throw new InvalidAllowedSiteException(
				message: sprintf('Choose whether %s may be embedded, fetched from, or both.', $host)
			);
		}

		return ['host' => $host, 'embed' => $embed, 'fetch' => $fetch];
	}//end readSubmittedSite()

	/**
	 * Merge two entries for the same host: either purpose is kept.
	 *
	 * @param array{host: string, embed: bool, fetch: bool}|null $existing The entry so far.
	 * @param array{host: string, embed: bool, fetch: bool}      $site     The entry to add.
	 *
	 * @return array{host: string, embed: bool, fetch: bool}
	 */
	private function mergeSite(?array $existing, array $site): array {
		if ($existing === null) {
			return $site;
		}

		return [
			'host'  => $site['host'],
			'embed' => $existing['embed'] || $site['embed'],
			'fetch' => $existing['fetch'] || $site['fetch'],
		];
	}//end mergeSite()

	/**
	 * Write the list.
	 *
	 * @param list<array{host: string, embed: bool, fetch: bool}> $sites The sites.
	 *
	 * @return void
	 */
	private function store(array $sites): void {
		$this->appConfig->setValueString(
			app: Application::APP_ID,
			key: self::CONFIG_KEY,
			value: json_encode(value: $sites, flags: JSON_THROW_ON_ERROR)
		);
	}//end store()
}//end class
