<?php

/**
 * AnnouncementFollowMapper test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\AnnouncementFollowMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * Pins the queries behind following an announcement category.
 */
#[CoversClass(\OCA\LaunchPad\Db\AnnouncementFollowMapper::class)]
#[UsesClass(\OCA\LaunchPad\Db\AnnouncementFollow::class)]
#[UsesTrait(\OCA\LaunchPad\Db\ColumnMatchQueries::class)]
class AnnouncementFollowMapperTest extends TestCase {

	/**
	 * A user's follows are read by user id from the follows table.
	 *
	 * @return void
	 */
	public function testFindByUserReadsTheUsersFollows(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 1, 'user_id' => 'alice', 'category' => 'hr']];

		$rows = (new AnnouncementFollowMapper($recorder->connection()))->findByUser('alice');

		$this->assertCount(1, $rows);
		$this->assertSame('hr', $rows[0]->getCategory());
		$this->assertContains('qb1.from("launchpad_ann_follows", null)', $recorder->calls);
		$this->assertContains('qb1.createNamedParameter("alice", 2, null)', $recorder->calls);
		$this->assertContains('qb1.expr.eq("user_id", ":p1", null)', $recorder->calls);
	}//end testFindByUserReadsTheUsersFollows()

	/**
	 * A category's followers are read by category.
	 *
	 * @return void
	 */
	public function testFindByCategoryReadsTheFollowers(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 2, 'user_id' => 'bob', 'category' => 'it'], ['id' => 3, 'user_id' => 'carol', 'category' => 'it']];

		$rows = (new AnnouncementFollowMapper($recorder->connection()))->findByCategory('it');

		$this->assertSame(['bob', 'carol'], array_map(static fn ($row): string => (string)$row->getUserId(), $rows));
		$this->assertContains('qb1.expr.eq("category", ":p1", null)', $recorder->calls);
		$this->assertContains('qb1.createNamedParameter("it", 2, null)', $recorder->calls);
	}//end testFindByCategoryReadsTheFollowers()

	/**
	 * Unfollowing deletes the one user and category row.
	 *
	 * @return void
	 */
	public function testUnfollowDeletesTheUsersCategoryRow(): void {
		$recorder = new QueryRecorder(test: $this);

		(new AnnouncementFollowMapper($recorder->connection()))->unfollow('alice', 'hr');

		$this->assertContains('qb1.delete("launchpad_ann_follows", null)', $recorder->calls);
		$this->assertContains('qb1.expr.eq("user_id", ":p1", null)', $recorder->calls);
		$this->assertContains('qb1.expr.eq("category", ":p2", null)', $recorder->calls);
		$this->assertContains('qb1.createNamedParameter("hr", 2, null)', $recorder->calls);
		$this->assertContains('qb1.executeStatement(null)', $recorder->calls);
	}//end testUnfollowDeletesTheUsersCategoryRow()
}//end class
