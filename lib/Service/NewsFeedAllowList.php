<?php

/**
 * NewsFeedAllowList
 *
 * Decides whether a news feed host may be fetched (the allowed-websites list
 * for the fetch purpose, then the legacy news host list) and says why a
 * blocked feed was blocked. Split out of NewsWidgetService.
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
 * The feed allow-list check and the reasons a feed was blocked.
 *
 * @spec openspec/specs/news-widget/spec.md
 */
class NewsFeedAllowList {

	/**
	 * IAppConfig key for the JSON-encoded allow-list of feed hostnames.
	 */
	private const CONFIG_KEY_ALLOWED_HOSTS = 'news_widget_allowed_feed_hosts';

	/**
	 * Constructor.
	 *
	 * @param FeedFetchTools $fetch Holds the shared URL safety validator.
	 * @param IAppConfig     $appConfig Reads the allowed-websites settings.
	 */
	public function __construct(
		private readonly FeedFetchTools $fetch,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether the supplied URL's hostname passes the allowed websites
	 * (REQ-ASET-021): under Allow all every feed passes the list check, under
	 * Allow none none does. Under Only this list a host on the allowed
	 * websites with purpose fetch passes, else the feed list decides; an
	 * empty feed list still means all hosts (REQ-NEWS-006). The egress guard
	 * runs on every fetch whatever the mode.
	 *
	 * @param string $url Candidate feed URL.
	 *
	 * @return boolean True when the host is allowed.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 * @spec openspec/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-behind-a-mode-req-aset-021
	 */
	public function checkAllowList(string $url): bool {
		$sites = new AllowedSitesService(appConfig: $this->appConfig);
		$mode  = $sites->mode();
		if ($mode === AllowedSitesService::MODE_ALL) {
			return true;
		}

		if ($mode === AllowedSitesService::MODE_NONE) {
			return false;
		}

		$host = strtolower(string: (string) parse_url(url: $url, component: PHP_URL_HOST));
		if ($host !== '' && in_array(needle: $host, haystack: $sites->hostsFor(purpose: AllowedSitesService::PURPOSE_FETCH), strict: true) === true) {
			return true;
		}

		return $this->fetch->urlValidator->checkAllowList(
			url: $url,
			appId: Application::APP_ID,
			configKey: self::CONFIG_KEY_ALLOWED_HOSTS
		);
	}//end checkAllowList()

	/**
	 * The failed feeds that the mode, the list or the egress guard refused,
	 * each with its host and reason (REQ-ASET-023).
	 *
	 * @param array<int, string> $failedUrls The feeds that failed.
	 *
	 * @return array<int, array{host: string, reason: string}>
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
	 */
	public function blockedFeeds(array $failedUrls): array {
		$reasons = new BlockedSiteReason(appConfig: $this->appConfig);
		$blocked = [];
		foreach ($failedUrls as $url) {
			$entry = $reasons->reasonFor(url: $url, listPasses: $this->checkAllowList(url: $url));
			if ($entry !== null) {
				$blocked[] = $entry;
			}
		}

		return $blocked;
	}//end blockedFeeds()
}//end class
