<?php

/**
 * DashboardGroupColumnMigrationTest
 *
 * The step that adds the group_id column and the (type, group_id) index to the
 * dashboards adds each only when it is missing, and leaves a schema without the
 * table alone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version001008Date20260502000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the migration step that adds the dashboards' group_id column and index.
 */
class DashboardGroupColumnMigrationTest extends TestCase {

	/**
	 * Run the step against a schema and return what it answered.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return ISchemaWrapper|null
	 */
	private function migrate(ISchemaWrapper $schema): ?ISchemaWrapper {
		$step = new Version001008Date20260502000000();
		return $step->changeSchema($this->createMock(IOutput::class), static fn (): ISchemaWrapper => $schema, []);
	}//end migrate()

	/**
	 * A dashboards table double that records the columns and indexes added.
	 *
	 * @param bool                          $hasColumn Whether group_id is already there.
	 * @param bool                          $hasIndex  Whether the index is already there.
	 * @param array<string,array>|null     &$columns  Filled with name => [type, options].
	 * @param array<string,list<string>>|null &$indexes Filled with name => columns.
	 *
	 * @return ITable
	 */
	private function table(bool $hasColumn, bool $hasIndex, ?array &$columns, ?array &$indexes): ITable {
		$columns = [];
		$indexes = [];
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => $hasColumn && $name === 'group_id');
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => $hasIndex && $name === 'launchpad_dash_type_group');
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options = []) use (&$columns): IColumn {
			$columns[$name] = [$type, $options];
			return $this->createMock(IColumn::class);
		});
		$table->method('addIndex')->willReturnCallback(function (array $cols, ?string $index = null) use (&$indexes, &$table): ITable {
			$indexes[(string) $index] = $cols;
			return $table;
		});

		return $table;
	}//end table()

	/**
	 * A schema double that holds the dashboards table, or no table at all.
	 *
	 * @param ITable|null $table The dashboards table, or null when the schema has none.
	 *
	 * @return ISchemaWrapper
	 */
	private function schemaWith(?ITable $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $asked): bool => $table !== null && $asked === 'launchpad_dashboards');
		if ($table !== null) {
			$schema->method('getTable')->with('launchpad_dashboards')->willReturn($table);
		}

		return $schema;
	}//end schemaWith()

	/**
	 * A table without the column and index gets a nullable 64-character
	 * group_id and the composite (type, group_id) index.
	 *
	 * @return void
	 */
	public function testAddsTheColumnAndTheIndexWhenBothAreMissing(): void {
		$table = $this->table(false, false, $columns, $indexes);
		$schema = $this->schemaWith($table);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame(['group_id' => [Types::STRING, ['notnull' => false, 'length' => 64]]], $columns);
		$this->assertSame(['launchpad_dash_type_group' => ['type', 'group_id']], $indexes);
	}//end testAddsTheColumnAndTheIndexWhenBothAreMissing()

	/**
	 * A table that has the column but not the index gets only the index.
	 *
	 * @return void
	 */
	public function testAddsOnlyTheIndexWhenTheColumnExists(): void {
		$table = $this->table(true, false, $columns, $indexes);

		$this->migrate($this->schemaWith($table));

		$this->assertSame([], $columns);
		$this->assertSame(['launchpad_dash_type_group' => ['type', 'group_id']], $indexes);
	}//end testAddsOnlyTheIndexWhenTheColumnExists()

	/**
	 * Run again on a table that has both, the step adds nothing.
	 *
	 * @return void
	 */
	public function testAddsNothingWhenBothExist(): void {
		$table = $this->table(true, true, $columns, $indexes);

		$this->migrate($this->schemaWith($table));

		$this->assertSame([], $columns);
		$this->assertSame([], $indexes);
	}//end testAddsNothingWhenBothExist()

	/**
	 * A schema without the dashboards table is returned untouched.
	 *
	 * @return void
	 */
	public function testLeavesASchemaWithoutTheTableAlone(): void {
		$schema = $this->schemaWith(null);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, $this->migrate($schema));
	}//end testLeavesASchemaWithoutTheTableAlone()
}//end class
