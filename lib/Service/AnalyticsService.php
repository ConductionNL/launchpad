<?php

/**
 * AnalyticsService
 *
 * Aggregation + reporting service for the dashboard view-analytics
 * capability (REQ-ANLT-001..010). Owns the view-event recording
 * path (called from `DashboardApiController::viewEvent`), the four
 * admin query endpoints' business logic (top, detail, summary,
 * CSV), and the period-string helper that maps `7d`/`30d`/`90d` to
 * an inclusive UTC date range.
 *
 * Privacy guarantee: this service NEVER reads or stores raw user
 * IDs in the analytics database. Unique-viewer dedup is delegated
 * to {@see UniqueViewerDedup} which uses a daily-rotating salted
 * SHA-256 hash kept exclusively in the cache (REQ-ANLT-003).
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

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardView;
use OCA\LaunchPad\Db\DashboardViewMapper;
use OCA\LaunchPad\Kernel\Contracts\AnalyticsServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Reporting service for the dashboard view-analytics capability.
 */
class AnalyticsService implements AnalyticsServiceInterface {
	/**
	 * App-config key for the global instance-wide enable/disable
	 * toggle (REQ-ANLT-005). Default `'true'`.
	 *
	 * @var string
	 */
	public const CONFIG_KEY_ENABLED = 'analytics_enabled';

	/**
	 * App-config key for the retention window in days
	 * (REQ-ANLT-009). Default `'365'`. Clamped to [30, 3650].
	 *
	 * @var string
	 */
	public const CONFIG_KEY_RETENTION_DAYS = 'analytics_retention_days';

	/**
	 * Per-user preference key for the analytics opt-out flag
	 * (REQ-ANLT-004). Default `'false'`.
	 *
	 * @var string
	 */
	public const USER_PREF_KEY_OPTOUT = 'analytics_optout';

	/**
	 * Default retention window in days.
	 *
	 * @var int
	 */
	public const DEFAULT_RETENTION_DAYS = 365;

	/**
	 * Minimum retention window in days (REQ-ANLT-009).
	 *
	 * @var int
	 */
	public const MIN_RETENTION_DAYS = 30;

	/**
	 * Maximum retention window in days (REQ-ANLT-009).
	 *
	 * @var int
	 */
	public const MAX_RETENTION_DAYS = 3650;

	/**
	 * Constructor.
	 *
	 * @param DashboardViewMapper $viewMapper Aggregate-row mapper.
	 * @param DashboardMapper     $dashboardMapper Dashboard mapper for name lookups.
	 * @param UniqueViewerDedup   $dedup Unique-viewer dedup service.
	 * @param AnalyticsConfig     $settings The app and system config.
	 */
	public function __construct(
		private readonly DashboardViewMapper $viewMapper,
		private readonly DashboardMapper $dashboardMapper,
		private readonly UniqueViewerDedup $dedup,
		private readonly AnalyticsConfig $settings,
	) {
	}//end __construct()

	/**
	 * Report whether analytics are enabled instance-wide
	 * (REQ-ANLT-005). Default `true` when the setting is absent.
	 *
	 * @return bool `true` when analytics is globally enabled.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[\Override]
	public function isGloballyEnabled(): bool {
		return $this->settings->appConfig->getValueBool(
			'launchpad',
			self::CONFIG_KEY_ENABLED,
			true
		);
	}//end isGloballyEnabled()

	/**
	 * Report whether the supplied user has opted out of analytics
	 * tracking (REQ-ANLT-004). Default `false`.
	 *
	 * @param string $userId The user identifier.
	 *
	 * @return bool `true` when the user has opted out.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[\Override]
	public function isUserOptedOut(string $userId): bool {
		$value = $this->settings->config->getUserValue(
			$userId,
			'launchpad',
			self::USER_PREF_KEY_OPTOUT,
			'false'
		);

		return ($value === 'true' || $value === '1');
	}//end isUserOptedOut()

	/**
	 * Store whether the supplied user is opted out of analytics tracking
	 * (REQ-ANLT-004, set from the person's own settings, REQ-ANLT-UI-001).
	 *
	 * @param string $userId   The user identifier.
	 * @param bool   $optedOut `true` to stop counting this user's visits.
	 *
	 * @return bool The stored value.
	 *
	 * @spec openspec/changes/analytics-personal-opt-out/specs/dashboard-view-analytics/spec.md#requirement-a-person-turns-view-counting-off-in-their-own-settings-req-anlt-ui-001
	 */
	#[\Override]
	public function setUserOptedOut(string $userId, bool $optedOut): bool {
		$value = 'false';
		if ($optedOut === true) {
			$value = 'true';
		}

		$this->settings->config->setUserValue(
			$userId,
			'launchpad',
			self::USER_PREF_KEY_OPTOUT,
			$value
		);

		return $optedOut;
	}//end setUserOptedOut()

