<?php

/**
 * LaunchPadSearchProvider
 *
 * Nextcloud unified-search provider that surfaces LaunchPad dashboards,
 * text-display widget content, and dashboard metadata-field values to
 * the global Ctrl+K / Cmd+K search bar.
 *
 * Implements REQ-SRCH-001..012:
 *  - REQ-SRCH-001 — provider registration with id `launchpad`, order 50
 *  - REQ-SRCH-002 — case-insensitive substring match on dashboard
 *    name and description
 *  - REQ-SRCH-003 — text-display widget content match against the
 *    `styleConfig` JSON column with `{type:'text', content:{text:…}}`
 *  - REQ-SRCH-004 — metadata field value match (graceful degradation
 *    when no metadata is configured / capability disabled)
 *  - REQ-SRCH-005 — permission filtering via the canonical
 *    `DashboardService::getVisibleToUser()` boundary which already
 *    layers the `permissions` capability and publication-state filter
 *  - REQ-SRCH-006 — result entries carry title / subline / icon /
 *    resource URL with deep-link hash for widget matches
 *  - REQ-SRCH-007 — per-bucket cap of 10 entries
 *  - REQ-SRCH-008 — every user-facing string runs through `IL10N`
 *  - REQ-SRCH-009 — empty term and no-match return
 *    `SearchResult::complete()` with an empty array (never throws)
 *  - REQ-SRCH-010 — single in-memory pass over the user's visible set
 *    keeps the response under the unified-search budget
 *  - REQ-SRCH-011 — result URLs target the workspace page with a
 *    `#dashboard/{uuid}` (and optional `;widget={placementId}`) hash
 *    so the SPA can deep-link without a separate redirect route
 *  - REQ-SRCH-012 — `getOrder()` returns 50, mid-range priority
 *
 * @category  Search
 * @package   OCA\LaunchPad\Search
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

namespace OCA\LaunchPad\Search;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\MetadataService;
use OCP\IUser;
use OCP\Search\IProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;
use Throwable;

/**
 * Unified-search provider for LaunchPad content.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Search needs the
 *  visible-set boundary, the placement mapper for widget content,
 *  the metadata facade, and the URL/IL10N factories. The provider is
 *  the single integration point with NC's search dispatcher.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The provider
 *  orchestrates three independent match dimensions (dashboard,
 *  widget content, metadata) plus result-entry building and URL
 *  construction. Splitting would scatter the per-dimension match
 *  invariants across helpers without reducing total complexity.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Nextcloud builds a search result only through the static SearchResult named constructors.
 */
class LaunchPadSearchProvider implements IProvider {
	/**
	 * Cap per result bucket — REQ-SRCH-007.
	 *
	 * @var int
	 */
	private const PER_BUCKET_LIMIT = 10;

	/**
	 * The text widget's id, and the discriminator of its older shape in
	 * the `styleConfig` JSON column (text-display-widget spec).
	 *
	 * @var string
	 */
	private const TEXT_WIDGET_TYPE = 'text';

	/**
	 * Constructor.
	 *
	 * @param DashboardService      $dashboardService The dashboard service.
	 * @param WidgetPlacementMapper $placementMapper The placement mapper.
	 * @param MetadataService       $metadataService The metadata service.
	 * @param SearchLinks           $links The l10n factory, URL generator and detail-line helper.
	 */
	public function __construct(
		private readonly DashboardService $dashboardService,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly MetadataService $metadataService,
		private readonly SearchLinks $links,
	) {
	}//end __construct()

	/**
	 * Provider id — REQ-SRCH-001.
	 *
	 * @return string The provider id.
	 */
	#[\Override]
	public function getId(): string {
		return Application::APP_ID;
	}//end getId()

	/**
	 * Translated display name — REQ-SRCH-001 / REQ-SRCH-008.
	 *
	 * @return string The translated name.
	 */
	#[\Override]
	public function getName(): string {
		return $this->links->l10nFactory->get(app: Application::APP_ID)->t('Dashboards');
	}//end getName()

	/**
	 * Provider order — REQ-SRCH-012. Mid-range so admin-search providers
	 * (typical order 5-10) come first, contacts/files (100+) come after.
	 *
	 * @param string $route The current frontend route.
	 * @param array $routeParameters The current route parameters.
	 *
	 * @return int|null The provider order.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Required by interface.
	 */
	#[\Override]
	public function getOrder(string $route, array $routeParameters): ?int {
		// Boost LaunchPad to the top when the user is already in the app.
		$inApp = str_starts_with(haystack: $route, needle: Application::APP_ID . '.');
		if ($inApp === true) {
			return 5;
		}

		return 50;
	}//end getOrder()

