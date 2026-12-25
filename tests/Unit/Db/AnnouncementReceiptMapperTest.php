<?php

/**
 * AnnouncementReceiptMapperTest
 *
 * Unit tests for AnnouncementReceiptMapper: one reader's receipt, every
 * receipt of an announcement, one reader's receipts among several
 * announcements, the grouped seen/confirmed counts and the delete.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\AnnouncementReceiptMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Db\AnnouncementReceiptMapper::class)]
#[UsesClass(\OCA\LaunchPad\Db\AnnouncementReceipt::class)]
#[UsesTrait(\OCA\LaunchPad\Db\ColumnMatchQueries::class)]
class AnnouncementReceiptMapperTest extends TestCase {

	/**
	 * One reader's receipt is matched on uuid and user, and is the first row.
	 *
	 * @return void
	 */
	public function testFindOneMatchesUuidAndUser(): void {
		$recorder       = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 4, 'announcement_uuid' => 'a-1', 'user_id' => 'alice']];

		$receipt = (new AnnouncementReceiptMapper(db: $recorder->connection()))->findOne(uuid: 'a-1', userId: 'alice');

		$this->assertSame(expected: 4, actual: $receipt?->getId());
		$this->assertContains(needle: 'qb1.from("launchpad_ann_receipts", null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.createNamedParameter("a-1", 2, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.createNamedParameter("alice", 2, null)', haystack: $recorder->calls);
	}//end testFindOneMatchesUuidAndUser()

	/**
	 * Without a row there is no receipt.
	 *
	 * @return void
	 */
	public function testFindOneWithoutARowIsNull(): void {
		$recorder = new QueryRecorder(test: $this);

		$this->assertNull((new AnnouncementReceiptMapper(db: $recorder->connection()))->findOne(uuid: 'a-1', userId: 'bob'));
	}//end testFindOneWithoutARowIsNull()

	/**
	 * Every receipt of one announcement is matched on its uuid.
	 *
	 * @return void
	 */
	public function testFindByAnnouncementMatchesTheUuid(): void {
		$recorder       = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 1, 'announcement_uuid' => 'a-2'], ['id' => 2, 'announcement_uuid' => 'a-2']];

		$receipts = (new AnnouncementReceiptMapper(db: $recorder->connection()))->findByAnnouncement(uuid: 'a-2');

		$this->assertCount(expectedCount: 2, haystack: $receipts);
		$this->assertContains(needle: 'qb1.createNamedParameter("a-2", 2, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.where("eq(\"announcement_uuid\", \":p1\", null)")', haystack: $recorder->calls);
	}//end testFindByAnnouncementMatchesTheUuid()

	/**
	 * No announcements asked means no query and no receipts.
	 *
	 * @return void
	 */
	public function testFindByUserAmongNothingRunsNoQuery(): void {
		$recorder = new QueryRecorder(test: $this);

		$this->assertSame(expected: [], actual: (new AnnouncementReceiptMapper(db: $recorder->connection()))->findByUserAmong(userId: 'alice', uuids: []));
		$this->assertSame(expected: [], actual: $recorder->calls);
	}//end testFindByUserAmongNothingRunsNoQuery()

	/**
	 * A reader's receipts among several announcements bind the uuids as a re-indexed string array.
	 *
	 * @return void
	 */
	public function testFindByUserAmongBindsTheUuidsAsAnArray(): void {
		$recorder       = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 7, 'announcement_uuid' => 'a-1', 'user_id' => 'alice']];

		$receipts = (new AnnouncementReceiptMapper(db: $recorder->connection()))->findByUserAmong(
			userId: 'alice',
			uuids: [3 => 'a-1', 9 => 'a-2']
		);

		$this->assertSame(expected: 7, actual: $receipts[0]->getId());
		$this->assertContains(needle: 'qb1.createNamedParameter("alice", 2, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.createNamedParameter(["a-1","a-2"], 102, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.expr.in("announcement_uuid", ":p2", null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.andWhere("in(\"announcement_uuid\", \":p2\", null)")', haystack: $recorder->calls);
	}//end testFindByUserAmongBindsTheUuidsAsAnArray()

	/**
	 * No announcements asked means no counts and no query.
	 *
	 * @return void
	 */
	public function testCountsForNothingRunsNoQuery(): void {
		$recorder = new QueryRecorder(test: $this);

		$this->assertSame(expected: [], actual: (new AnnouncementReceiptMapper(db: $recorder->connection()))->countsFor(uuids: []));
		$this->assertSame(expected: [], actual: $recorder->calls);
	}//end testCountsForNothingRunsNoQuery()

	/**
	 * The counts are grouped per announcement and cast to integers, keyed by uuid.
	 *
	 * @return void
	 */
	public function testCountsForGroupsPerAnnouncement(): void {
		$recorder       = new QueryRecorder(test: $this);
		$recorder->rows = [
			['announcement_uuid' => 'a-1', 'seen' => '5', 'confirmed' => '2'],
			['announcement_uuid' => 'a-2', 'seen' => '1', 'confirmed' => '0'],
		];

		$counts = (new AnnouncementReceiptMapper(db: $recorder->connection()))->countsFor(uuids: [5 => 'a-1', 6 => 'a-2', 7 => 'a-3']);

		$this->assertSame(
			expected: [
				'a-1' => ['seen' => 5, 'confirmed' => 2],
				'a-2' => ['seen' => 1, 'confirmed' => 0],
			],
			actual: $counts
		);
		$this->assertContains(needle: 'qb1.select("announcement_uuid")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.selectAlias(count("seen_at", ""), "seen")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.selectAlias(count("confirmed_at", ""), "confirmed")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.from("launchpad_ann_receipts", null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.createNamedParameter(["a-1","a-2","a-3"], 102, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.groupBy("announcement_uuid")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.executeQuery(null)', haystack: $recorder->calls);
	}//end testCountsForGroupsPerAnnouncement()

	/**
	 * Deleting an announcement's receipts issues one DELETE on its uuid.
	 *
	 * @return void
	 */
	public function testDeleteByAnnouncementDeletesItsReceipts(): void {
		$recorder = new QueryRecorder(test: $this);

		(new AnnouncementReceiptMapper(db: $recorder->connection()))->deleteByAnnouncement(uuid: 'a-9');

		$this->assertContains(needle: 'qb1.delete("launchpad_ann_receipts", null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.createNamedParameter("a-9", 2, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.executeStatement(null)', haystack: $recorder->calls);
	}//end testDeleteByAnnouncementDeletesItsReceipts()
}//end class
