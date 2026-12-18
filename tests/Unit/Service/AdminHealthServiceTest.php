<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Db\FeedCache;
use OCA\LaunchPad\Db\FeedCacheMapper;
use OCA\LaunchPad\Service\AdminHealthService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\IResult;
use OCP\Files\IAppData;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class AdminHealthServiceTest extends TestCase {
	private function feed(?string $failure): FeedCache {
		$row = new FeedCache();
		$row->setLastFailureReason($failure);
		return $row;
	}

	private function service(IDBConnection $db, int $lastCron, array $feeds, array $sizes): AdminHealthService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->with('core', 'lastcron', 0)->willReturn($lastCron);
		$mapper = $this->createMock(FeedCacheMapper::class);
		$mapper->method('findAll')->willReturn($feeds);
		$files = array_map(function (int $size): ISimpleFile {
			$file = $this->createMock(ISimpleFile::class);
			$file->method('getSize')->willReturn($size);
			return $file;
		}, $sizes);
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('getDirectoryListing')->willReturn($files);
		$appData = $this->createMock(IAppData::class);
		$appData->method('getDirectoryListing')->willReturn([$folder]);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1764412800);

		return new AdminHealthService(db: $db, appConfig: $appConfig, feeds: $mapper, appData: $appData, time: $time);
	}

	public function testFiguresReportTheDatabaseCronFeedsAndStorage(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturn($this->createMock(IResult::class));

		$figures = $this->service(
			db: $db,
			lastCron: 1764410000,
			feeds: [$this->feed(null), $this->feed('timeout'), $this->feed('')],
			sizes: [1000, 24]
		)->figures();

		$this->assertSame([
			'checkedAt' => 1764412800,
			'database' => true,
			'lastCron' => 1764410000,
			'feeds' => ['total' => 3, 'failing' => 1],
			'storageBytes' => 1024,
		], $figures);
	}

	public function testAnUnreachableDatabaseAndNoCronRunAreReported(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willThrowException(new RuntimeException('gone'));

		$figures = $this->service(db: $db, lastCron: 0, feeds: [], sizes: [])->figures();

		$this->assertFalse($figures['database']);
		$this->assertNull($figures['lastCron']);
		$this->assertSame(['total' => 0, 'failing' => 0], $figures['feeds']);
		$this->assertSame(0, $figures['storageBytes']);
	}

	/**
	 * Feeds that cannot be read count as none; storage that fails part-way counts what was read.
	 *
	 * @return void
	 */
	public function testUnreadableFeedsAndStorageAreReportedAsFarAsRead(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturn(1764410000);
		$mapper = $this->createMock(FeedCacheMapper::class);
		$mapper->method('findAll')->willThrowException(new RuntimeException('table missing'));
		$file = $this->createMock(ISimpleFile::class);
		$file->method('getSize')->willReturn(300);
		$readable = $this->createMock(ISimpleFolder::class);
		$readable->method('getDirectoryListing')->willReturn([$file]);
		$broken = $this->createMock(ISimpleFolder::class);
		$broken->method('getDirectoryListing')->willThrowException(new RuntimeException('storage gone'));
		$appData = $this->createMock(IAppData::class);
		$appData->method('getDirectoryListing')->willReturn([$readable, $broken, $readable]);
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturn($this->createMock(IResult::class));

		$figures = (new AdminHealthService(
			db: $db,
			appConfig: $appConfig,
			feeds: $mapper,
			appData: $appData,
			time: $this->createMock(ITimeFactory::class)
		))->figures();

		$this->assertSame(['total' => 0, 'failing' => 0], $figures['feeds']);
		$this->assertSame(300, $figures['storageBytes']);
	}
}
