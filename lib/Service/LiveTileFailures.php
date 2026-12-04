<?php

/**
 * LiveTileFailures
 *
 * Remembers that fetching a live tile's reading failed, for a short backoff,
 * so the next page loads answer at once instead of waiting for the same
 * failure (live-data-tile-widget REQ-LIVETILE-003a).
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

use OCP\ICache;

/**
 * Failed fetches of live tile readings, kept beside the readings in the value cache.
 *
 * @spec openspec/changes/livetile-failure-remembered/specs/live-data-tile-widget/spec.md#requirement-req-livetile-003a-a-failed-fetch-is-remembered-for-a-short-backoff
 */
class LiveTileFailures {

	/**
	 * How long a failed fetch is remembered at most, in seconds.
	 *
	 * @var integer
	 */
	public const BACKOFF_SECONDS = 60;

	/**
	 * Cache key prefix of a remembered failure.
	 *
	 * @var string
	 */
	public const PREFIX = 'failed_';

	/**
	 * Constructor.
	 *
	 * @param ICache|null $cache The live tile value cache; without one nothing is remembered.
	 */
	public function __construct(
		private readonly ?ICache $cache,
	) {
	}//end __construct()

	/**
	 * The failure remembered for this reading: the guard's refusal it carried
	 * (`reason`, `host`), an empty array when none, or null when none is remembered.
	 *
	 * @param string $cacheKey The reading's cache key.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/livetile-failure-remembered/specs/live-data-tile-widget/spec.md#requirement-req-livetile-003a-a-failed-fetch-is-remembered-for-a-short-backoff
	 */
	public function recall(string $cacheKey): ?array {
		$raw = $this->cache?->get(self::PREFIX . $cacheKey);
		if (is_string($raw) === false) {
			return null;
		}

		$marker = json_decode(json: $raw, associative: true);
		if (is_array($marker) === false || isset($marker['failedAt']) === false) {
			return null;
		}

		if (is_array($marker['byGuard'] ?? null) === false) {
			return [];
		}

		return $marker['byGuard'];
	}//end recall()

	/**
	 * Remember a failed fetch for the backoff, never longer than the tile's refresh interval.
	 *
	 * @param string              $cacheKey The reading's cache key.
	 * @param array<string,mixed> $byGuard  The guard's refusal, or empty.
	 * @param integer             $refresh  The tile's refresh interval in seconds.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/livetile-failure-remembered/specs/live-data-tile-widget/spec.md#requirement-req-livetile-003a-a-failed-fetch-is-remembered-for-a-short-backoff
	 */
	public function remember(string $cacheKey, array $byGuard, int $refresh): void {
		$this->cache?->set(
			self::PREFIX . $cacheKey,
			json_encode(['failedAt' => time(), 'byGuard' => $byGuard]),
			min(self::BACKOFF_SECONDS, $refresh)
		);
	}//end remember()
}//end class
