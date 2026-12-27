<?php

/**
 * WidgetPlacementCountsByDashboardTest
 *
 * The placement counts of many dashboards in one query per chunk, so the
 * template gallery does not ask once per template (REQ-TMPL-014).
 *
 * @category  Test
 * @package   Unit\Db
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

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WidgetPlacementMapper::class)]
#[UsesClass(WidgetPlacement::class)]
class WidgetPlacementCountsByDashboardTest extends TestCase {

	/**
	 * The counts come back by dashboard id as integers; the ids are asked as distinct integers.
	 *
	 * @return void
	 */
	public function testCountsComeBackByDashboardAsIntegers(): void {
		$recorder       = new QueryRecorder(test: $this);
		$recorder->rows = [['dashboard_id' => '3', 'cnt' => '5'], ['dashboard_id' => '1', 'cnt' => '2']];

		$counts = (new WidgetPlacementMapper($recorder->connection()))->countByDashboardIds(dashboardIds: [3, 1, 3]);

		$this->assertSame([3 => 5, 1 => 2], $counts);
		$this->assertContains('qb1.createNamedParameter([3,1], 101, null)', $recorder->calls);
		$this->assertContains('qb1.groupBy("dashboard_id")', $recorder->calls);
		$this->assertSame([], preg_grep('/^qb2\./', $recorder->calls), 'One query for a short list.');
	}//end testCountsComeBackByDashboardAsIntegers()

	/**
	 * A dashboard without placements is absent, and no ids ask nothing.
	 *
	 * @return void
	 */
	public function testNoIdsAskNothingAndAnEmptyDashboardIsAbsent(): void {
		$empty = new QueryRecorder(test: $this);
		$this->assertSame([], (new WidgetPlacementMapper($empty->connection()))->countByDashboardIds(dashboardIds: []));
		$this->assertSame([], $empty->calls);

		$none = new QueryRecorder(test: $this);
		$this->assertSame([], (new WidgetPlacementMapper($none->connection()))->countByDashboardIds(dashboardIds: [7]));
	}//end testNoIdsAskNothingAndAnEmptyDashboardIsAbsent()

	/**
	 * More than 1000 ids are asked in one query per 1000.
	 *
	 * @return void
	 */
	public function testLongListsAreAskedInChunksOfAThousand(): void {
		$recorder = new QueryRecorder(test: $this);

		(new WidgetPlacementMapper($recorder->connection()))->countByDashboardIds(dashboardIds: range(1, 1001));

		$this->assertNotSame([], preg_grep('/^qb2\./', $recorder->calls), 'A second query for id 1001.');
		$this->assertSame([], preg_grep('/^qb3\./', $recorder->calls), 'Two queries, not three.');
	}//end testLongListsAreAskedInChunksOfAThousand()
}//end class
