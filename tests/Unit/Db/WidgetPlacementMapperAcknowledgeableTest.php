<?php

/**
 * WidgetPlacementMapperAcknowledgeableTest
 *
 * Pins the read of the acknowledgeable placements of a set of dashboards
 * (AcknowledgementService::getPending, on every Workspace render): one query
 * per 1000 dashboards, only placements that require an acknowledgement and
 * name their announcement, none for no dashboards.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\WidgetPlacementMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for WidgetPlacementMapper::findAcknowledgeableByDashboardIds().
 */
#[CoversClass(\OCA\LaunchPad\Db\WidgetPlacementMapper::class)]
#[CoversTrait(\OCA\LaunchPad\Db\AcknowledgeablePlacementQueries::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
class WidgetPlacementMapperAcknowledgeableTest extends TestCase {

	/**
	 * One query over the distinct dashboards, filtered to placements that ask for an acknowledgement.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 *
	 * @return void
	 */
	public function testOneQueryForTheAcknowledgeablePlacementsOfTheDashboards(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [
			['id' => 20, 'dashboard_id' => 2, 'widget_id' => 'launchpad_text', 'requires_acknowledgement' => 1, 'announcement_key' => 'ak-in'],
		];

		$mapper = new WidgetPlacementMapper($recorder->connection());
		$found = $mapper->findAcknowledgeableByDashboardIds(dashboardIds: [2, 5, 2]);

		$this->assertCount(expectedCount: 1, haystack: $found);
		$this->assertSame(expected: 20, actual: $found[0]->getId());
		$this->assertSame(expected: [], actual: preg_grep('/^qb2\./', $recorder->calls), message: 'one query builder, one query');
		$this->assertContains(needle: 'qb1.from("launchpad_widget_placements", null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.createNamedParameter([2,5], 101, null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.where("in(\"dashboard_id\", \":p1\", null)")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.andWhere("eq(\"requires_acknowledgement\", \":p2\", null)")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.andWhere("isNotNull(\"announcement_key\")")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.orderBy("sort_order", "ASC")', haystack: $recorder->calls);
	}//end testOneQueryForTheAcknowledgeablePlacementsOfTheDashboards()

	/**
	 * No dashboards, no query.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 *
	 * @return void
	 */
	public function testNoDashboardsSendNoQuery(): void {
		$recorder = new QueryRecorder(test: $this);

		$mapper = new WidgetPlacementMapper($recorder->connection());
		$this->assertSame(expected: [], actual: $mapper->findAcknowledgeableByDashboardIds(dashboardIds: []));
		$this->assertSame(expected: [], actual: preg_grep('/^qb1\./', $recorder->calls), message: 'no query builder at all');
	}//end testNoDashboardsSendNoQuery()
}//end class
