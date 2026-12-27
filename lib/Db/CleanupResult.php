<?php

/**
 * CleanupResult DTO
 *
 * Plain value object describing the outcome of a `scan` or `purge`
 * call on the orphaned-data-cleanup pipeline. REQ-CLN-001..006.
 *
 * Carries:
 *  - per-category counts (`byCategory`),
 *  - total row count across all categories,
 *  - duration in milliseconds,
 *  - whether the operation was a dry-run (purge only),
 *  - the timestamp the result was produced (used by the cache layer
 *    to surface "cached: true / cachedAt" hints in REQ-CLN-010),
 *  - the list of categories that were skipped (e.g. because the
 *    underlying feature table doesn't exist yet — REQ-CLN-001
 *    "Scan handles missing tables gracefully").
 *
 * This is NOT a Nextcloud Entity — it never touches the database. It
 * is a plain DTO so the `--dry-run` path can construct/return one
 * without any persistence side effect.
 *
 * @category  Database
 * @package   OCA\LaunchPad\Db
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

namespace OCA\LaunchPad\Db;

use DateTime;
use JsonSerializable;

/**
 * Per-category cleanup result DTO.
 */
class CleanupResult implements JsonSerializable {
	/**
	 * Constructor.
	 *
	 * @param array<string, int> $byCategory Per-category orphan counts.
	 * @param int $totalRows Sum of `byCategory` values.
	 * @param int $durationMs Wall-clock duration in
	 *                        milliseconds.
	 * @param bool $dryRun True for dry-run purges; the
	 *                     scan path always sets this
	 *                     to `false`.
	 * @param string $scannedAt ISO-8601 timestamp the
	 *                          result was produced
	 *                          (`Y-m-d\TH:i:s\Z` UTC).
	 * @param array<int, string> $skipped Categories that were
	 *                                    skipped (missing tables,
	 *                                    disabled feature).
	 */
	public function __construct(
		private array $byCategory,
		private int $totalRows,
		private int $durationMs,
		private bool $dryRun,
		private string $scannedAt,
		private array $skipped = [],
	) {
	}//end __construct()

	/**
	 * Build a CleanupResult from a per-category map.
	 *
	 * Sums `byCategory` to derive `totalRows` and stamps `scannedAt`
	 * with the current UTC time. Convenience constructor for the scan
	 * path and for a purge that was really run.
	 *
	 * @param array<string, int> $byCategory Per-category counts.
	 * @param int $durationMs Wall-clock duration in ms.
	 * @param array<int, string> $skipped Skipped category names.
	 *
	 * @return CleanupResult The constructed DTO.
	 */
	public static function fromCounts(
		array $byCategory,
		int $durationMs,
		array $skipped = [],
	): CleanupResult {
		return new CleanupResult(
			byCategory: $byCategory,
			totalRows: self::totalOf(byCategory: $byCategory),
			durationMs: $durationMs,
			dryRun: false,
			scannedAt: self::now(),
			skipped: $skipped,
		);
	}//end fromCounts()

	/**
	 * Build the CleanupResult of a dry-run purge from a per-category map.
	 *
	 * Same as `fromCounts`, except `isDryRun()` answers true.
	 *
	 * @param array<string, int> $byCategory Per-category counts.
	 * @param int $durationMs Wall-clock duration in ms.
	 * @param array<int, string> $skipped Skipped category names.
	 *
	 * @return CleanupResult The constructed DTO.
	 */
	public static function fromDryRunCounts(
		array $byCategory,
		int $durationMs,
		array $skipped = [],
	): CleanupResult {
		return new CleanupResult(
			byCategory: $byCategory,
			totalRows: self::totalOf(byCategory: $byCategory),
			durationMs: $durationMs,
			dryRun: true,
			scannedAt: self::now(),
			skipped: $skipped,
		);
	}//end fromDryRunCounts()

	/**
	 * The sum of a per-category map.
	 *
	 * @param array<string, int> $byCategory Per-category counts.
	 *
	 * @return int The total.
	 */
	private static function totalOf(array $byCategory): int {
		$total = 0;
		foreach ($byCategory as $count) {
			$total += (int)$count;
		}

		return $total;
	}//end totalOf()

	/**
	 * The current UTC time as an ISO-8601 stamp.
	 *
	 * @return string The timestamp.
	 */
	private static function now(): string {
		return (new DateTime())->format(format: 'Y-m-d\TH:i:s\Z');
	}//end now()

	/**
	 * Get the per-category orphan count map.
	 *
	 * @return array<string, int> The per-category counts.
	 */
	public function getByCategory(): array {
		return $this->byCategory;
	}//end getByCategory()

	/**
	 * Get the total row count across all categories.
	 *
	 * @return int The total.
	 */
	public function getTotalRows(): int {
		return $this->totalRows;
	}//end getTotalRows()

	/**
	 * Get the wall-clock duration in milliseconds.
	 *
	 * @return int The duration.
	 */
	public function getDurationMs(): int {
		return $this->durationMs;
	}//end getDurationMs()

	/**
	 * Whether this result represents a dry-run.
	 *
	 * @return bool True for dry-run, false otherwise.
	 */
	public function isDryRun(): bool {
		return $this->dryRun;
	}//end isDryRun()

	/**
	 * Get the ISO-8601 UTC timestamp the result was produced.
	 *
	 * @return string The timestamp.
	 */
	public function getScannedAt(): string {
		return $this->scannedAt;
	}//end getScannedAt()

	/**
	 * Get the list of category names that were skipped (missing
	 * tables, disabled feature, etc).
	 *
	 * @return array<int, string> The skipped category names.
	 */
	public function getSkipped(): array {
		return $this->skipped;
	}//end getSkipped()

	/**
	 * Serialize to JSON for API responses.
	 *
	 * @return array The serialized result.
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'byCategory' => $this->byCategory,
			'totalRows' => $this->totalRows,
			'durationMs' => $this->durationMs,
			'dryRun' => $this->dryRun,
			'scannedAt' => $this->scannedAt,
			'skipped' => $this->skipped,
		];
	}//end jsonSerialize()
}//end class
