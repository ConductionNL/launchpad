<?php

/**
 * SnapshotDebounce
 *
 * The per-dashboard debounce window of automatic version snapshots
 * (REQ-VERS-001): at most one automatic snapshot per window. Backed by the
 * distributed cache; when no cache is available the window is never active,
 * so a snapshot is captured rather than lost.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\Versions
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

namespace OCA\LaunchPad\Service\Versions;

use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Whether a dashboard was snapshotted within the debounce window.
 *
 * @spec openspec/specs/dashboard-versioning/spec.md
 */
class SnapshotDebounce {

	/**
	 * The ICache used for the debounce keys, resolved on first use. The
	 * factory may legally return a no-op cache (NullCache) on dev installs
	 * without APCu/Redis; the debounce is then skipped (design D2).
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor
	 *
	 * @param ICacheFactory   $cacheFactory NC cache factory supplying the backing store.
	 * @param LoggerInterface $logger       PSR logger.
	 * @param string          $namespace    The cache namespace.
	 * @param integer         $seconds      The length of the window, in seconds.
	 */
	public function __construct(
		private readonly ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
		private readonly string $namespace,
		private readonly int $seconds,
	) {
	}//end __construct()

	/**
	 * Whether the dashboard's debounce window is currently active.
	 *
	 * Soft-fails to "not debounced" when no cache is available or the cache
	 * fails, so the snapshot is still captured.
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return boolean Whether automatic snapshot capture should be skipped.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md#requirement-req-vers-002-explicit-snapshot-creation
	 * @spec openspec/specs/dashboard-versioning/spec.md#requirement-req-vers-009-soft-failure-tolerance
	 */
	public function isActive(string $uuid): bool {
		$cache = $this->cache();
		if ($cache === null) {
			return false;
		}

		try {
			return $cache->hasKey(key: $this->key(uuid: $uuid));
		} catch (Throwable $t) {
			$this->logger->debug(
				message: 'launchpad: debounce check failed, allowing snapshot',
				context: ['exception' => $t]
			);
			return false;
		}
	}//end isActive()

	/**
	 * Start the dashboard's debounce window: it was just snapshotted.
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md#requirement-req-vers-002-explicit-snapshot-creation
	 */
	public function start(string $uuid): void {
		$cache = $this->cache();
		if ($cache === null) {
			return;
		}

		try {
			$cache->set(
				key: $this->key(uuid: $uuid),
				value: 1,
				ttl: $this->seconds
			);
		} catch (Throwable $t) {
			$this->logger->debug(
				message: 'launchpad: failed to set debounce key',
				context: ['exception' => $t]
			);
		}
	}//end start()

	/**
	 * The cache key of a dashboard's debounce window.
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return string The cache key.
	 */
	private function key(string $uuid): string {
		return 'launchpad_ver_debounce_' . $uuid;
	}//end key()

	/**
	 * Resolve and memoise the underlying ICache.
	 *
	 * @return ICache|null The cache, or null when none is available.
	 */
	private function cache(): ?ICache {
		if ($this->cache !== null) {
			return $this->cache;
		}

		try {
			$this->cache = $this->cacheFactory->createDistributed(
				prefix: $this->namespace
			);
		} catch (Throwable $t) {
			$this->logger->debug(
				message: 'launchpad: cache factory unavailable',
				context: ['exception' => $t]
			);
			$this->cache = null;
		}

		return $this->cache;
	}//end cache()
}//end class
