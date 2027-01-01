<?php

/**
 * Unit tests for Version001001Date20260203000000: the tiles table is created
 * once with its eleven columns, its primary key and the per-user index.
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

use OCA\LaunchPad\Migration\Version001001Date20260203000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The tiles table migration.
 */
#[CoversClass(Version001001Date20260203000000::class)]
class Version001001Date20260203000000Test extends TestCase {

	/**
	 * Run the step over a schema and record what the new table received.
	 *
	 * @param bool                      $hasTable Whether the tiles table already exists.
	 * @param array<int, string>        $created  Receives the tables created.
	 * @param array<string, mixed>      $columns  Receives the columns added, by name.
	 * @param array<string, mixed>|null $keys     Receives the primary key and the indexes.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null} The schema and the answer.
	 */
	private function migrate(bool $hasTable, array &$created, array &$columns, ?array &$keys=null): array {
		$keys  = ['pk' => null, 'index' => []];
		$table = $this->createMock(ITable::class);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$columns): IColumn {
				$columns[$name] = ['type' => $type, 'options' => $options];
				return $this->createMock(IColumn::class);
			}
		);
		$table->method('setPrimaryKey')->willReturnCallback(
			function (array $cols) use (&$keys, $table): ITable {
				$keys['pk'] = $cols;
				return $table;
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, string $name) use (&$keys, $table): ITable {
				$keys['index'][$name] = $cols;
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => $hasTable && $name === 'launchpad_tiles'
		);
		$schema->method('createTable')->willReturnCallback(
			function (string $name) use (&$created, $table): ITable {
				$created[] = $name;
				return $table;
			}
		);

		$answer = (new Version001001Date20260203000000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);

		return [$schema, $answer];
	}//end migrate()

	/**
	 * A fresh install gets the tiles table with all its columns, the primary key and the user index.
	 *
	 * @return void
	 */
	public function testTheTilesTableIsCreatedWithItsColumnsAndKeys(): void {
		$created = [];
		$columns = [];
		$keys    = null;
		[$schema, $answer] = $this->migrate(hasTable: false, created: $created, columns: $columns, keys: $keys);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['launchpad_tiles'], actual: $created);
		$this->assertSame(
			expected: [
				'id',
				'user_id',
				'title',
				'icon',
				'icon_type',
				'background_color',
				'text_color',
				'link_type',
				'link_value',
				'created_at',
				'updated_at',
			],
			actual: array_keys($columns)
		);
		$this->assertSame(expected: ['id'], actual: $keys['pk']);
		$this->assertSame(expected: ['launchpad_tiles_user' => ['user_id']], actual: $keys['index']);
	}//end testTheTilesTableIsCreatedWithItsColumnsAndKeys()

	/**
	 * The columns carry the types, sizes and defaults the tiles are read with.
	 *
	 * @return void
	 */
	public function testTheColumnsCarryTheirTypesSizesAndDefaults(): void {
		$created = [];
		$columns = [];
		$this->migrate(hasTable: false, created: $created, columns: $columns);

		$this->assertSame(expected: Types::BIGINT, actual: $columns['id']['type']);
		$this->assertTrue($columns['id']['options']['autoincrement']);
		$this->assertSame(expected: 64, actual: $columns['user_id']['options']['length']);
		$this->assertSame(expected: 2000, actual: $columns['icon']['options']['length']);
		$this->assertSame(expected: 'class', actual: $columns['icon_type']['options']['default']);
		$this->assertSame(expected: '#0082c9', actual: $columns['background_color']['options']['default']);
		$this->assertSame(expected: '#ffffff', actual: $columns['text_color']['options']['default']);
		$this->assertSame(expected: 1000, actual: $columns['link_value']['options']['length']);
		$this->assertSame(expected: Types::DATETIME, actual: $columns['created_at']['type']);
		$this->assertSame(expected: Types::DATETIME, actual: $columns['updated_at']['type']);

		foreach ($columns as $name => $column) {
			$this->assertTrue($column['options']['notnull'], 'Column '.$name.' is required.');
		}
	}//end testTheColumnsCarryTheirTypesSizesAndDefaults()

	/**
	 * Run again, an existing tiles table is not created a second time.
	 *
	 * @return void
	 */
	public function testAnExistingTilesTableIsLeftAlone(): void {
		$created = [];
		$columns = [];
		[$schema, $answer] = $this->migrate(hasTable: true, created: $created, columns: $columns);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: [], actual: $created);
		$this->assertSame(expected: [], actual: $columns);
	}//end testAnExistingTilesTableIsLeftAlone()
}//end class