	/**
	 * Run the search across dashboards, widget content, and metadata.
	 *
	 * Permission boundary delegates to {@see DashboardService::getVisibleToUser()}
	 * which already enforces the `permissions` capability and the
	 * `dashboards` publication-state filter (REQ-SRCH-005).
	 *
	 * @param IUser $user The acting user.
	 * @param ISearchQuery $query The unified-search query.
	 *
	 * @return SearchResult The search result for the `launchpad` group.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Match-tier dispatch
	 *  drives the branch count; splitting would scatter the result-entry
	 *  shape across helpers for no readability gain.
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 *      Same match-tier dispatch as above: the acyclic-path count is the
	 *      product of the independent guard clauses (empty term, per-tier
	 *      hit/miss, result cap), not of nested logic. Each branch is a flat
	 *      early return, so the paths multiply without the method getting
	 *      harder to follow.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchResult is built through its static factories, which is how Nextcloud's search API is used.
	 */
	#[\Override]
	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$providerName = $this->getName();
		$term = trim(string: $query->getTerm());

		// REQ-SRCH-009: empty term yields an empty (non-error) result.
		if ($term === '') {
			return SearchResult::complete(name: $providerName, entries: []);
		}

		$visible = $this->visibleDashboards(user: $user);
		if (count($visible) === 0) {
			return SearchResult::complete(name: $providerName, entries: []);
		}

		$buckets = new SearchBuckets(
			needle: mb_strtolower(string: $term),
			l10n: $this->links->l10nFactory->get(app: Application::APP_ID)
		);

		foreach ($visible as $entry) {
			$this->collectMatches(
				dashboard: $entry['dashboard'],
				source: (string)($entry['source'] ?? ''),
				buckets: $buckets
			);
		}

