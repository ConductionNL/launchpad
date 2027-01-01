<?php

/**
 * OrphanedDataCleanupService
 *
 * Top-level orchestrator for the orphaned-data-cleanup pipeline.
 * Walks the registered {@see CleanupCategoryInterface} implementations
 * in registration order, aggregates their results into a
 * {@see CleanupResult} DTO and applies the cross-cutting policy
 * required by REQ-CLN-001..010:
 *
 *  - skip categories whose `isAvailable()` returns `false` (instead of
 *    failing the whole run on a missing-table error),
 *  - cache scan results in the distributed cache for 5 minutes
 *    (REQ-CLN-010),
 *  - wrap dry-run purges in a transaction + rollback so categories
 *    can use the same delete path in either mode (REQ-CLN-003),
 *  - invalidate the cache on any successful (non-dry-run) purge,
 *  - emit a single Activity event per real purge (REQ-CLN-009).
 *
 * The CLI commands, the API controller and the background job all
 * route through this single entry point so the cache, transaction
 * and audit policies stay consistent.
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

use DateTime;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\CleanupResult;
use OCA\LaunchPad\Kernel\Contracts\OrphanedDataCleanupServiceInterface;
use OCA\LaunchPad\Service\Cleanup\CategoryRegistryService;
use OCP\Activity\Exceptions\IncompleteActivityException;
use OCP\Activity\IEvent;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use Throwable;

/**
 * Orchestrates scan + purge across all registered cleanup categories.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) CleanupResult builds its result through named constructors.
 */
class OrphanedDataCleanupService implements OrphanedDataCleanupServiceInterface {
	/**
	 * Cache TTL for scan results, in seconds (REQ-CLN-010).
	 *
	 * Five minutes — short enough that an admin who navigates to the
	 * cleanup page after a manual purge sees fresh numbers, long
	 * enough that repeated UI refreshes don't hammer the DB.
	 *
	 * @var int
	 */
	public const CACHE_TTL_SECONDS = 300;

	/**
	 * Cache key for the most recent scan result.
	 *
	 * @var string
	 */
	public const CACHE_KEY_SCAN = 'launchpad.cleanup.scan';

	/**
	 * Activity event type emitted on every real (non-dry-run) purge.
	 *
	 * @var string
	 */
	public const ACTIVITY_TYPE = 'launchpad_cleanup_purge';

	/**
	 * Cache instance, lazily resolved via {@see ICacheFactory}.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor.
	 *
	 * @param CategoryRegistryService $registry Category registry.
	 * @param ICacheFactory           $cacheFactory Distributed-cache factory.
	 * @param IDBConnection           $db DB connection (for dry-run transactions).
	 * @param CleanupReporting        $reporting The activity manager and logger.
	 */
	public function __construct(
		private readonly CategoryRegistryService $registry,
		private readonly ICacheFactory $cacheFactory,
		private readonly IDBConnection $db,
		private readonly CleanupReporting $reporting,
	) {
	}//end __construct()

	/**
	 * Scan one or more categories for orphaned rows.
	 *
	 * When `$categoryNames` is empty the full registered set is
	 * scanned. Categories whose `isAvailable()` returns `false` are
	 * recorded under `skipped` instead of contributing a count.
	 *
	 * The result is cached under {@see self::CACHE_KEY_SCAN} for
	 * {@see self::CACHE_TTL_SECONDS} seconds whenever the caller
	 * asks for the full set; partial scans bypass the cache to avoid
	 * polluting the full-set entry with category-filtered numbers.
	 *
	 * @param array<int, string> $categoryNames Names to scan, or [].
	 *
	 * @return CleanupResult The result.
	 *
	 * @spec openspec/specs/orphaned-data-cleanup/spec.md
	 */
	#[\Override]
	public function scan(array $categoryNames = []): CleanupResult {
		if (count(value: $categoryNames) === 0) {
			$cached = $this->getCachedScanResult();
			if ($cached !== null) {
				return $cached;
			}
		}

		$names = $this->resolveCategoryNames(requested: $categoryNames);

		$start = (int)round(num: (microtime(as_float: true) * 1000.0));
		[$byCategory, $skipped] = $this->countCategories(names: $names);

		$duration = ((int)round(num: (microtime(as_float: true) * 1000.0)) - $start);
		$result = $this->countedResult(
			byCategory: $byCategory,
			durationMs: $duration,
			skipped: $skipped,
		);

		if (count(value: $categoryNames) === 0) {
			$this->setCachedScanResult(result: $result);
		}

		return $result;
	}//end scan()

