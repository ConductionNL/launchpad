<?php

/**
 * RevocationCache unit tests (REQ-EMB-009, scenario 9.5).
 *
 * @category  Test
 * @package   Unit\Service\Embed
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/embedded-analytics/spec.md#scenario-95--cache-propagation-guarantees
 */

declare(strict_types=1);

namespace Unit\Service\Embed;

use OCA\LaunchPad\Service\Embed\RevocationCache;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RevocationCache::class)]
class RevocationCacheTest extends TestCase {

	/**
	 * The fake clock, in seconds since the revocation.
	 *
	 * @var integer
	 */
	private int $now = 0;

	/**
	 * A worker's cache that forgets an entry once its TTL has passed on the fake clock.
	 *
	 * @return RevocationCache
	 */
	private function worker(): RevocationCache {
		$entries = [];
		$cache   = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(function (string $key) use (&$entries): mixed {
			$entry = ($entries[$key] ?? null);
			if ($entry === null || $this->now >= $entry['until']) {
				return null;
			}

			return $entry['value'];
		});
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value, int $ttl=0) use (&$entries): bool {
			$entries[$key] = ['value' => $value, 'until' => ($this->now + $ttl)];
			return true;
		});
		$cache->method('remove')->willReturnCallback(function (string $key) use (&$entries): bool {
			unset($entries[$key]);
			return true;
		});

		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		return new RevocationCache($factory);
	}//end worker()

	/**
	 * Worker A refreshes right after the revocation and refuses; worker B,
	 * which cached the token as valid just before, accepts it until its entry
	 * expires and refuses from the 60-second bound on.
	 *
	 * @return void
	 */
	public function testTheSixtySecondWindowBoundsEveryWorker(): void {
		$revoked = false;
		$store   = static function () use (&$revoked): bool {
			return $revoked;
		};
		$workerA = $this->worker();
		$workerB = $this->worker();

		$this->now = 0;
		$this->assertFalse($workerB->isRevoked(tokenId: 't-1', lookup: $store));
		$revoked = true;

		$this->now = 1;
		$this->assertTrue($workerA->isRevoked(tokenId: 't-1', lookup: $store));

		$this->now = 50;
		$this->assertFalse($workerB->isRevoked(tokenId: 't-1', lookup: $store));
		$this->now = 59;
		$this->assertFalse($workerB->isRevoked(tokenId: 't-1', lookup: $store));

		$this->now = 61;
		$this->assertTrue($workerB->isRevoked(tokenId: 't-1', lookup: $store));
		$this->assertSame(60, RevocationCache::TTL);
	}//end testTheSixtySecondWindowBoundsEveryWorker()

	/**
	 * A revocation marked on a worker refuses there at once, and a purge makes
	 * the worker read the store again.
	 *
	 * @return void
	 */
	public function testAMarkedRevocationRefusesAtOnceAndAPurgeRereadsTheStore(): void {
		$lookups = 0;
		$store   = static function () use (&$lookups): bool {
			$lookups++;
			return false;
		};
		$worker  = $this->worker();

		$worker->markRevoked(tokenId: 't-2');
		$this->assertTrue($worker->isRevoked(tokenId: 't-2', lookup: $store));
		$this->assertSame(0, $lookups);

		$worker->purge(tokenId: 't-2');
		$this->assertFalse($worker->isRevoked(tokenId: 't-2', lookup: $store));
		$this->assertSame(1, $lookups);
	}//end testAMarkedRevocationRefusesAtOnceAndAPurgeRereadsTheStore()
}//end class
