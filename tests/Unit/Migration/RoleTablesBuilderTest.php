<?php

/**
 * RoleTablesBuilderTest
 *
 * The two role tables (feature permissions and default layout) are created with
 * their columns, keys and indexes, once, and left alone when they exist.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/role-based-feature-visibility/spec.md
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\RoleFeaturePermissionTableBuilder;
use OCA\LaunchPad\Migration\RoleLayoutDefaultTableBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RoleFeaturePermissionTableBuilder and RoleLayoutDefaultTableBuilder.
 */
class RoleTablesBuilderTest extends TestCase {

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
				$made[$name]['columns'][$column] = ['notnull' => ($options['notnull'] ?? true)];
				return $this->createMock(IColumn::class);
			});
			$table->method('setPrimaryKey')->willReturnCallback(function (array $columns, ?string $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['primary'] = [$index => $columns];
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
	 * The feature-permission table has its columns, one row per group, and optional audit fields.
	 *
	 * @return void
	 */
	public function testTheFeaturePermissionTableIsCreatedWithOneRowPerGroup(): void {
		$made = [];
		RoleFeaturePermissionTableBuilder::create($this->schema([], $made));

		$this->assertSame(['launchpad_role_feat_perms'], array_keys($made));
		$table = $made['launchpad_role_feat_perms'];
		$this->assertSame(
			['id', 'name', 'description', 'group_id', 'allowed_widgets', 'denied_widgets', 'priority_weights', 'created_at', 'updated_at'],
			array_keys($table['columns'])
		);
		$this->assertTrue($table['columns']['group_id']['notnull']);
		$this->assertFalse($table['columns']['allowed_widgets']['notnull']);
		$this->assertFalse($table['columns']['updated_at']['notnull']);
		$this->assertSame(['launchpad_rfp_pk' => ['id']], $table['primary']);
		$this->assertSame(['launchpad_rfp_group' => ['group_id']], $table['unique']);
	}//end testTheFeaturePermissionTableIsCreatedWithOneRowPerGroup()

	/**
	 * The default-layout table has its columns, one row per group and widget, and a group index.
	 *
	 * @return void
	 */
	public function testTheDefaultLayoutTableIsCreatedWithOneRowPerGroupAndWidget(): void {
		$made = [];
		RoleLayoutDefaultTableBuilder::create($this->schema([], $made));

		$this->assertSame(['launchpad_role_layout_def'], array_keys($made));
		$table = $made['launchpad_role_layout_def'];
		$this->assertSame(
			['id', 'name', 'description', 'group_id', 'widget_id', 'grid_x', 'grid_y', 'grid_width', 'grid_height', 'sort_order', 'is_compulsory', 'created_at', 'updated_at'],
			array_keys($table['columns'])
		);
		$this->assertTrue($table['columns']['widget_id']['notnull']);
		$this->assertTrue($table['columns']['is_compulsory']['notnull']);
		$this->assertFalse($table['columns']['description']['notnull']);
		$this->assertFalse($table['columns']['created_at']['notnull']);
		$this->assertSame(['launchpad_rld_pk' => ['id']], $table['primary']);
		$this->assertSame(['launchpad_rld_group_widget' => ['group_id', 'widget_id']], $table['unique']);
		$this->assertSame(['launchpad_rld_group' => ['group_id']], $table['indexes']);
	}//end testTheDefaultLayoutTableIsCreatedWithOneRowPerGroupAndWidget()

	/**
	 * Running again over existing tables creates nothing.
	 *
	 * @return void
	 */
	public function testExistingTablesAreLeftAlone(): void {
		$made = [];
		$schema = $this->schema(['launchpad_role_feat_perms', 'launchpad_role_layout_def'], $made);
		RoleFeaturePermissionTableBuilder::create($schema);
		RoleLayoutDefaultTableBuilder::create($schema);

		$this->assertSame([], $made);
	}//end testExistingTablesAreLeftAlone()
}//end class
