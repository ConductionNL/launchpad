<?php

/**
 * LiveTileFailuresTest
 *
 * Unit tests for LiveTileFailures::recall(): nothing remembered, an
 * unusable marker, a failure without a guard refusal, and the guard's
 * refusal itself.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\LiveTileFailures;
use OCP\ICache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\LiveTileFailures::class)]
class LiveTileFailuresTest extends TestCase {

	/**
	 * The failures over a cache holding the given marker for key `k`.
	 *
	 * @param mixed $marker What the cache holds.
	 *
	 * @return LiveTileFailures
	 */
	private function failures(mixed $marker): LiveTileFailures {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(
			static fn (string $key): mixed => ($key === LiveTileFailures::PREFIX . 'k' ? $marker : null)
		);

		return new LiveTileFailures(cache: $cache);
	}//end failures()

	/**
	 * Nothing remembered, or a marker that is not a failure, recalls null.
	 *
	 * @return void
	 */
	public function testNothingUsableRemembered(): void {
		$this->assertNull((new LiveTileFailures(cache: null))->recall(cacheKey: 'k'));
		$this->assertNull($this->failures(marker: null)->recall(cacheKey: 'k'));
		$this->assertNull($this->failures(marker: '{broken')->recall(cacheKey: 'k'));
		$this->assertNull($this->failures(marker: '{"byGuard":{"reason":"x"}}')->recall(cacheKey: 'k'));
	}//end testNothingUsableRemembered()

	/**
	 * A failure without a guard refusal recalls an empty refusal; with one, the refusal.
	 *
	 * @return void
	 */
	public function testAFailureRecallsItsGuardRefusal(): void {
		$this->assertSame(expected: [], actual: $this->failures(marker: '{"failedAt":1764412800}')->recall(cacheKey: 'k'));
		$this->assertSame(
			expected: ['reason' => 'private_address', 'host' => '10.0.0.4'],
			actual: $this->failures(marker: '{"failedAt":1764412800,"byGuard":{"reason":"private_address","host":"10.0.0.4"}}')->recall(cacheKey: 'k')
		);
	}//end testAFailureRecallsItsGuardRefusal()
}//end class
