<?php

/**
 * ChartTableTest
 *
 * A chart widget's own figures as an export table: one row per category, a
 * column per series (REQ-SCH-003).
 *
 * @category  Test
 * @package   Unit\Service\ScheduledExport
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/scheduled-exports/spec.md
 */

declare(strict_types=1);

namespace Unit\Service\ScheduledExport;

use OCA\LaunchPad\Service\ScheduledExport\ChartTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChartTable::class)]
class ChartTableTest extends TestCase {

	/**
	 * Named series become columns, categories become the first cell of each row.
	 *
	 * @return void
	 */
	public function testSeriesBecomeColumnsAndCategoriesBecomeRows(): void {
		$table = (new ChartTable())->fromContent(content: [
			'series'     => [
				['name' => 'Open', 'data' => [3, 5]],
				['name' => 'Closed', 'data' => [7, 9]],
			],
			'categories' => ['Mon', 'Tue'],
		]);

		$this->assertSame(expected: ['Category', 'Open', 'Closed'], actual: $table['headers']);
		$this->assertSame(expected: [['Mon', 3, 7], ['Tue', 5, 9]], actual: $table['rows']);
	}

	/**
	 * A donut's flat list of numbers is one "Value" column, one row per label.
	 *
	 * @return void
	 */
	public function testFlatSeriesIsOneValueColumnPerLabel(): void {
		$table = (new ChartTable())->fromContent(content: [
			'series' => [10, 20],
			'labels' => ['A', 'B'],
		]);

		$this->assertSame(expected: ['Category', 'Value'], actual: $table['headers']);
		$this->assertSame(expected: [['A', 10], ['B', 20]], actual: $table['rows']);
	}

	/**
	 * Series and categories may sit in the apexcharts overrides under `props`.
	 *
	 * @return void
	 */
	public function testSeriesAndCategoriesAreReadFromProps(): void {
		$table = (new ChartTable())->fromContent(content: [
			'props' => [
				'series'     => [['name' => 'Count', 'data' => [4]]],
				'categories' => [['text' => ' Jan ']],
			],
		]);

		$this->assertSame(expected: ['Category', 'Count'], actual: $table['headers']);
		$this->assertSame(expected: [['Jan', 4]], actual: $table['rows']);
	}

	/**
	 * A point may be an `{x, y}` pair: the value is its y, or null without one.
	 *
	 * @return void
	 */
	public function testPointValueIsTheYOfAnXyPoint(): void {
		$table = (new ChartTable())->fromContent(content: [
			'series'     => [['name' => 'S', 'data' => [['x' => 'a', 'y' => 8], ['x' => 'b']]]],
			'categories' => ['a', 'b'],
		]);

		$this->assertSame(expected: [['a', 8], ['b', null]], actual: $table['rows']);
	}

	/**
	 * A column without a name is headed "Value"; a missing category name is its 1-based position.
	 *
	 * @return void
	 */
	public function testMissingNamesFallBackToValueAndPosition(): void {
		$table = (new ChartTable())->fromContent(content: [
			'series'     => [['data' => [1, 2, 3]]],
			'categories' => ['only'],
		]);

		$this->assertSame(expected: ['Category', 'Value'], actual: $table['headers']);
		$this->assertSame(expected: [['only', 1], ['2', 2], ['3', 3]], actual: $table['rows']);
	}

	/**
	 * No series, an empty series, or content that has its own rows/data gives no table.
	 *
	 * @return void
	 */
	public function testNoTableWithoutSeriesOrWhenRowsTakePrecedence(): void {
		$chart = new ChartTable();

		$this->assertNull(actual: $chart->fromContent(content: []));
		$this->assertNull(actual: $chart->fromContent(content: ['series' => []]));
		$this->assertNull(actual: $chart->fromContent(content: ['series' => [1, 2], 'rows' => [['a']]]));
		$this->assertNull(actual: $chart->fromContent(content: ['series' => [1, 2], 'data' => [['a']]]));
		$this->assertNotNull(actual: $chart->fromContent(content: ['series' => [1, 2], 'rows' => null]));
	}
}
