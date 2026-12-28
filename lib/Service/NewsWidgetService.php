<?php

/**
 * NewsWidgetService
 *
 * Fetches, parses, sanitises, and merges RSS / Atom feed items for the
 * LaunchPad news widget (REQ-NEWS-001..011). The `background-job-feed-refresh`
 * sibling change is not yet on this branch — per REQ-NEWS-004 the widget
 * gracefully degrades to synchronous on-demand fetches and caches the
 * raw feed payload via Nextcloud's `ICache` for `news_widget_feed_cache_ttl_seconds`
 * (default 3600s).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Service for fetching, parsing, merging, deduplicating, sanitising, and
 * filtering RSS / Atom feed items for the news widget.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Combines feed
 *     fetching, parsing (RSS + Atom), allow-listing, sanitisation,
 *     deduplication, sorting, caching and graceful-degradation logic in
 *     one cohesive unit. Splitting into multiple services would
 *     fragment the REQ-NEWS-001..011 contract across files without
 *     reducing the surface that the news-widget capability has to
 *     present to callers.
 */
class NewsWidgetService {

	/**
	 * Hard ceiling on the per-request item count. Server-side cap that
	 * enforces a safety rail regardless of client-supplied `limit` —
	 * see design D4 in `openspec/changes/news-widget/design.md`.
	 */
	private const HARD_ITEM_CEILING = 200;

	/**
	 * IAppConfig key for the JSON-encoded allow-list of feed hostnames.
	 */
	private const CONFIG_KEY_ALLOWED_HOSTS = 'news_widget_allowed_feed_hosts';

	/**
	 * Gets one feed's raw body, cached and size-capped.
	 *
	 * @var NewsFeedPayloadFetcher|null Built on first use.
	 */
	private ?NewsFeedPayloadFetcher $payloadFetcher = null;

	/**
	 * Reads a placement's news configuration (REQ-NEWS-002).
	 *
	 * @var NewsWidgetConfigReader|null Built on first use.
	 */
	private ?NewsWidgetConfigReader $configReader = null;

	/**
	 * Parses RSS and Atom feeds into items (REQ-NEWS-003).
	 *
	 * @var NewsFeedParser|null Built on first use.
	 */
	private ?NewsFeedParser $feedParser = null;

	/**
	 * Constructor.
	 *
	 * @param WidgetPlacementMapper $placementMapper Resolves placements by id.
	 * @param FeedFetchTools        $fetch The HTTP client service, cache factory, URL validator and
	 *                                     connection reporter.
	 * @param IAppConfig            $appConfig Reads admin settings: `news_widget_feed_cache_ttl_seconds` and
	 *                                         `news_widget_allowed_feed_hosts`.
	 * @param LoggerInterface       $logger PSR logger.
	 * @param MetadataService|null  $metadata Reads a dashboard's metadata for the placement's metadata filter;
	 *                                        without it a configured filter never matches.
	 * @param DashboardMapper|null  $dashboards Resolves the placement's dashboard to its uuid.
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md#requirement-req-lp-conn-003-launchpad-reports-what-its-outbound-calls-met
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly FeedFetchTools $fetch,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ?MetadataService $metadata=null,
		private readonly ?DashboardMapper $dashboards=null,
	) {
	}//end __construct()

	/**
	 * Resolve a placement and return the merged + sanitised feed items
	 * for it. Honours the placement's metadata filter — when the filter
	 * does not match, an empty array is returned without performing any
	 * HTTP fetch (REQ-NEWS-007).
	 *
	 * @param integer $placementId Placement entity id.
	 * @param integer $limit Max items to return; clamped to
	 *                       [1, HARD_ITEM_CEILING].
	 *
	 * @return array{
	 *     items: array<int, array<string, mixed>>,
	 *     feedsFailed: int,
	 *     failedUrls: array<int, string>
	 * }
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function getItemsForPlacement(int $placementId, int $limit = 10): array {
		$clamped = $this->clampLimit(limit: $limit);
		$placement = $this->findPlacement(placementId: $placementId);
		if ($placement === null) {
			return $this->emptyResponse();
		}

		$config = $this->extractNewsConfig(placement: $placement);

		// REQ-NEWS-007: if a metadata filter is configured and does not
		// match the dashboard, short-circuit before any feed fetch.
		if ($config['metadataFilter'] !== null
			&& $this->checkMetadataFilter(
				dashboardId: (int)$placement->getDashboardId(),
				metadataFilter: $config['metadataFilter']
			) === false
		) {
			return $this->emptyResponse();
		}

		return $this->fetchAndMergeFeeds(feedUrls: $config['feedUrls'], limit: $clamped);
	}//end getItemsForPlacement()

	/**
	 * The placement with this id, or null when it does not exist or cannot
	 * be read (logged).
	 *
	 * @param integer $placementId Placement entity id.
	 *
	 * @return WidgetPlacement|null
	 */
	private function findPlacement(int $placementId): ?WidgetPlacement {
		try {
			return $this->placementMapper->find(id: $placementId);
		} catch (DoesNotExistException $e) {
			return null;
		} catch (Throwable $e) {
			$this->logger->warning(
				message: 'NewsWidget: failed to resolve placement ' . $placementId,
				context: ['exception' => $e]
			);
			return null;
		}
	}//end findPlacement()

