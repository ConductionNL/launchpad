<?php

/**
 * AdminHealthService
 *
 * The figures the admin Health card shows: database, background jobs,
 * news feeds and the storage widget files take.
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

use OCA\LaunchPad\Db\FeedCacheMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IAppData;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Throwable;

/**
 * Reads the Health card figures (REQ-ASET-026).
 *
 * @spec openspec/changes/archive/2026-11-29-admin-board-differences/specs/admin-settings/spec.md
 */
class AdminHealthService {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db        The database the check queries.
	 * @param IAppConfig      $appConfig Holds core's last cron run.
	 * @param FeedCacheMapper $feeds     The cached news feeds and their last failure.
	 * @param IAppData        $appData   Launchpad's widget files.
	 * @param ITimeFactory    $time      The clock for the check time.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IAppConfig $appConfig,
		private readonly FeedCacheMapper $feeds,
		private readonly IAppData $appData,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * The Health card figures.
	 *
	 * @return array{checkedAt: int, database: bool, lastCron: int|null, feeds: array{total: int, failing: int}, storageBytes: int}
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-board-differences/specs/admin-settings/spec.md
	 */
	public function figures(): array {
		$lastCron = $this->appConfig->getValueInt(app: 'core', key: 'lastcron', default: 0);
		if ($lastCron <= 0) {
			$lastCron = null;
		}

		return [
			'checkedAt'    => $this->time->getTime(),
			'database'     => $this->databaseAnswers(),
			'lastCron'     => $lastCron,
			'feeds'        => $this->feedFigures(),
			'storageBytes' => $this->storageBytes(),
		];
	}//end figures()

	/**
	 * Whether the database answers a trivial query.
	 *
	 * @return bool True when it does.
	 */
	private function databaseAnswers(): bool {
		try {
			$result = $this->db->executeQuery(sql: 'SELECT 1');
			$result->closeCursor();
			return true;
		} catch (Throwable) {
			return false;
		}
	}//end databaseAnswers()

	/**
	 * How many news feeds launchpad refreshes, and how many failed their last fetch.
	 *
	 * @return array{total: int, failing: int}
	 */
	private function feedFigures(): array {
		try {
			$rows = $this->feeds->findAll();
		} catch (Throwable) {
			return ['total' => 0, 'failing' => 0];
		}

		$failing = 0;
		foreach ($rows as $row) {
			if ((string) $row->getLastFailureReason() !== '') {
				$failing++;
			}
		}

		return ['total' => count($rows), 'failing' => $failing];
	}//end feedFigures()

	/**
	 * The bytes the files in launchpad's app data folders take.
	 *
	 * @return int The total size in bytes.
	 */
	private function storageBytes(): int {
		$total = 0;
		try {
			foreach ($this->appData->getDirectoryListing() as $folder) {
				foreach ($folder->getDirectoryListing() as $file) {
					$total += (int) $file->getSize();
				}
			}
		} catch (Throwable) {
			return $total;
		}

		return $total;
	}//end storageBytes()
}//end class
