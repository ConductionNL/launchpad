<?php

/**
 * AnnouncementMapperTest
 *
 * Unit tests for AnnouncementMapper: the live announcements (published,
 * inside their period, newest first), the drafts of one author or of
 * everyone, and the lookup by uuid.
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

use DateTime;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Db\AnnouncementMapper;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Db\AnnouncementMapper::class)]
#[UsesClass(\OCA\LaunchPad\Db\Announcement::class)]
#[UsesTrait(\OCA\LaunchPad\Db\ColumnMatchQueries::class)]
class AnnouncementMapperTest extends TestCase {

	/**
	 * Live means published, started (or no start) and not yet ended (or no end), newest first.
	 *
	 * @return void
	 */
	public function testFindLiveIsPublishedAndInsideItsPeriod(): void {
		$recorder       = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 3, 'uuid' => 'n-3', 'title' => 'Onderhoud']];

		$live = (new AnnouncementMapper(db: $recorder->connection()))->findLive(now: new DateTime('2026-11-23T10:00:00Z'));

		$this->assertSame(expected: 'Onderhoud', actual: $live[0]->getTitle());
		$this->assertContains(needle: 'qb1.createNamedParameter("published", 2, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.andWhere(orX("isNull(\"publish_at\")", "lte(\"publish_at\", \":p2\", null)"))', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.andWhere(orX("isNull(\"expires_at\")", "gt(\"expires_at\", \":p3\", null)"))', haystack: $recorder->calls);
		$this->assertSame(
			expected: 2,
			actual: count(value: preg_grep(pattern: '/^qb1\.createNamedParameter\(DateTime, "datetime", null\)$/', array: $recorder->calls))
		);
		$this->assertContains(needle: 'qb1.orderBy("publish_at", "DESC")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.addOrderBy("id", "DESC")', haystack: $recorder->calls);
	}//end testFindLiveIsPublishedAndInsideItsPeriod()

	/**
	 * An author sees only their own drafts, most recently edited first.
	 *
	 * @return void
	 */
	public function testFindDraftsOfOneAuthor(): void {
		$recorder = new QueryRecorder(test: $this);

		$this->assertSame(expected: [], actual: (new AnnouncementMapper(db: $recorder->connection()))->findDrafts(authorId: 'alice'));
		$this->assertContains(needle: 'qb1.createNamedParameter("draft", 2, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.andWhere("eq(\"author_id\", \":p2\", null)")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.createNamedParameter("alice", 2, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.orderBy("updated_at", "DESC")', haystack: $recorder->calls);
	}//end testFindDraftsOfOneAuthor()

	/**
	 * Without an author every draft is listed, with no author filter.
	 *
	 * @return void
	 */
	public function testFindDraftsOfEveryone(): void {
		$recorder = new QueryRecorder(test: $this);

		(new AnnouncementMapper(db: $recorder->connection()))->findDrafts(authorId: null);

		$this->assertSame(expected: [], actual: preg_grep(pattern: '/author_id/', array: $recorder->calls));
		$this->assertContains(needle: 'qb1.where("eq(\"status\", \":p1\", null)")', haystack: $recorder->calls);
	}//end testFindDraftsOfEveryone()

	/**
	 * The lookup by uuid binds the uuid.
	 *
	 * @return void
	 */
	public function testFindByUuid(): void {
		$recorder       = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 5, 'uuid' => 'n-5']];

		$this->assertSame(expected: 5, actual: (new AnnouncementMapper(db: $recorder->connection()))->findByUuid(uuid: 'n-5')->getId());
		$this->assertContains(needle: 'qb1.createNamedParameter("n-5", 2, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.where("eq(\"uuid\", \":p1\", null)")', haystack: $recorder->calls);
	}//end testFindByUuid()

	/**
	 * The managers' list reads every announcement, most recently edited first, capped at 500.
	 *
	 * @return void
	 */
	public function testFindAllForManagersIsUnfilteredAndCapped(): void {
		$recorder       = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 1, 'uuid' => 'n-1', 'status' => 'draft'], ['id' => 2, 'uuid' => 'n-2', 'status' => 'published']];

		$all = (new AnnouncementMapper(db: $recorder->connection()))->findAllForManagers();

		$this->assertSame(expected: ['n-1', 'n-2'], actual: array_map(static fn (Announcement $a): ?string => $a->getUuid(), $all));
		$this->assertContains(needle: 'qb1.select("*")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.from("launchpad_announcements", null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.orderBy("updated_at", "DESC")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.setMaxResults(500)', haystack: $recorder->calls);
		$this->assertSame(expected: [], actual: preg_grep(pattern: '/where/i', array: $recorder->calls));
	}//end testFindAllForManagersIsUnfilteredAndCapped()

	/**
	 * Deleting an announcement first deletes its receipts by uuid.
	 *
	 * @return void
	 */
	public function testDeleteRemovesTheReceiptsFirst(): void {
		$recorder     = new QueryRecorder(test: $this);
		$announcement = new Announcement();
		$announcement->setId(4);
		$announcement->setUuid('n-4');

		$deleted = (new AnnouncementMapper(db: $recorder->connection()))->delete(entity: $announcement);

		$this->assertSame(expected: $announcement, actual: $deleted);
		$this->assertContains(needle: 'qb1.delete("launchpad_ann_receipts", null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.createNamedParameter("n-4", 2, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.where("eq(\\"announcement_uuid\\", \\":p1\\", null)")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.executeStatement(null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb2.delete("launchpad_announcements", null)', haystack: $recorder->calls);
	}//end testDeleteRemovesTheReceiptsFirst()

	/**
	 * Without a uuid there are no receipts to delete; only the row goes.
	 *
	 * @return void
	 */
	public function testDeleteWithoutUuidSkipsTheReceipts(): void {
		$recorder     = new QueryRecorder(test: $this);
		$announcement = new Announcement();
		$announcement->setId(4);

		(new AnnouncementMapper(db: $recorder->connection()))->delete(entity: $announcement);

		$this->assertSame(expected: [], actual: preg_grep(pattern: '/launchpad_ann_receipts/', array: $recorder->calls));
		$this->assertContains(needle: 'qb1.delete("launchpad_announcements", null)', haystack: $recorder->calls);
	}//end testDeleteWithoutUuidSkipsTheReceipts()

	/**
	 * Any other entity is refused before a query is built.
	 *
	 * @return void
	 */
	public function testDeleteRefusesAnotherEntity(): void {
		$recorder = new QueryRecorder(test: $this);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Only an announcement is deleted here');

		try {
			(new AnnouncementMapper(db: $recorder->connection()))->delete(entity: new class() extends Entity {
			});
		} finally {
			$this->assertSame(expected: [], actual: $recorder->calls);
		}
	}//end testDeleteRefusesAnotherEntity()
}//end class