	/**
	 * Parse the placement's persisted JSON content into the canonical
	 * news config shape, applying defaults where fields are missing or
	 * malformed (REQ-NEWS-002).
	 *
	 * @param WidgetPlacement $placement The placement whose
	 *                                   `styleConfig` JSON column carries
	 *                                   the news widget configuration.
	 *
	 * @return array{
	 *     feedUrls: array<int, string>,
	 *     layout: string,
	 *     itemLimit: int,
	 *     showThumbnails: bool,
	 *     showSummary: bool,
	 *     summaryMaxChars: int,
	 *     dateFormat: string,
	 *     metadataFilter: array{fieldKey: string, value: string}|null
	 * }
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function extractNewsConfig(WidgetPlacement $placement): array {
		$this->configReader ??= new NewsWidgetConfigReader();
		return $this->configReader->read(placement: $placement);
	}//end extractNewsConfig()

	/**
	 * Fetch each URL (cache-first), parse, merge, deduplicate, sort, and
	 * cap at $limit items. Failures of individual URLs are tolerated;
	 * the response carries a count + list of failed URLs so the UI can
	 * surface a corner badge (REQ-NEWS-008 / REQ-NEWS-010).
	 *
	 * @param array<int, string> $feedUrls List of feed URLs (already
	 *                                     sanitised against http(s) by
	 *                                     {@see extractNewsConfig()}).
	 * @param integer $limit Hard cap on returned item count
	 *                       (already clamped).
	 *
	 * @return array{
	 *     items: array<int, array<string, mixed>>,
	 *     feedsFailed: int,
	 *     failedUrls: array<int, string>,
	 *     blocked?: array<int, array{host: string, reason: string}>
	 * }
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
	 */
	public function fetchAndMergeFeeds(array $feedUrls, int $limit = 10): array {
		if ($feedUrls === []) {
			return $this->emptyResponse();
		}

		$collected = $this->collectFeedItems(feedUrls: $feedUrls);

		$result = [
			'items' => $this->rankItems(items: $collected['items'], limit: $limit),
			'feedsFailed' => count(value: $collected['failedUrls']),
			// No array_values(): failedUrls is already a list.
			'failedUrls' => $collected['failedUrls'],
		];
		$blocked = $this->blockedFeeds(failedUrls: $collected['failedUrls']);
		if ($blocked !== []) {
			$result['blocked'] = $blocked;
		}

		return $result;
	}//end fetchAndMergeFeeds()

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
	private function blockedFeeds(array $failedUrls): array {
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

	/**
	 * Fetch and parse every feed URL in order, tolerating failures.
	 *
	 * @param array<int, string> $feedUrls List of feed URLs.
	 *
	 * @return array{items: array<int, array<string, mixed>>, failedUrls: array<int, string>}
	 */
	private function collectFeedItems(array $feedUrls): array {
		$allItems = [];
		$failedUrls = [];
		foreach ($feedUrls as $url) {
			$parsed = $this->fetchFeedItems(url: $url);
			if ($parsed === null) {
				$failedUrls[] = $url;
				continue;
			}

			array_push($allItems, ...$parsed);
		}

		return ['items' => $allItems, 'failedUrls' => $failedUrls];
	}//end collectFeedItems()

	/**
	 * Deduplicate, sort newest first and cap the merged items.
	 *
	 * @param array<int, array<string, mixed>> $items Merged items.
	 * @param integer $limit Hard cap on returned item count.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rankItems(array $items, int $limit): array {
		$deduped = $this->deduplicateItems(items: $items);
		$sorted = $this->sortItemsByDate(items: $deduped);

		return array_slice(array: $sorted, offset: 0, length: $limit);
	}//end rankItems()

	/**
	 * Guard, fetch and parse one feed URL.
	 *
	 * @param string $url Feed URL.
	 *
	 * @return array<int, array<string, mixed>>|null Parsed items, or null
	 *                                               when the feed failed.
	 */
	private function fetchFeedItems(string $url): ?array {
		if ($this->isFeedUrlAccepted(url: $url) === false) {
			return null;
		}

		$this->payloadFetcher ??= new NewsFeedPayloadFetcher(fetch: $this->fetch, appConfig: $this->appConfig, logger: $this->logger);
		$payload = $this->payloadFetcher->fetchFeedPayload(url: $url);
		if ($payload === null) {
			return null;
		}

		try {
			return $this->parseRssFeed(feedContent: $payload, sourceUrl: $url, sourceTitle: $url);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: 'NewsWidget: feed parse failed for ' . $url,
				context: ['exception' => $e]
			);
			return null;
		}
	}//end fetchFeedItems()

