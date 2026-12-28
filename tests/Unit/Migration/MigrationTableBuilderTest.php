<?php

/**
 * MigrationTableBuilderTest
 *
 * The first migration creates its four tables through MigrationTableBuilder,
 * each entry point naming the table its own builder creates.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\MigrationTableBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MigrationTableBuilder.
 */
class MigrationTableBuilderTest extends TestCase {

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
	 * Each entry point creates exactly its own table and no other.
	 *
	 * @return void
	 */
	public function testEachEntryPointCreatesItsOwnTable(): void {
		$made = [];
		MigrationTableBuilder::createDashboardsTable(schema: $this->schema([], $made));
		$this->assertSame(['launchpad_dashboards'], array_keys($made));

		$made = [];
		MigrationTableBuilder::createWidgetPlacementsTable(schema: $this->schema([], $made));
		$this->assertSame(['launchpad_widget_placements'], array_keys($made));

		$made = [];
		MigrationTableBuilder::createAdminSettingsTable(schema: $this->schema([], $made));
		$this->assertSame(['launchpad_admin_settings'], array_keys($made));

		$made = [];
		MigrationTableBuilder::createConditionalRulesTable(schema: $this->schema([], $made));
		$this->assertSame(['launchpad_conditional_rules'], array_keys($made));
	}//end testEachEntryPointCreatesItsOwnTable()

	/**
	 * A second run over a schema that has all four tables creates nothing.
	 *
	 * @return void
	 */
	public function testARepeatedRunCreatesNothing(): void {
		$made = [];
		$schema = $this->schema(
			['launchpad_dashboards', 'launchpad_widget_placements', 'launchpad_admin_settings', 'launchpad_conditional_rules'],
			$made
		);
		MigrationTableBuilder::createDashboardsTable(schema: $schema);
		MigrationTableBuilder::createWidgetPlacementsTable(schema: $schema);
		MigrationTableBuilder::createAdminSettingsTable(schema: $schema);
		MigrationTableBuilder::createConditionalRulesTable(schema: $schema);

		$this->assertSame([], $made);
	}//end testARepeatedRunCreatesNothing()
}//end class