	/**
	 * Count the orphaned rows of each named category. A name that is not
	 * registered, or whose category is not available, is skipped.
	 *
	 * @param array<int, string> $names The category names to count.
	 *
	 * @return array{0: array<string, int>, 1: array<int, string>} The counts by name, and the skipped names.
	 */
	private function countCategories(array $names): array {
		$byCategory = [];
		$skipped    = [];
		foreach ($names as $name) {
			$category = $this->registry->getCategoryByName(name: $name);
			if ($category === null || $category->isAvailable() === false) {
				$skipped[] = $name;
				continue;
			}

			$byCategory[$name] = (int)$category->scan();
		}

		return [$byCategory, $skipped];
	}//end countCategories()

	/**
	 * Purge orphaned rows in one or more categories.
	 *
	 * When `$categoryNames` is empty the full registered set is
	 * purged. Categories whose `isAvailable()` returns `false` are
	 * recorded under `skipped`.
	 *
	 * Dry-run mode wraps the entire walk in a single transaction and
	 * rolls it back at the end so individual category implementations
	 * can use one delete path for both modes (REQ-CLN-003).
	 *
	 * On a successful real purge the scan cache is invalidated
	 * (REQ-CLN-010) and exactly one Activity event is emitted
	 * (REQ-CLN-009).
	 *
	 * @param array<int, string> $categoryNames Names to purge, or [].
	 * @param string|null $userId The actor for audit
	 *                            (null = system).
	 * @param string $source Origin label for the
	 *                       activity event ('cli',
	 *                       'api', 'job').
	 *
	 * @return CleanupResult The result.
	 *
	 * @spec openspec/specs/orphaned-data-cleanup/spec.md
	 */
	#[\Override]
	public function purge(
		array $categoryNames = [],
		?string $userId = null,
		string $source = 'api',
	): CleanupResult {
		$result = $this->timedPurge(
			names: $this->resolveCategoryNames(requested: $categoryNames),
			dryRun: false
		);

		$this->recordPurgeOutcome(
			result: $result,
			byCategory: $result->getByCategory(),
			userId: $userId,
			source: $source,
		);

		return $result;
	}//end purge()

	/**
	 * Simulate a purge inside a rolled-back transaction (REQ-CLN-003).
	 * Records nothing: no cache invalidation, no Activity event.
	 *
	 * @param array<int, string> $categoryNames Names to simulate, or [].
	 *
	 * @return CleanupResult The result, marked as a dry run.
	 *
	 * @spec openspec/specs/orphaned-data-cleanup/spec.md
	 */
	#[\Override]
	public function previewPurge(array $categoryNames = []): CleanupResult {
		return $this->timedPurge(
			names: $this->resolveCategoryNames(requested: $categoryNames),
			dryRun: true
		);
	}//end previewPurge()

	/**
	 * Purge the named categories and time the run.
	 *
	 * A dry run opens a transaction first; {@see self::runCategoryPurges()}
	 * rolls it back (REQ-CLN-003).
	 *
	 * @param array<int, string> $names  The resolved category names.
	 * @param bool               $dryRun True for simulation.
	 *
	 * @return CleanupResult The result, with its duration.
	 */
	private function timedPurge(array $names, bool $dryRun): CleanupResult {
		$start = (int)round(num: (microtime(as_float: true) * 1000.0));

		if ($dryRun === true) {
			$this->db->beginTransaction();
		}

		[$byCategory, $skipped] = $this->runCategoryPurges(
			names: $names,
			dryRun: $dryRun,
		);

		$duration = ((int)round(num: (microtime(as_float: true) * 1000.0)) - $start);
		if ($dryRun === true) {
			return $this->previewedResult(
				byCategory: $byCategory,
				durationMs: $duration,
				skipped: $skipped,
			);
		}

		return $this->countedResult(
			byCategory: $byCategory,
			durationMs: $duration,
			skipped: $skipped,
		);
	}//end timedPurge()

	/**
	 * The result of a scan or a real purge, with its total derived from the counts.
	 *
	 * @param array<string, int> $byCategory Per-category counts.
	 * @param int $durationMs Wall-clock duration in ms.
	 * @param array<int, string> $skipped Skipped category names.
	 *
	 * @return CleanupResult The result.
	 */
	private function countedResult(array $byCategory, int $durationMs, array $skipped): CleanupResult {
		return new CleanupResult(
			byCategory: $byCategory,
			totalRows: (int)array_sum(array: array_map(callback: 'intval', array: $byCategory)),
			durationMs: $durationMs,
			dryRun: false,
			scannedAt: (new DateTime())->format(format: 'Y-m-d\TH:i:s\Z'),
			skipped: $skipped,
		);
	}//end countedResult()

