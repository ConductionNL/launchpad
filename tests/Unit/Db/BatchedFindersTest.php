<?php

/**
 * BatchedFindersTest
 *
 * The finders that read many rows in one query: dashboards by id, shares by
 * dashboard, placements by announcement key and a user's receipts by
 * announcement key.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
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

namespace Unit\Db;

use OCA\LaunchPad\Db\AcknowledgementMapper;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the IN queries of the batched finders.
 */
#[CoversTrait(\OCA\LaunchPad\Db\ColumnMatchQueries::class)]
#[CoversClass(\OCA\LaunchPad\Db\DashboardMapper::class)]
#[CoversClass(\OCA\LaunchPad\Db\DashboardShareMapper::class)]
#[CoversClass(\OCA\LaunchPad\Db\AcknowledgementMapper::class)]
#[CoversTrait(\OCA\LaunchPad\Db\AcknowledgeablePlacementQueries::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\DashboardShare::class)]
#[UsesClass(\OCA\LaunchPad\Db\Acknowledgement::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacementMapper::class)]
class BatchedFindersTest extends TestCase {

	/**
	 * Dashboards by id: one query over the distinct ids, bound as integers, ordered by id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function testDashboardsByIdAreOneIntegerInQuery(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 1, 'uuid' => 'd-1'], ['id' => 3, 'uuid' => 'd-3']];

		$found = (new DashboardMapper($recorder->connection()))->findByIds(ids: [3, 1, 3]);

		$this->assertSame(expected: [1, 3], actual: array_map(static fn ($dashboard): int => $dashboard->getId(), $found));
		$this->assertContains(needle: 'qb1.createNamedParameter([3,1], 101, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.andWhere("in(\"id\", \":p1\", null)")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.orderBy("id", "ASC")', haystack: $recorder->calls);
		$this->assertSame(expected: [], actual: preg_grep('/^qb2\./', $recorder->calls), message: 'one query');
	}//end testDashboardsByIdAreOneIntegerInQuery()

	/**
	 * No ids, no query; more than 1000 ids, one query per 1000.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function testNoIdsAskNothingAndLongListsAreChunked(): void {
		$empty = new QueryRecorder(test: $this);
		$this->assertSame(expected: [], actual: (new DashboardShareMapper($empty->connection()))->findByDashboardIds(dashboardIds: []));
		$this->assertSame(expected: [], actual: $empty->calls);

		$long = new QueryRecorder(test: $this);
		(new DashboardShareMapper($long->connection()))->findByDashboardIds(dashboardIds: range(1, 1001));
		$second = preg_grep('/^qb2\.andWhere\("in\(\\\\"dashboard_id\\\\"/', $long->calls);
		$this->assertNotSame(expected: [], actual: $second, message: 'a second query for id 1001');
		$this->assertSame(expected: [], actual: preg_grep('/^qb3\./', $long->calls), message: 'two queries');
		$this->assertContains(needle: 'qb1.orderBy("created_at", "ASC")', haystack: $long->calls);
	}//end testNoIdsAskNothingAndLongListsAreChunked()

	/**
	 * A user's receipts for several announcements: the user is matched, the keys bound as a string list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function testReceiptsForSeveralAnnouncementsAreOneQuery(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 1, 'announcement_key' => 'ak-a', 'user_id' => 'alice', 'content_version' => 2]];

		$found = (new AcknowledgementMapper($recorder->connection()))->findByUserForAnnouncements(userId: 'alice', announcementKeys: ['ak-a', 'ak-b']);

		$this->assertSame(expected: 2, actual: $found[0]->getContentVersion());
		$this->assertContains(needle: 'qb1.where("eq(\"user_id\", \":p1\", null)")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.createNamedParameter(["ak-a","ak-b"], 102, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.andWhere("in(\"announcement_key\", \":p2\", null)")', haystack: $recorder->calls);
	}//end testReceiptsForSeveralAnnouncementsAreOneQuery()

	/**
	 * The placements of several announcements, oldest first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function testPlacementsOfSeveralAnnouncementsAreOneQuery(): void {
		$recorder = new QueryRecorder(test: $this);

		(new WidgetPlacementMapper($recorder->connection()))->findByAnnouncementKeys(announcementKeys: ['ak-a', 'ak-b']);

		$this->assertContains(needle: 'qb1.andWhere("in(\"announcement_key\", \":p1\", null)")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.orderBy("id", "ASC")', haystack: $recorder->calls);
	}//end testPlacementsOfSeveralAnnouncementsAreOneQuery()
}//end class
