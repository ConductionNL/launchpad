<?php

/**
 * AnalyticsTablesBuilderTest
 *
 * The two analytics aggregate tables (dashboard views and tile clicks) hold one
 * row per day and are created with their counters, keys and indexes, once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-view-analytics/spec.md
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\DashboardViewsTableBuilder;
use OCA\LaunchPad\Migration\TileClicksTableBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DashboardViewsTableBuilder and TileClicksTableBuilder.
 */
class AnalyticsTablesBuilderTest extends TestCase {

	/**
	 * A schema double recording the tables, columns and indexes created.
	 *
	 * @param list<string>                        $existing Tables that already exist.
	 * @param array<string, array<string, mixed>> $made     Filled per table.
	 *
	 * @return ISchemaWrapper
	 */
	private function schema(array $existing, array &$made): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(function (string $name) use (&$made): ITable {
			$made[$name] = ['columns' => [], 'primary' => null, 'unique' => [], 'indexes' => []];
			$table = $this->createMock(ITable::class);
			$table->method('addColumn')->willReturnCallback(function (string $column, mixed $type, array $options = []) use (&$made, $name): IColumn {
				$made[$name]['columns'][$column] = ['notnull' => ($options['notnull'] ?? true), 'default' => ($options['default'] ?? null)];
				return $this->createMock(IColumn::class);
			});
			$table->method('setPrimaryKey')->willReturnCallback(function (array $columns, mixed $index = false) use (&$made, $name, $table): ITable {
				$made[$name]['primary'] = [(string) $index => $columns];
				return $table;
			});
			$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, ?string $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['unique'][$index] = $columns;
				return $table;
			});
			$table->method('addIndex')->willReturnCallback(function (array $columns, ?string $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['indexes'][$index] = $columns;
				return $table;
			});
			return $table;
		});

		return $schema;
	}//end schema()

	/**
	 * The dashboard-views table holds one row per dashboard and day with zero-default counters.
	 *
	 * @return void
	 */
	public function testTheDashboardViewsTableHoldsOneRowPerDashboardAndDay(): void {
		$made = [];
		DashboardViewsTableBuilder::create($this->schema([], $made));

		$this->assertSame(['launchpad_dashboard_views'], array_keys($made));
		$table = $made['launchpad_dashboard_views'];
		$this->assertSame(['id', 'dashboard_uuid', 'view_bucket', 'view_count', 'unique_viewer_count'], array_keys($table['columns']));
		$this->assertSame(0, $table['columns']['view_count']['default']);
		$this->assertSame(0, $table['columns']['unique_viewer_count']['default']);
		$this->assertSame(['launchpad_dash_views_pk' => ['id']], $table['primary']);
		$this->assertSame(['launchpad_anlt_uniq' => ['dashboard_uuid', 'view_bucket']], $table['unique']);
		$this->assertSame(['launchpad_anlt_bucket' => ['view_bucket']], $table['indexes']);
	}//end testTheDashboardViewsTableHoldsOneRowPerDashboardAndDay()

	/**
	 * The tile-clicks table holds one row per tile and day, with the dashboard kept for breakdowns.
	 *
	 * @return void
	 */
	public function testTheTileClicksTableHoldsOneRowPerTileAndDay(): void {
		$made = [];
		TileClicksTableBuilder::create($this->schema([], $made));

		$this->assertSame(['launchpad_tile_clicks'], array_keys($made));
		$table = $made['launchpad_tile_clicks'];
		$this->assertSame(
			['id', 'placement_uuid', 'dashboard_uuid', 'click_bucket', 'click_count', 'unique_actor_count'],
			array_keys($table['columns'])
		);
		$this->assertSame(0, $table['columns']['click_count']['default']);
		$this->assertSame(0, $table['columns']['unique_actor_count']['default']);
		$this->assertSame(['placement_uuid', 'click_bucket'], $table['unique']['launchpad_tanlt_uniq']);
		$this->assertSame(['click_bucket'], $table['indexes']['launchpad_tanlt_bucket']);
		$this->assertSame(['id'], $table['primary']['']);
	}//end testTheTileClicksTableHoldsOneRowPerTileAndDay()

	/**
	 * Running again over existing tables creates nothing.
	 *
	 * @return void
	 */
	public function testExistingTablesAreLeftAlone(): void {
		$made = [];
		$schema = $this->schema(['launchpad_dashboard_views', 'launchpad_tile_clicks'], $made);
		DashboardViewsTableBuilder::create($schema);
		TileClicksTableBuilder::create($schema);

		$this->assertSame([], $made);
	}//end testExistingTablesAreLeftAlone()
}//end class