	/**
	 * The result of a dry-run purge, flagged as one.
	 *
	 * @param array<string, int> $byCategory Per-category counts.
	 * @param int $durationMs Wall-clock duration in ms.
	 * @param array<int, string> $skipped Skipped category names.
	 *
	 * @return CleanupResult The result, marked as a dry run.
	 */
	private function previewedResult(array $byCategory, int $durationMs, array $skipped): CleanupResult {
		return new CleanupResult(
			byCategory: $byCategory,
			totalRows: (int)array_sum(array: array_map(callback: 'intval', array: $byCategory)),
			durationMs: $durationMs,
			dryRun: true,
			scannedAt: (new DateTime())->format(format: 'Y-m-d\TH:i:s\Z'),
			skipped: $skipped,
		);
	}//end previewedResult()

	/**
	 * Run every named category's purge and collect the counts and skips.
	 *
	 * A category that is unregistered or reports itself unavailable is
	 * skipped rather than failing the whole run. On a dry run the caller
	 * has already opened a transaction, so this rolls it back on both the
	 * happy path and the failure path — REQ-CLN-003 requires a simulation
	 * to leave zero persistent side effect.
	 *
	 * @param array<int, string> $names  The category names to purge.
	 * @param bool               $dryRun True for simulation.
	 *
	 * @return array{0: array<string, int>, 1: array<int, string>} Per-category
	 *     row counts and skipped category names.
	 *
	 * @throws Throwable Re-thrown after the dry-run transaction is rolled back.
	 */
	private function runCategoryPurges(array $names, bool $dryRun): array {
		$byCategory = [];
		$skipped = [];
		try {
			foreach ($names as $name) {
				$category = $this->registry->getCategoryByName(name: $name);
				if ($category === null) {
					$skipped[] = $name;
					continue;
				}

				if ($category->isAvailable() === false) {
					$skipped[] = $name;
					continue;
				}

				$byCategory[$name] = (int)$category->purge();
			}

			if ($dryRun === true) {
				// REQ-CLN-003: rollback so the simulation has zero
				// persistent side effect.
				$this->db->rollBack();
			}
		} catch (Throwable $t) {
			if ($dryRun === true && $this->db->inTransaction() === true) {
				$this->db->rollBack();
			}

			throw $t;
		}//end try

		return [$byCategory, $skipped];
	}//end runCategoryPurges()

	/**
	 * Record the side effects of a real (non-dry-run) purge.
	 *
	 * Invalidates the scan cache (REQ-CLN-010), emits exactly one Activity
	 * event when rows were actually removed (REQ-CLN-009), and writes the
	 * audit log line.
	 *
	 * @param CleanupResult $result The completed purge result.
	 * @param array<string, int> $byCategory Per-category row counts.
	 * @param string|null $userId The actor for audit (null = system).
	 * @param string $source Origin label ('cli', 'api', 'job').
	 *
	 * @return void
	 */
	private function recordPurgeOutcome(
		CleanupResult $result,
		array $byCategory,
		?string $userId,
		string $source,
	): void {
		$this->invalidateCache();

		if ($result->getTotalRows() > 0) {
			$this->emitActivityEvent(
				result: $result,
				userId: $userId,
				source: $source,
			);
		}

		$this->reporting->logger->info(
			message: sprintf(
				'launchpad.cleanup.purge source=%s user=%s rows=%d duration_ms=%d categories=%s',
				$source,
				($userId ?? 'system'),
				$result->getTotalRows(),
				$result->getDurationMs(),
				implode(separator: ',', array: array_keys(array: $byCategory)),
			)
		);
	}//end recordPurgeOutcome()

	/**
	 * Read the most recent cached scan result.
	 *
	 * Returns `null` when the cache backend has no value (expired,
	 * never written, or unavailable). The cache is constructed lazily
	 * via {@see ICacheFactory::createDistributed()} so installs
	 * without a memory cache silently fall through to fresh scans.
	 *
	 * @return CleanupResult|null The cached result or null.
	 *
	 * @spec openspec/specs/orphaned-data-cleanup/spec.md
	 */
	#[\Override]
	public function getCachedScanResult(): ?CleanupResult {
		$payload = $this->cache()->get(key: self::CACHE_KEY_SCAN);
		if (is_array(value: $payload) === false) {
			return null;
		}

		return new CleanupResult(
			byCategory: (array)($payload['byCategory'] ?? []),
			totalRows: (int)($payload['totalRows'] ?? 0),
			durationMs: (int)($payload['durationMs'] ?? 0),
			dryRun: (bool)($payload['dryRun'] ?? false),
			scannedAt: (string)($payload['scannedAt'] ?? ''),
			skipped: (array)($payload['skipped'] ?? []),
		);
	}//end getCachedScanResult()

