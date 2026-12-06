<?php

/**
 * LiveTileBlockedSite
 *
 * Whether a live tile's website is refused, and why (REQ-ASET-023): by the
 * mode and the list before anything is read, or by the egress guard when a
 * fetch failed. The tile then answers the reason and the host, no value.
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

/**
 * The refusal of a live tile in `url` mode, as `{reason, host}`.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
 */
final class LiveTileBlockedSite {
	/**
	 * Constructor.
	 *
	 * @param HostAllowList     $allowList The tile's allow-list (its own key and the Fetch websites).
	 * @param BlockedSiteReason $reasons   Names a refusal by the egress guard.
	 */
	public function __construct(
		private readonly HostAllowList $allowList,
		private readonly BlockedSiteReason $reasons,
	) {
	}//end __construct()

	/**
	 * The refusal by the mode or the list, or null.
	 *
	 * @param array<string,mixed> $config The placement's resolved config.
	 *
	 * @return array{reason: string, host: string}|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
	 */
	public function byList(array $config): ?array {
		$url = $this->urlOf(config: $config);
		if ($url === '') {
			return null;
		}

		$reason = $this->allowList->refusal(url: $url);
		if ($reason === null) {
			return null;
		}

		return ['reason' => $reason, 'host' => (string) parse_url(url: $url, component: PHP_URL_HOST)];
	}//end byList()

	/**
	 * The refusal by the egress guard, or null.
	 *
	 * @param array<string,mixed> $config The placement's resolved config.
	 *
	 * @return array{reason: string, host: string}|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
	 */
	public function byGuard(array $config): ?array {
		$url = $this->urlOf(config: $config);
		if ($url === '') {
			return null;
		}

		$entry = $this->reasons->reasonFor(url: $url, listPasses: true);
		if ($entry === null) {
			return null;
		}

		return ['reason' => $entry['reason'], 'host' => $entry['host']];
	}//end byGuard()

	/**
	 * The direct URL of a tile in `url` mode with an http(s) address; '' otherwise.
	 *
	 * @param array<string,mixed> $config The placement's resolved config.
	 *
	 * @return string
	 */
	private function urlOf(array $config): string {
		$url = trim(string: (string) ($config['url'] ?? ''));
		if ((string) ($config['sourceMode'] ?? 'url') !== 'url' || preg_match(pattern: '~^https?://[^/?#]~i', subject: $url) !== 1) {
			return '';
		}

		return $url;
	}//end urlOf()
}//end class
