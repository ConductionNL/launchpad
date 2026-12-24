<?php

/**
 * SnapshotDebounceTest
 *
 * @category  Test
 * @package   Unit\Service\Versions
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

namespace Unit\Service\Versions;

use OCA\LaunchPad\Service\Versions\SnapshotDebounce;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The automatic-snapshot debounce window and its soft failures.
 *
 * @covers \OCA\LaunchPad\Service\Versions\SnapshotDebounce
 *
 * @spec openspec/specs/dashboard-versioning/spec.md#requirement-req-vers-002-explicit-snapshot-creation
 * @spec openspec/specs/dashboard-versioning/spec.md#requirement-req-vers-009-soft-failure-tolerance
 */
class SnapshotDebounceTest extends TestCase {

	/**
	 * A debounce on a factory that hands out the given cache (or fails).
	 *
	 * @param ICache|null $cache The cache; null makes the factory throw.
	 *
	 * @return SnapshotDebounce
	 */
	private function debounce(?ICache $cache): SnapshotDebounce {
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('createDistributed')->willReturnCallback(
			static function (string $prefix='') use ($cache): ICache {
				if ($prefix !== 'ns_' || $cache === null) {
					throw new RuntimeException(message: 'no cache');
				}

				return $cache;
			}
		);

		return new SnapshotDebounce(
			cacheFactory: $factory,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			namespace: 'ns_',
			seconds: 60
		);
	}//end debounce()

	/**
	 * Starting the window stores the dashboard's key for the window's length.
	 *
	 * @return void
	 */
	public function testStartStoresTheKeyForTheWindow(): void {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->expects($this->once())->method('set')->with('launchpad_ver_debounce_abc', 1, 60);

		$this->debounce(cache: $cache)->start(uuid: 'abc');
	}//end testStartStoresTheKeyForTheWindow()

	/**
	 * The window is active exactly when the cache holds the dashboard's key.
	 *
	 * @return void
	 */
	public function testActiveWhenTheCacheHoldsTheKey(): void {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('hasKey')->willReturnCallback(
			static fn (string $key): bool => $key === 'launchpad_ver_debounce_abc'
		);
		$debounce = $this->debounce(cache: $cache);

		$this->assertTrue(condition: $debounce->isActive(uuid: 'abc'));
		$this->assertFalse(condition: $debounce->isActive(uuid: 'other'));
	}//end testActiveWhenTheCacheHoldsTheKey()

	/**
	 * Without a cache the window is never active and starting it does nothing.
	 *
	 * @return void
	 */
	public function testNoCacheMeansNeverDebounced(): void {
		$debounce = $this->debounce(cache: null);

		$debounce->start(uuid: 'abc');
		$this->assertFalse(condition: $debounce->isActive(uuid: 'abc'));
	}//end testNoCacheMeansNeverDebounced()

	/**
	 * A failing cache lets the snapshot through instead of throwing.
	 *
	 * @return void
	 */
	public function testAFailingCacheAllowsTheSnapshot(): void {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('hasKey')->willThrowException(new RuntimeException(message: 'down'));
		$cache->method('set')->willThrowException(new RuntimeException(message: 'down'));
		$debounce = $this->debounce(cache: $cache);

		$debounce->start(uuid: 'abc');
		$this->assertFalse(condition: $debounce->isActive(uuid: 'abc'));
	}//end testAFailingCacheAllowsTheSnapshot()
}//end class
