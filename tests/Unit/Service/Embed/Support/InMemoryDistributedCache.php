<?php

/**
 * A distributed cache factory whose cache keeps values in the test case, for
 * the embed subject list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service\Embed\Support;

use OCP\ICache;
use OCP\ICacheFactory;

trait InMemoryDistributedCache {

	/**
	 * What the in-memory cache holds, by key.
	 *
	 * @var array<string, mixed>
	 */
	public array $held = [];

	/**
	 * The TTL of the last set.
	 *
	 * @var integer|null
	 */
	public ?int $ttl = null;

	/**
	 * A factory whose distributed cache keeps values in $this->held.
	 *
	 * @return ICacheFactory
	 */
	private function inMemoryCacheFactory(): ICacheFactory {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => $this->held[$key] ?? null);
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value, int $ttl=0): bool {
			$this->held[$key] = $value;
			$this->ttl        = $ttl;
			return true;
		});
		$cache->method('remove')->willReturnCallback(function (string $key): bool {
			unset($this->held[$key]);
			return true;
		});
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		return $factory;
	}//end inMemoryCacheFactory()
}//end trait