	/**
	 * Whether a feed URL passes the SSRF guard and the admin allow-list,
	 * logging the reason when it does not.
	 *
	 * C1: SSRF guard — reject non-HTTPS, private IPs, and any host not in
	 * the admin allow-list (default-deny when list is non-empty; open when
	 * list is empty per REQ-NEWS-006).
	 *
	 * @param string $url Feed URL.
	 *
	 * @return boolean True when the URL may be fetched.
	 */
	private function isFeedUrlAccepted(string $url): bool {
		if ($this->fetch->urlValidator->isSafe(url: $url) === false) {
			$this->logger->warning(
				message: 'NewsWidget: URL rejected by SSRF guard',
				context: ['url' => $url]
			);
			return false;
		}

		if ($this->checkAllowList(url: $url) === false) {
			$this->logger->warning(
				message: 'NewsWidget: URL skipped by allow-list',
				context: ['url' => $url]
			);
			return false;
		}

		return true;
	}//end isFeedUrlAccepted()

	/**
	 * Parse a raw feed payload (RSS 2.0 or Atom 1.0) into the canonical
	 * item shape. Items without a guid receive a synthetic
	 * `sha1(title|pubDate|sourceUrl)` identifier (REQ-NEWS-003).
	 *
	 * @param string $feedContent Raw XML payload.
	 * @param string $sourceUrl URL the payload was fetched from.
	 * @param string $sourceTitle Display name for the feed; replaced by
	 *                            the channel/feed title when present.
	 *
	 * @return array<int, array<string, mixed>> Parsed items.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function parseRssFeed(string $feedContent, string $sourceUrl, string $sourceTitle): array {
		$this->feedParser ??= new NewsFeedParser(logger: $this->logger);
		return $this->feedParser->parse(feedContent: $feedContent, sourceUrl: $sourceUrl, sourceTitle: $sourceTitle);
	}//end parseRssFeed()

	/**
	 * Deduplicate parsed items by `guid`, keeping the first occurrence
	 * (REQ-NEWS-003).
	 *
	 * @param array<int, array<string, mixed>> $items Items to dedupe.
	 *
	 * @return array<int, array<string, mixed>> Deduped items.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function deduplicateItems(array $items): array {
		$seen = [];
		$out = [];
		foreach ($items as $item) {
			// Items missing a guid bypass the dedupe map but still flow
			// through so we don't lose them; the synthetic guid in
			// normaliseRssItem / normaliseAtomEntry ensures this path is
			// rarely hit.
			$guid = self::itemGuid(item: $item);
			if ($guid !== '' && isset($seen[$guid]) === true) {
				continue;
			}

			if ($guid !== '') {
				$seen[$guid] = true;
			}

			$out[] = $item;
		}

		return $out;
	}//end deduplicateItems()

	/**
	 * An item's guid as a string, or '' when it has none.
	 *
	 * @param array<string, mixed> $item Item.
	 *
	 * @return string
	 */
	private static function itemGuid(array $item): string {
		if (isset($item['guid']) === true) {
			return (string)$item['guid'];
		}

		return '';
	}//end itemGuid()