	/**
	 * Resolve the retention window in days, clamped to the
	 * `[MIN_RETENTION_DAYS, MAX_RETENTION_DAYS]` range
	 * (REQ-ANLT-009).
	 *
	 * @return int The effective retention window.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[\Override]
	public function getRetentionDays(): int {
		$days = $this->settings->appConfig->getValueInt(
			'launchpad',
			self::CONFIG_KEY_RETENTION_DAYS,
			self::DEFAULT_RETENTION_DAYS
		);
		if ($days < self::MIN_RETENTION_DAYS) {
			return self::MIN_RETENTION_DAYS;
		}

		if ($days > self::MAX_RETENTION_DAYS) {
			return self::MAX_RETENTION_DAYS;
		}

		return $days;
	}//end getRetentionDays()

	/**
	 * Persist a fresh retention-days value, clamped to the legal
	 * bounds (REQ-ANLT-009). The clamping happens before storage so
	 * the persisted value always falls in `[30, 3650]`.
	 *
	 * @param int $days The proposed retention window.
	 *
	 * @return int The clamped value that was stored.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[\Override]
	public function setRetentionDays(int $days): int {
		$clamped = $days;
		if ($clamped < self::MIN_RETENTION_DAYS) {
			$clamped = self::MIN_RETENTION_DAYS;
		}

		if ($clamped > self::MAX_RETENTION_DAYS) {
			$clamped = self::MAX_RETENTION_DAYS;
		}

		$this->settings->appConfig->setValueInt(
			'launchpad',
			self::CONFIG_KEY_RETENTION_DAYS,
			$clamped
		);

		return $clamped;
	}//end setRetentionDays()

	/**
	 * Record a view event for `$dashboardUuid` by `$userId`
	 * (REQ-ANLT-002, REQ-ANLT-003, REQ-ANLT-004, REQ-ANLT-005).
	 *
	 * Short-circuits to `false` (no-op) when:
	 *   - global analytics is disabled (REQ-ANLT-005);
	 *   - the user has opted out (REQ-ANLT-004).
	 *
	 * Always increments `viewCount` by 1 when the call proceeds;
	 * `uniqueViewerCount` is incremented only when the dedup layer
	 * reports the viewer as new for today.
	 *
	 * @param string $dashboardUuid The dashboard UUID being viewed.
	 * @param string $userId The viewing user identifier.
	 *
	 * @return bool `true` when an event was recorded, `false` when
	 *              the call was short-circuited.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) UniqueViewerDedup::utcDateFor is a pure clock-to-date function the dedup layer shares.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[\Override]
	public function recordViewEvent(
		string $dashboardUuid,
		string $userId,
	): bool {
		// Existence guard surfaces a DoesNotExistException to the
		// caller so the controller can return a clean 404
		// (REQ-ANLT-002).
		$this->dashboardMapper->findByUuid(uuid: $dashboardUuid);

		if ($this->isGloballyEnabled() === false) {
			return false;
		}

		if ($this->isUserOptedOut(userId: $userId) === true) {
			return false;
		}

		$today = UniqueViewerDedup::utcDateFor();
		$isNewViewer = $this->dedup->isNewUniqueViewer(
			userId: $userId,
			viewBucketDate: $today,
			dashboardUuid: $dashboardUuid
		);
		$uniqueDelta = 0;
		if ($isNewViewer === true) {
			$uniqueDelta = 1;
		}

		$this->viewMapper->upsertView(
			dashboardUuid: $dashboardUuid,
			viewBucket: $today,
			viewCountDelta: 1,
			uniqueCountDelta: $uniqueDelta
		);

		return true;
	}//end recordViewEvent()

	/**
	 * Resolve the top-N dashboards by total view count for the
	 * supplied period (REQ-ANLT-006). The dashboard `name` is
	 * looked up from `DashboardMapper` per row; rows whose dashboard
	 * has been deleted since the aggregate was recorded are kept
	 * with `name = null` so admins still see the orphan counter.
	 *
	 * @param string $period The period string (`7d`, `30d`, `90d`).
	 * @param int $limit Maximum rows.
	 *
	 * @return array<int, array{dashboardUuid: string, name: string|null,
	 *   viewCount: int, uniqueViewerCount: int}>
	 *   Top-N dashboards sorted by `viewCount` descending.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[\Override]
	public function getTopDashboards(string $period, int $limit): array {
		[$startDate, $endDate] = self::periodToDateRange(period: $period);

		$rows = $this->viewMapper->findTopDashboardsInRange(
			startDate: $startDate,
			endDate: $endDate,
			limit: $limit
		);
		$result = [];
		foreach ($rows as $row) {
			$name = null;
			try {
				$dashboard = $this->dashboardMapper->findByUuid(
					uuid: $row['dashboardUuid']
				);
				$name = $dashboard->getName();
			} catch (DoesNotExistException) {
				// Orphan aggregate — dashboard deleted; leave name null.
				$name = null;
			}

			$result[] = [
				'dashboardUuid' => $row['dashboardUuid'],
				'name' => $name,
				'viewCount' => $row['viewCount'],
				'uniqueViewerCount' => $row['uniqueViewerCount'],
			];
		}

		return $result;
	}//end getTopDashboards()

	/**
	 * Return the daily breakdown for one dashboard (REQ-ANLT-007).
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param string $period The period string.
	 *
	 * @return array<int, array{viewBucket: string, viewCount: int,
	 *   uniqueViewerCount: int}>
	 *   Daily breakdown sorted by `viewBucket` ascending. Missing
	 *   days are omitted (REQ-ANLT-007 scenario).
	 *
	 * @throws DoesNotExistException When the dashboard does not
	 *                               exist.
	 * @throws InvalidArgumentException When the period string is
	 *                                  not one of `7d`, `30d`,
	 *                                  `90d`.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[\Override]
	public function getDashboardDetail(
		string $dashboardUuid,
		string $period,
	): array {
		// Existence guard surfaces a DoesNotExistException to the
		// controller so it can return a clean 404 (REQ-ANLT-007).
		$this->dashboardMapper->findByUuid(uuid: $dashboardUuid);

		[$startDate, $endDate] = self::periodToDateRange(period: $period);

		$entities = $this->viewMapper->findByDashboardInRange(
			dashboardUuid: $dashboardUuid,
			startDate: $startDate,
			endDate: $endDate
		);

		$result = [];
		foreach ($entities as $entity) {
			$result[] = [
				'viewBucket' => (string)$entity->getViewBucket(),
				'viewCount' => $entity->getViewCount(),
				'uniqueViewerCount' => $entity->getUniqueViewerCount(),
			];
		}

		return $result;
	}//end getDashboardDetail()

	/**
	 * Compute instance-wide totals + the top-5 dashboards
	 * (REQ-ANLT-008).
	 *
	 * @param string $period The period string.
	 *
	 * @return array{totalViewCount: int, totalUniqueViewers: int,
	 *   dashboardCount: int, period: string,
	 *   top5: array<int, array{dashboardUuid: string, name: string|null,
	 *     viewCount: int, uniqueViewerCount: int}>}
	 *   The summary payload.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[\Override]
	public function getInstanceSummary(string $period): array {
		[$startDate, $endDate] = self::periodToDateRange(period: $period);

		$totals = $this->viewMapper->findInstanceSummaryInRange(
			startDate: $startDate,
			endDate: $endDate
		);
		$top5 = $this->getTopDashboards(period: $period, limit: 5);

		return [
			'totalViewCount' => $totals['totalViewCount'],
			'totalUniqueViewers' => $totals['totalUniqueViewers'],
			'dashboardCount' => $totals['dashboardCount'],
			'period' => $period,
			'top5' => $top5,
		];
	}//end getInstanceSummary()

	/**
	 * Generate a CSV export of every aggregate row in the supplied
	 * period (REQ-ANLT-010). Header row first, sorted by
	 * `(dashboardUuid, viewBucket)` ascending. Dashboard names are
	 * resolved lazily and cached in-method to avoid N+1 lookups.
	 *
	 * @param string $period The period string.
	 *
	 * @return string The CSV body (CRLF line endings).
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[\Override]
	public function generateCsvExport(string $period): string {
		[$startDate, $endDate] = self::periodToDateRange(period: $period);

		$rows = $this->viewMapper->findAllInRange(
			startDate: $startDate,
			endDate: $endDate
		);

		$output = [
			self::csvLine(cells: ['dashboardUuid', 'dashboardName', 'viewBucket', 'viewCount', 'uniqueViewerCount']),
			...$this->csvDataLines(rows: $rows),
		];

		return implode(separator: "\r\n", array: $output) . "\r\n";
	}//end generateCsvExport()

	/**
	 * The CSV lines of the view rows, each with the dashboard name looked up once.
	 *
	 * @param iterable $rows The view rows.
	 *
	 * @return string[] The lines.
	 */
	private function csvDataLines(iterable $rows): array {
		$nameByUuid = [];
		$lines = [];
		foreach ($rows as $row) {
			$uuid = (string)$row->getDashboardUuid();
			$nameByUuid[$uuid] ??= $this->dashboardName(uuid: $uuid);

			$lines[] = self::csvLine(
				cells: [
					$uuid,
					$nameByUuid[$uuid],
					(string)$row->getViewBucket(),
					(string)$row->getViewCount(),
					(string)$row->getUniqueViewerCount(),
				]
			);
		}

		return $lines;
	}//end csvDataLines()