		return SearchResult::complete(name: $providerName, entries: $buckets->rankedEntries());
	}//end search()

	/**
	 * The dashboards the user may see; none when the permission boundary
	 * cannot resolve (REQ-SRCH-005: fail safe, never leak).
	 *
	 * @param IUser $user The searching user.
	 *
	 * @return array<int, array{dashboard: Dashboard, source: string}> The visible dashboards.
	 */
	private function visibleDashboards(IUser $user): array {
		try {
			return $this->dashboardService->getVisibleToUser(
				userId: $user->getUID()
			);
		} catch (Throwable) {
			return [];
		}
	}//end visibleDashboards()

	/**
	 * Add one dashboard's matches to every bucket that still has room.
	 *
	 * @param Dashboard     $dashboard The visible dashboard.
	 * @param string        $source    How the viewer reached it (Dashboard::SOURCE_*).
	 * @param SearchBuckets $buckets   The search pass.
	 *
	 * @return void
	 */
	private function collectMatches(Dashboard $dashboard, string $source, SearchBuckets $buckets): void {
		$this->collectDashboardMatch(dashboard: $dashboard, source: $source, buckets: $buckets);
		$this->collectWidgetMatches(dashboard: $dashboard, buckets: $buckets);
		$this->collectMetadataMatches(dashboard: $dashboard, buckets: $buckets);
	}//end collectMatches()

	/**
	 * Dashboard name + description (REQ-SRCH-002).
	 *
	 * @param Dashboard     $dashboard The visible dashboard.
	 * @param string        $source    How the viewer reached it (Dashboard::SOURCE_*).
	 * @param SearchBuckets $buckets   The search pass.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-header-search-is-core/specs/nc-unified-search-integration/spec.md#requirement-req-srch-015-dashboards-and-widgets-are-found-from-every-page-through-nextclouds-search
	 */
	private function collectDashboardMatch(Dashboard $dashboard, string $source, SearchBuckets $buckets): void {
		if (count($buckets->dashboardEntries) >= self::PER_BUCKET_LIMIT) {
			return;
		}

		if ($this->matchesDashboard(dashboard: $dashboard, needle: $buckets->needle) === true) {
			$buckets->dashboardEntries[] = $this->buildDashboardEntry(
				dashboard: $dashboard,
				source: $source
			);
		}
	}//end collectDashboardMatch()

	/**
	 * Widget content (REQ-SRCH-003).
	 *
	 * @param Dashboard     $dashboard The visible dashboard.
	 * @param SearchBuckets $buckets   The search pass.
	 *
	 * @return void
	 */
	private function collectWidgetMatches(Dashboard $dashboard, SearchBuckets $buckets): void {
		if (count($buckets->widgetEntries) >= self::PER_BUCKET_LIMIT) {
			return;
		}

		$matchedPlacements = $this->findMatchingTextPlacements(
			dashboard: $dashboard,
			needle: $buckets->needle
		);
		foreach ($matchedPlacements as $placement) {
			if (count($buckets->widgetEntries) >= self::PER_BUCKET_LIMIT) {
				break;
			}

			$buckets->widgetEntries[] = $this->buildWidgetEntry(
				dashboard: $dashboard,
				placement: $placement,
				l10n: $buckets->l10n
			);
		}
	}//end collectWidgetMatches()

	/**
	 * Metadata-field values (REQ-SRCH-004).
	 *
	 * @param Dashboard     $dashboard The visible dashboard.
	 * @param SearchBuckets $buckets   The search pass.
	 *
	 * @return void
	 */
	private function collectMetadataMatches(Dashboard $dashboard, SearchBuckets $buckets): void {
		if (count($buckets->metadataEntries) >= self::PER_BUCKET_LIMIT) {
			return;
		}

		$matchedMetadata = $this->findMatchingMetadata(
			dashboard: $dashboard,
			needle: $buckets->needle
		);
		foreach ($matchedMetadata as $key => $value) {
			if (count($buckets->metadataEntries) >= self::PER_BUCKET_LIMIT) {
				break;
			}

			$buckets->metadataEntries[] = $this->buildMetadataEntry(
				dashboard: $dashboard,
				fieldKey: (string)$key,
				fieldValue: $value,
				l10n: $buckets->l10n
			);
		}
	}//end collectMetadataMatches()

	/**
	 * Whether a dashboard's name or description contains the needle
	 * (case-insensitive substring match).
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string $needle The lower-cased search term.
	 *
	 * @return bool Whether the dashboard matches.
	 */
	private function matchesDashboard(Dashboard $dashboard, string $needle): bool {
		$name = mb_strtolower(string: (string)$dashboard->getName());
		if ($name !== '' && str_contains(haystack: $name, needle: $needle) === true) {
			return true;
		}

		$description = mb_strtolower(string: (string)$dashboard->getDescription());
		if ($description !== ''
			&& str_contains(haystack: $description, needle: $needle) === true
		) {
			return true;
		}

		return false;
	}//end matchesDashboard()

	/**
	 * Find text-display placements on the dashboard whose `text`
	 * content matches the needle.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string $needle The lower-cased search term.
	 *
	 * @return WidgetPlacement[] The matching placements.
	 */
	private function findMatchingTextPlacements(
		Dashboard $dashboard,
		string $needle,
	): array {
		$dashboardId = (int)$dashboard->getId();
		if ($dashboardId === 0) {
			return [];
		}

		$matches = [];
		foreach ($this->placementsOf(dashboardId: $dashboardId) as $placement) {
			if ($this->textWidgetContains(placement: $placement, needle: $needle) === true) {
				$matches[] = $placement;
			}
		}

		return $matches;
	}//end findMatchingTextPlacements()

	/**
	 * The dashboard's placements; none when the lookup fails.
	 *
	 * @param int $dashboardId The dashboard ID.
	 *
	 * @return WidgetPlacement[] The placements.
	 */
	private function placementsOf(int $dashboardId): array {
		try {
			return $this->placementMapper->findByDashboardId(
				dashboardId: $dashboardId
			);
		} catch (Throwable) {
			return [];
		}
	}//end placementsOf()

	/**
	 * Whether the placement is a text widget whose tag-stripped text contains the needle.
	 *
	 * @param WidgetPlacement $placement The placement.
	 * @param string          $needle    The lower-cased search term.
	 *
	 * @return bool
	 */
	private function textWidgetContains(WidgetPlacement $placement, string $needle): bool {
		$text = $this->extractTextWidgetContent(placement: $placement);
		if ($text === null) {
			return false;
		}

		$haystack = mb_strtolower(string: $this->stripTags(html: $text));
		return str_contains(haystack: $haystack, needle: $needle);
	}//end textWidgetContains()

	/**
	 * The body of a text widget: the `text` of a `text` placement's content
	 * column, which is where the add-widget flow stores it, else the older
	 * shape in the `styleConfig` JSON column. Returns `null` when the
	 * placement is not a text widget or holds no text.
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 *
	 * @return string|null The raw text, or null.
	 */
	private function extractTextWidgetContent(WidgetPlacement $placement): ?string {
		if ($placement->getWidgetId() === self::TEXT_WIDGET_TYPE) {
			$text = ($placement->getContentArray()['text'] ?? null);
			if (is_string(value: $text) === true && $text !== '') {
				return $text;
			}
		}

		$decoded = $this->decodeStyleConfig(placement: $placement);
		if ($decoded === null) {
			return null;
		}

		$type = ($decoded['type'] ?? null);
		if ($type !== self::TEXT_WIDGET_TYPE) {
			return null;
		}

		$content = ($decoded['content'] ?? null);
		if (is_array(value: $content) === false) {
			return null;
		}

		$text = ($content['text'] ?? null);
		if (is_string(value: $text) === false || $text === '') {
			return null;
		}

		return $text;
	}//end extractTextWidgetContent()

	/**
	 * The placement's `styleConfig` JSON as an array; null when empty, malformed or not an object/list.
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 *
	 * @return array<mixed>|null The decoded config.
	 */
	private function decodeStyleConfig(WidgetPlacement $placement): array|null {
		$rawConfig = $placement->getStyleConfig();
		if ($rawConfig === null || $rawConfig === '') {
			return null;
		}

		try {
			$decoded = json_decode(
				json: $rawConfig,
				associative: true,
				depth: 32,
				flags: JSON_THROW_ON_ERROR
			);
		} catch (Throwable) {
			return null;
		}

		if (is_array(value: $decoded) === false) {
			return null;
		}

		return $decoded;
	}//end decodeStyleConfig()

	/**
	 * Strip HTML tags so search matches survive markup
	 * (REQ-SRCH-003 scenario "Text widget with HTML rendering").
	 *
	 * @param string $html The widget body — may contain HTML.
	 *
	 * @return string The plain-text body.
	 */
	private function stripTags(string $html): string {
		$stripped = strip_tags(string: $html);
		// Decode entities so `&amp;` matches `&`.
		return html_entity_decode(
			string: $stripped,
			flags: (ENT_QUOTES | ENT_HTML5),
			encoding: 'UTF-8'
		);
	}//end stripTags()

	/**
	 * Find metadata key/value pairs on the dashboard that match the
	 * needle (REQ-SRCH-004). Degrades silently on any storage error
	 * — the metadata capability is optional from the search provider's
	 * perspective.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string $needle The lower-cased search term.
	 *
	 * @return array<string, string> Matching key → value pairs.
	 */
	private function findMatchingMetadata(
		Dashboard $dashboard,
		string $needle,
	): array {
		$uuid = (string)$dashboard->getUuid();
		if ($uuid === '') {
			return [];
		}

		$matches = [];
		foreach ($this->metadataOf(dashboardUuid: $uuid) as $key => $value) {
			$stringValue = (string)$value;
			if ($stringValue === '') {
				continue;
			}

			$haystack = mb_strtolower(string: $stringValue);
			if (str_contains(haystack: $haystack, needle: $needle) === true) {
				$matches[(string)$key] = $stringValue;
			}
		}

		return $matches;
	}//end findMatchingMetadata()

	/**
	 * The dashboard's metadata values; none when the lookup fails.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 *
	 * @return array<string, mixed> Field key to value.
	 */
	private function metadataOf(string $dashboardUuid): array {
		try {
			return $this->metadataService->getMetadataForDashboard(
				dashboardUuid: $dashboardUuid
			);
		} catch (Throwable) {
			return [];
		}
	}//end metadataOf()

	/**
	 * Build a search-result entry for a dashboard match.
	 *
	 * The subline names who shared the dashboard and how many widgets it
	 * has, or the group it belongs to (REQ-SRCH-013); the viewer's own
	 * dashboards keep their description.
	 *
	 * @param Dashboard $dashboard The matching dashboard.
	 * @param string    $source    How the viewer reached it (Dashboard::SOURCE_*).
	 *
	 * @return SearchResultEntry The result entry.
	 *
	 * @spec openspec/changes/archive/2026-11-29-header-search-is-core/specs/nc-unified-search-integration/spec.md#requirement-req-srch-015-dashboards-and-widgets-are-found-from-every-page-through-nextclouds-search
	 */
	private function buildDashboardEntry(Dashboard $dashboard, string $source): SearchResultEntry {
		$l10n = $this->links->l10nFactory->get(app: Application::APP_ID);
		$name = (string)$dashboard->getName();
		$subline = $this->links->subline->forDashboard(dashboard: $dashboard, source: $source, l10n: $l10n);
		if ($subline === null) {
			$subline = trim(string: (string)$dashboard->getDescription());
		}

		if ($subline === '') {
			$subline = $l10n->t('Launchpad dashboard');
		}

		return new SearchResultEntry(
			thumbnailUrl: $this->iconUrl(),
			title: $name,
			subline: $subline,
			resourceUrl: $this->dashboardUrl(uuid: (string)$dashboard->getUuid()),
			icon: $this->iconUrl(),
			rounded: false
		);
	}//end buildDashboardEntry()

	/**
	 * Build a search-result entry for a widget-content match.
	 *
	 * @param Dashboard $dashboard The parent dashboard.
	 * @param WidgetPlacement $placement The matching placement.
	 * @param \OCP\IL10N $l10n The localizer.
	 *
	 * @return SearchResultEntry The result entry.
	 */
	private function buildWidgetEntry(
		Dashboard $dashboard,
		WidgetPlacement $placement,
		\OCP\IL10N $l10n,
	): SearchResultEntry {
		$dashboardName = (string)$dashboard->getName();
		$subline = $l10n->t('Widget content on %s', [$dashboardName]);

		return new SearchResultEntry(
			thumbnailUrl: $this->iconUrl(),
			title: $dashboardName,
			subline: $subline,
			resourceUrl: $this->widgetUrl(
				uuid: (string)$dashboard->getUuid(),
				placementId: (int)$placement->getId()
			),
			icon: $this->iconUrl(),
			rounded: false
		);
	}//end buildWidgetEntry()

	/**
	 * Build a search-result entry for a metadata-value match.
	 *
	 * @param Dashboard $dashboard The parent dashboard.
	 * @param string $fieldKey The metadata field key.
	 * @param string $fieldValue The matching value.
	 * @param \OCP\IL10N $l10n The localizer.
	 *
	 * @return SearchResultEntry The result entry.
	 */
	private function buildMetadataEntry(
		Dashboard $dashboard,
		string $fieldKey,
		string $fieldValue,
		\OCP\IL10N $l10n,
	): SearchResultEntry {
		$dashboardName = (string)$dashboard->getName();
		$subline = $l10n->t(
			'Metadata: %1$s = %2$s',
			[$fieldKey, $fieldValue]
		);

		return new SearchResultEntry(
			thumbnailUrl: $this->iconUrl(),
			title: $dashboardName,
			subline: $subline,
			resourceUrl: $this->dashboardUrl(uuid: (string)$dashboard->getUuid()),
			icon: $this->iconUrl(),
			rounded: false
		);
	}//end buildMetadataEntry()

	/**
	 * Build the dashboard deep-link URL. The hash fragment lets the SPA
	 * focus the matching dashboard without a separate redirect route
	 * (REQ-SRCH-006 design D6).
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return string The absolute deep-link URL.
	 */
	private function dashboardUrl(string $uuid): string {
		$base = $this->links->urlGenerator->linkToRouteAbsolute(
			routeName: Application::APP_ID . '.page.index'
		);

		if ($uuid === '') {
			return $base;
		}

		return $base . '#dashboard/' . rawurlencode(string: $uuid);
	}//end dashboardUrl()

	/**
	 * Build the widget deep-link URL. The placement id is appended to
	 * the dashboard hash fragment so the SPA can scroll/highlight the
	 * specific widget on mount (REQ-SRCH-003 / REQ-SRCH-011).
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param int $placementId The placement id.
	 *
	 * @return string The absolute deep-link URL.
	 */
	private function widgetUrl(string $uuid, int $placementId): string {
		$base = $this->dashboardUrl(uuid: $uuid);
		if ($placementId === 0) {
			return $base;
		}

		$separator = '?';
		if (str_contains(haystack: $base, needle: '#') === true) {
			// Hash already present — append widget hint inside the fragment.
			return $base . ';widget=' . $placementId;
		}

		return $base . $separator . 'widget=' . $placementId;
	}//end widgetUrl()

	/**
	 * Resolve the absolute LaunchPad icon URL used for every result entry.
	 *
	 * @return string The absolute icon URL.
	 */
	private function iconUrl(): string {
		return $this->links->urlGenerator->getAbsoluteURL(
			url: $this->links->urlGenerator->imagePath(
				appName: Application::APP_ID,
				file: 'app.svg'
			)
		);
	}//end iconUrl()
}//end class