	/**
	 * Sort items by ISO 8601 `pubDate`, descending (newest first).
	 * Items with an invalid or missing pubDate sink to the end, in
	 * input order, so the visible feed never silently drops them.
	 *
	 * @param array<int, array<string, mixed>> $items Items to sort.
	 *
	 * @return array<int, array<string, mixed>> Sorted items.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function sortItemsByDate(array $items): array {
		$sortable = $items;
		usort(array: $sortable, callback: (new NewsItemDateOrder())->compare(...));

		return $sortable;
	}//end sortItemsByDate()

	/**
	 * Allow-list the small set of inline tags safe to render inside a
	 * feed item summary, strip everything else, and force `rel` on
	 * surviving anchor tags (REQ-NEWS-005).
	 *
	 * @param string $html Raw summary HTML from a feed item.
	 *
	 * @return string Sanitised summary HTML.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function sanitiseSummaryHtml(string $html): string {
		return (new NewsSummarySanitiser())->sanitise(html: $html);
	}//end sanitiseSummaryHtml()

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
	 * Whether the dashboard's metadata value for the filter's field equals
	 * the filter's value (REQ-NEWS-007). A field the dashboard has no value
	 * for is null and never matches; so does a dashboard that cannot be
	 * read, or a service built without the metadata store.
	 *
	 * @param integer $dashboardId The dashboard whose
	 *                             metadata to consult.
	 * @param array{fieldKey: string, value: string} $metadataFilter The filter to apply.
	 *
	 * @return boolean True when the filter passes (allow fetch); false otherwise.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function checkMetadataFilter(int $dashboardId, array $metadataFilter): bool {
		if ($this->metadata === null || $this->dashboards === null) {
			return false;
		}

		try {
			$uuid   = (string)$this->dashboards->find(id: $dashboardId)->getUuid();
			$values = $this->metadata->getMetadataForDashboard(dashboardUuid: $uuid);
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: 'News widget: dashboard metadata unreadable, metadata filter fails',
				context: ['app' => Application::APP_ID, 'dashboardId' => $dashboardId, 'exception' => $exception->getMessage()]
			);
			return false;
		}

		$actual = ($values[$metadataFilter['fieldKey']] ?? null);
		return $actual !== null && (string)$actual === $metadataFilter['value'];
	}//end checkMetadataFilter()

	/**
	 * Clamp a caller-requested `limit` to the supported range [1, 200].
	 * The hard ceiling guards against runaway feeds. Out-of-range values
	 * collapse to the closer bound rather than returning an error so the
	 * widget always renders something.
	 *
	 * @param integer $limit Caller-requested limit.
	 *
	 * @return integer Clamped limit.
	 */
	private function clampLimit(int $limit): int {
		if ($limit < 1) {
			return 1;
		}

		return min(self::HARD_ITEM_CEILING, $limit);
	}//end clampLimit()


	/**
	 * Canonical empty response so callers don't repeat the literal.
	 *
	 * @return array{
	 *     items: array<int, array<string, mixed>>,
	 *     feedsFailed: int,
	 *     failedUrls: array<int, string>
	 * }
	 */
	private function emptyResponse(): array {
		return [
			'items' => [],
			'feedsFailed' => 0,
			'failedUrls' => [],
		];
	}//end emptyResponse()
}//end class
