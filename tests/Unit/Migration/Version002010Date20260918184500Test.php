<?php

/**
 * Unit tests for the step that creates the personal layers table: one layer
 * per person per dashboard, created once, never twice.
 *
 * @category Test
 * @package  Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version002010Date20260918184500;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The personal layers table is created with its columns, keys and indexes, once.
 */
#[CoversClass(Version002010Date20260918184500::class)]
class Version002010Date20260918184500Test extends TestCase {

	/**
	 * Run the step over a schema that has the table or not.
	 *
	 * @param bool                               $hasTable Whether the table already exists.
	 * @param array<string, array<string,mixed>> $columns  Receives each added column's type and options.
	 * @param array<string, mixed>               $keys     Receives the primary key and indexes.
	 * @param array<int, string>                 $created  Receives the names of the tables created.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null} The schema and the answer.
	 */
	private function migrate(bool $hasTable, array &$columns, array &$keys, array &$created): array {
		$table = $this->createMock(type: ITable::class);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$columns): IColumn {
				$columns[$name] = ['type' => $type, 'options' => $options];
				return $this->createMock(type: IColumn::class);
			}
		);
		$table->method('setPrimaryKey')->willReturnCallback(
			function (array $cols, string $name) use (&$keys, $table): ITable {
				$keys['primary'] = [$cols, $name];
				return $table;
			}
		);
		$table->method('addUniqueIndex')->willReturnCallback(
			function (array $cols, string $name) use (&$keys, $table): ITable {
				$keys['unique'][] = [$cols, $name];
				return $table;
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, string $name) use (&$keys, $table): ITable {
				$keys['index'][] = [$cols, $name];
				return $table;
			}
		);

		$schema = $this->createMock(type: ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => $hasTable && $name === 'launchpad_personal_layers'
		);
		$schema->method('createTable')->willReturnCallback(
			function (string $name) use (&$created, $table): ITable {
				$created[] = $name;
				return $table;
			}
		);

		$answer = (new Version002010Date20260918184500())->changeSchema(
			$this->createMock(type: IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);

		return [$schema, $answer];
	}//end migrate()

	/**
	 * Without the table, it is created with its six columns and the changed schema is returned.
	 *
	 * @return void
	 */
	public function testCreatesTheTableWithItsColumns(): void {
		$columns = [];
		$keys    = [];
		$created = [];
		[$schema, $answer] = $this->migrate(hasTable: false, columns: $columns, keys: $keys, created: $created);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['launchpad_personal_layers'], actual: $created);
		$this->assertSame(
			expected: ['id', 'user_id', 'dashboard_id', 'overrides', 'hidden', 'updated_at'],
			actual: array_keys(array: $columns)
		);
		$this->assertSame(expected: Types::BIGINT, actual: $columns['id']['type']);
		$this->assertTrue(condition: $columns['id']['options']['autoincrement']);
		$this->assertSame(expected: Types::STRING, actual: $columns['user_id']['type']);
		$this->assertTrue(condition: $columns['user_id']['options']['notnull']);
		$this->assertSame(expected: 64, actual: $columns['user_id']['options']['length']);
		$this->assertSame(expected: Types::BIGINT, actual: $columns['dashboard_id']['type']);
		$this->assertTrue(condition: $columns['dashboard_id']['options']['notnull']);
		$this->assertSame(expected: Types::TEXT, actual: $columns['overrides']['type']);
		$this->assertFalse(condition: $columns['overrides']['options']['notnull']);
		$this->assertSame(expected: Types::TEXT, actual: $columns['hidden']['type']);
		$this->assertFalse(condition: $columns['hidden']['options']['notnull']);
		$this->assertSame(expected: Types::STRING, actual: $columns['updated_at']['type']);
		$this->assertFalse(condition: $columns['updated_at']['options']['notnull']);
	}//end testCreatesTheTableWithItsColumns()

	/**
	 * One layer per person per dashboard: a unique index on user and dashboard, and an index on the dashboard.
	 *
	 * @return void
	 */
	public function testOneLayerPerPersonPerDashboard(): void {
		$columns = [];
		$keys    = [];
		$created = [];
		$this->migrate(hasTable: false, columns: $columns, keys: $keys, created: $created);

		$this->assertSame(expected: [['id'], 'launchpad_pers_layers_pk'], actual: $keys['primary']);
		$this->assertSame(expected: [[['user_id', 'dashboard_id'], 'lp_pers_layer_uniq']], actual: $keys['unique']);
		$this->assertSame(expected: [[['dashboard_id'], 'lp_pers_layer_dash']], actual: $keys['index']);
	}//end testOneLayerPerPersonPerDashboard()

	/**
	 * With the table already there, nothing is created and the answer is null.
	 *
	 * @return void
	 */
	public function testAnExistingTableIsLeftAlone(): void {
		$columns = [];
		$keys    = [];
		$created = [];
		[, $answer] = $this->migrate(hasTable: true, columns: $columns, keys: $keys, created: $created);

		$this->assertNull(actual: $answer);
		$this->assertSame(expected: [], actual: $created);
		$this->assertSame(expected: [], actual: $columns);
		$this->assertSame(expected: [], actual: $keys);
	}//end testAnExistingTableIsLeftAlone()
}//end class
