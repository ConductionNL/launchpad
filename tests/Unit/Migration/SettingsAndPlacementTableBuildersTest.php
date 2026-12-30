<?php

/**
 * SettingsAndPlacementTableBuildersTest
 *
 * The admin settings and widget placement tables are created with their
 * columns, defaults, keys and indexes, and left alone when they exist.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\PlacementTableBuilder;
use OCA\LaunchPad\Migration\SettingsTableBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SettingsTableBuilder and PlacementTableBuilder.
 */
class SettingsAndPlacementTableBuildersTest extends TestCase {

	/**
	 * A schema double recording the table, columns and indexes created.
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
			$made[$name] = ['columns' => [], 'primary' => null, 'indexes' => [], 'unique' => []];
			$table = $this->createMock(ITable::class);
			$table->method('addColumn')->willReturnCallback(function (string $column, mixed $type, array $options = []) use (&$made, $name): IColumn {
				$made[$name]['columns'][$column] = ['notnull' => ($options['notnull'] ?? true), 'default' => ($options['default'] ?? null)];
				return $this->createMock(IColumn::class);
			});
			$table->method('setPrimaryKey')->willReturnCallback(function (array $columns, mixed $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['primary'] = [(string) ($index ?: 'unnamed') => $columns];
				return $table;
			});
			$table->method('addIndex')->willReturnCallback(function (array $columns, ?string $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['indexes'][$index] = $columns;
				return $table;
			});
			$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, mixed $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['unique'][$index] = $columns;
				return $table;
			});
			return $table;
		});

		return $schema;
	}//end schema()

	/**
	 * The settings table holds one value per setting key.
	 *
	 * @return void
	 */
	public function testTheSettingsTableHoldsOneValuePerKey(): void {
		$made = [];
		SettingsTableBuilder::create($this->schema([], $made));

		$this->assertSame(['launchpad_admin_settings'], array_keys($made));
		$table = $made['launchpad_admin_settings'];
		$this->assertSame(['id', 'setting_key', 'setting_value', 'updated_at'], array_keys($table['columns']));
		$this->assertTrue($table['columns']['setting_key']['notnull']);
		$this->assertFalse($table['columns']['setting_value']['notnull']);
		$this->assertSame(['launchpad_admin_set_pk' => ['id']], $table['primary']);
		$this->assertSame(['launchpad_setting_key' => ['setting_key']], $table['unique']);
	}//end testTheSettingsTableHoldsOneValuePerKey()

	/**
	 * The placement table has the grid, presentation and timestamp columns with their defaults.
	 *
	 * @return void
	 */
	public function testThePlacementTableCarriesGridAndPresentationDefaults(): void {
		$made = [];
		PlacementTableBuilder::create($this->schema([], $made));

		$table = $made['launchpad_widget_placements'];
		$this->assertSame(
			[
				'id', 'dashboard_id', 'widget_id', 'grid_x', 'grid_y', 'grid_width', 'grid_height',
				'is_compulsory', 'is_visible', 'style_config', 'custom_title', 'show_title', 'sort_order',
				'created_at', 'updated_at',
			],
			array_keys($table['columns'])
		);
		$this->assertSame(0, $table['columns']['grid_x']['default']);
		$this->assertSame(4, $table['columns']['grid_width']['default']);
		$this->assertSame(4, $table['columns']['grid_height']['default']);
		$this->assertSame(0, $table['columns']['is_compulsory']['default']);
		$this->assertSame(1, $table['columns']['is_visible']['default']);
		$this->assertSame(1, $table['columns']['show_title']['default']);
		$this->assertFalse($table['columns']['style_config']['notnull']);
		$this->assertFalse($table['columns']['custom_title']['notnull']);
		$this->assertSame(['launchpad_placement_pk' => ['id']], $table['primary']);
		$this->assertSame(
			['launchpad_placement_dash' => ['dashboard_id'], 'launchpad_placement_widget' => ['widget_id']],
			$table['indexes']
		);
	}//end testThePlacementTableCarriesGridAndPresentationDefaults()

	/**
	 * Running a builder again over an existing table creates nothing.
	 *
	 * @return void
	 */
	public function testExistingTablesAreLeftAlone(): void {
		$made = [];
		$schema = $this->schema(['launchpad_admin_settings', 'launchpad_widget_placements'], $made);
		SettingsTableBuilder::create($schema);
		PlacementTableBuilder::create($schema);

		$this->assertSame([], $made);
	}//end testExistingTablesAreLeftAlone()
}//end class