	/**
	 * Persist a scan result into the distributed cache for
	 * {@see self::CACHE_TTL_SECONDS} seconds.
	 *
	 * @param CleanupResult $result The result to cache.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/orphaned-data-cleanup/spec.md
	 */
	public function setCachedScanResult(CleanupResult $result): void {
		$this->cache()->set(
			key: self::CACHE_KEY_SCAN,
			value: $result->jsonSerialize(),
			ttl: self::CACHE_TTL_SECONDS,
		);
	}//end setCachedScanResult()

	/**
	 * Invalidate the cached scan result.
	 *
	 * Called automatically after every successful real purge so the
	 * next scan reflects the fresh state (REQ-CLN-010).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/orphaned-data-cleanup/spec.md
	 */
	public function invalidateCache(): void {
		$this->cache()->remove(key: self::CACHE_KEY_SCAN);
	}//end invalidateCache()

	/**
	 * Resolve the requested category-name list, normalising the
	 * "empty means all" convention.
	 *
	 * @param array<int, string> $requested The caller's list.
	 *
	 * @return array<int, string> The resolved list.
	 */
	private function resolveCategoryNames(array $requested): array {
		if (count(value: $requested) === 0) {
			return $this->registry->getCategoryNames();
		}

		return array_values(
			array: array_unique(
				array: array_filter(
					array: $requested,
					callback: static function ($value): bool {
						return is_string(value: $value) === true && $value !== '';
					}
				)
			)
		);
	}//end resolveCategoryNames()

	/**
	 * Lazily resolve the distributed cache.
	 *
	 * @return ICache The cache instance.
	 */
	private function cache(): ICache {
		if ($this->cache === null) {
			$this->cache = $this->cacheFactory->createDistributed(
				prefix: 'launchpad_cleanup'
			);
		}

		return $this->cache;
	}//end cache()

	/**
	 * Emit one Activity event summarising a real purge run.
	 *
	 * Best-effort — a misconfigured Activity backend MUST NOT cause
	 * the purge call to fail; the audit trail is still written to
	 * the PSR-3 logger by the caller.
	 *
	 * @param CleanupResult $result The purge result.
	 * @param string|null $userId The actor (null = system).
	 * @param string $source The source label.
	 *
	 * @return void
	 */
	private function emitActivityEvent(
		CleanupResult $result,
		?string $userId,
		string $source,
	): void {
		try {
			$event = $this->purgeEvent(
				userId: $userId,
				parameters: $this->purgeParameters(result: $result, source: $source)
			);

			$this->reporting->activityManager->publish(event: $event);
		} catch (IncompleteActivityException $e) {
			$this->reporting->logger->warning(
				message: sprintf(
					'launchpad.cleanup.activity_emit_failed: %s',
					$e->getMessage()
				)
			);
		} catch (Throwable $t) {
			$this->reporting->logger->warning(
				message: sprintf(
					'launchpad.cleanup.activity_emit_threw: %s',
					$t->getMessage()
				)
			);
		}//end try
	}//end emitActivityEvent()

	/**
	 * The subject parameters of the Activity event of a purge run.
	 *
	 * @param CleanupResult $result The purge result.
	 * @param string $source The source label.
	 *
	 * @return array{totalRows: int, byCategory: array<string, int>, durationMs: int, source: string}
	 */
	private function purgeParameters(CleanupResult $result, string $source): array {
		return [
			'totalRows' => $result->getTotalRows(),
			'byCategory' => $result->getByCategory(),
			'durationMs' => $result->getDurationMs(),
			'source' => $source,
		];
	}//end purgeParameters()

	/**
	 * The Activity event of a purge run, named after its source.
	 *
	 * @param string|null $userId The actor (null = system).
	 * @param array{totalRows: int, byCategory: array<string, int>, durationMs: int, source: string} $parameters The subject parameters.
	 *
	 * @return IEvent
	 */
	private function purgeEvent(?string $userId, array $parameters): IEvent {
		$event = $this->reporting->activityManager->generateEvent();
		$event->setApp(app: Application::APP_ID)
			->setType(type: self::ACTIVITY_TYPE)
			->setAffectedUser(affectedUser: ($userId ?? ''))
			->setAuthor(author: ($userId ?? ''))
			->setSubject(
				subject: 'launchpad_cleanup_purge',
				parameters: $parameters
			)
			->setObject(
				objectType: 'launchpad_cleanup',
				objectId: 0,
				objectName: $parameters['source']
			);

		return $event;
	}//end purgeEvent()
}//end class
