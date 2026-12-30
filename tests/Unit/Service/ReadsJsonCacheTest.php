<?php

/**
 * ReadsJsonCacheTest
 *
 * The trait decodes the JSON array stored under one cache key and returns null
 * for a missing cache, a miss or a corrupt entry.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/live-data-tile-widget/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\ReadsJsonCache;
use OCP\ICache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the ReadsJsonCache trait.
 */
#[CoversClass(\OCA\LaunchPad\Service\ReadsJsonCache::class)]
class ReadsJsonCacheTest extends TestCase {

	/**
	 * Read a cache entry through an object that uses the trait.
	 *
	 * @param ICache|null $cache The cache, or null.
	 * @param string      $key   The cache key.
	 *
	 * @return array<string,mixed>|null The decoded entry.
	 */
	private static function read(?ICache $cache, string $key): ?array {
		$reader = new class () {
			use ReadsJsonCache;

			/**
			 * Expose the private reader.
			 *
			 * @param ICache|null $cache The cache, or null.
			 * @param string      $key   The cache key.
			 *
			 * @return array<string,mixed>|null The decoded entry.
			 */
			public function run(?ICache $cache, string $key): ?array {
				return $this->readCache(cache: $cache, cacheKey: $key);
			}//end run()
		};

		return $reader->run(cache: $cache, key: $key);
	}//end read()

	/**
	 * A cache that answers the given raw value for the key `k`.
	 *
	 * @param mixed $raw The value the cache returns.
	 *
	 * @return ICache&\PHPUnit\Framework\MockObject\MockObject The cache double.
	 */
	private function cacheReturning(mixed $raw): ICache {
		$cache = $this->createMock(ICache::class);
		$cache->expects($this->once())->method('get')->with('k')->willReturn($raw);

		return $cache;
	}//end cacheReturning()

	/**
	 * Without a cache subsystem nothing is read.
	 *
	 * @return void
	 */
	public function testNoCacheGivesNull(): void {
		$this->assertNull(self::read(cache: null, key: 'k'));
	}//end testNoCacheGivesNull()

	/**
	 * A stored JSON object comes back as an array.
	 *
	 * @return void
	 */
	public function testAStoredJsonObjectIsDecoded(): void {
		$cache = $this->cacheReturning(raw: '{"temp":12,"city":"Utrecht"}');

		$this->assertSame(['temp' => 12, 'city' => 'Utrecht'], self::read(cache: $cache, key: 'k'));
	}//end testAStoredJsonObjectIsDecoded()

	/**
	 * A stored empty JSON list is an empty array, not a miss.
	 *
	 * @return void
	 */
	public function testAnEmptyStoredListIsAnEmptyArray(): void {
		$cache = $this->cacheReturning(raw: '[]');

		$this->assertSame([], self::read(cache: $cache, key: 'k'));
	}//end testAnEmptyStoredListIsAnEmptyArray()

	/**
	 * A miss (the cache returns null) gives null.
	 *
	 * @return void
	 */
	public function testAMissGivesNull(): void {
		$cache = $this->cacheReturning(raw: null);

		$this->assertNull(self::read(cache: $cache, key: 'k'));
	}//end testAMissGivesNull()

	/**
	 * A corrupt entry, or one that decodes to a scalar, gives null.
	 *
	 * @return void
	 */
	public function testACorruptOrScalarEntryGivesNull(): void {
		$this->assertNull(self::read(cache: $this->cacheReturning(raw: '{not json'), key: 'k'));
		$this->assertNull(self::read(cache: $this->cacheReturning(raw: '42'), key: 'k'));
	}//end testACorruptOrScalarEntryGivesNull()
}//end class