	/**
	 * The name of a dashboard; empty when it no longer exists.
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return string The name.
	 */
	private function dashboardName(string $uuid): string {
		try {
			$dashboard = $this->dashboardMapper->findByUuid(
				uuid: $uuid
			);
			return (string)$dashboard->getName();
		} catch (DoesNotExistException) {
			return '';
		}
	}//end dashboardName()

	/**
	 * Compute a filename suitable for the CSV export attachment
	 * (REQ-ANLT-010 scenario "CSV filename includes export date").
	 *
	 * @return string The filename in the form
	 *                `dashboard-analytics-YYYY-MM-DD.csv`.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[\Override]
	public function csvExportFilename(): string {
		$today = (new DateTimeImmutable('now'))
			->setTimezone(timezone: new DateTimeZone(timezone: 'UTC'))
			->format(format: 'Y-m-d');

		return 'dashboard-analytics-' . $today . '.csv';
	}//end csvExportFilename()

	/**
	 * Translate a period string into an inclusive UTC date range
	 * `[startDate, endDate]` where `endDate` is today (UTC) and
	 * `startDate` is `today - (n - 1)` so that exactly `n` days are
	 * covered (REQ-ANLT-006 NOTE).
	 *
	 * @param string $period The period string.
	 *
	 * @return array{0: string, 1: string} The `[startDate,
	 *                                     endDate]` pair as
	 *                                     `YYYY-MM-DD`.
	 *
	 * @throws InvalidArgumentException When the period is unknown.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	public static function periodToDateRange(string $period): array {
		$days = match ($period) {
			'7d' => 7,
			'30d' => 30,
			'90d' => 90,
			default => null,
		};

		if ($days === null) {
			throw new InvalidArgumentException(
				message: 'Unsupported period: ' . $period
			);
		}

		$today = (new DateTimeImmutable('now'))
			->setTimezone(timezone: new DateTimeZone(timezone: 'UTC'));
		$startDate = $today->modify(modifier: '-' . ($days - 1) . ' days');

		return [
			$startDate->format(format: 'Y-m-d'),
			$today->format(format: 'Y-m-d'),
		];
	}//end periodToDateRange()

	/**
	 * Compute the cutoff date for the retention purge job — every
	 * row with `view_bucket < cutoff` is eligible for deletion
	 * (REQ-ANLT-009).
	 *
	 * @return string The cutoff date in `YYYY-MM-DD` format.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[\Override]
	public function getPurgeCutoffDate(): string {
		$today = (new DateTimeImmutable('now'))
			->setTimezone(timezone: new DateTimeZone(timezone: 'UTC'));
		$cutoff = $today->modify(
			modifier: '-' . $this->getRetentionDays() . ' days'
		);

		return $cutoff->format(format: 'Y-m-d');
	}//end getPurgeCutoffDate()

	/**
	 * Render one CSV line from the supplied cells. Quotes every
	 * cell, escaping embedded quotes per RFC 4180.
	 *
	 * @param string[] $cells The raw cell values.
	 *
	 * @return string The CSV-encoded line (no trailing newline).
	 */
	private static function csvLine(array $cells): string {
		$escaped = array_map(
			callback: static function (string $cell): string {
				// M1: CSV injection — prefix cells that start with a formula
				// trigger character so spreadsheet apps do not evaluate them
				// as formulas (OWASP CSV injection guidance: prefix with a
				// single-quote to force text interpretation).
				$formula = ['=', '+', '-', '@', "\t", "\r"];
				if ($cell !== '' && in_array(needle: $cell[0], haystack: $formula, strict: true) === true) {
					$cell = "'" . $cell;
				}

				return '"' . str_replace(
					search: '"',
					replace: '""',
					subject: $cell
				) . '"';
			},
			array: $cells
		);

		return implode(separator: ',', array: $escaped);
	}//end csvLine()

	/**
	 * Returns the entity's UUID for a dashboard. Internal helper
	 * useful for tests and callers that already hold the entity.
	 *
	 * @param Dashboard $dashboard The dashboard entity.
	 *
	 * @return string The non-null UUID (returns empty string when
	 *                the entity carries no UUID — never expected on
	 *                a persisted row).
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	public static function dashboardUuidOf(Dashboard $dashboard): string {
		$uuid = $dashboard->getUuid();
		if ($uuid === null) {
			return '';
		}

		return $uuid;
	}//end dashboardUuidOf()

	/**
	 * Internal helper exposed for the controller layer to surface a
	 * canonical "view" entity payload during `viewEvent` debugging.
	 *
	 * @param DashboardView $view The aggregate row.
	 *
	 * @return array The serialised payload.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	public static function viewToArray(DashboardView $view): array {
		return $view->jsonSerialize();
	}//end viewToArray()
}//end class
