<?php

/**
 * Unit tests for Version002023Date20261127140000: the screen-link column and its
 * index are added to the kiosk playlists table once; a schema without the table,
 * or one that already has both, is left alone.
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
 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version002023Date20261127140000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The screen-link column migration.
 */
#[CoversClass(Version002023Date20261127140000::class)]
class Version002023Date20261127140000Test extends TestCase {

	/**
	 * Run changeSchema over a schema that holds (or lacks) the playlists table.
	 *
	 * @param bool                      $hasTable  Whether the playlists table exists.
	 * @param bool                      $hasColumn Whether the column exists.
	 * @param bool                      $hasIndex  Whether the index exists.
	 * @param array<int, string>        $calls     Receives what the table was asked to add.
	 * @param array<string, mixed>|null $column    Receives the column's type and options.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null} The schema and the answer.
	 */
	private function migrate(bool $hasTable, bool $hasColumn, bool $hasIndex, array &$calls, ?array &$column = null): array {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturnCallback(
			static fn (string $name): bool => $hasColumn && $name === Version002023Date20261127140000::COLUMN
		);
		$table->method('hasIndex')->willReturnCallback(
			static fn (string $name): bool => $hasIndex && $name === Version002023Date20261127140000::INDEX
		);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$calls, &$column): IColumn {
				$calls[] = 'column '.$name;
				$column  = ['type' => $type, 'options' => $options];
				return $this->createMock(IColumn::class);
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $columns, string $name) use (&$calls, $table): ITable {
				$calls[] = 'index '.$name.' on '.implode(',', $columns);
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => $hasTable && $name === Version002023Date20261127140000::TABLE
		);
		$schema->method('getTable')->willReturnCallback(
			static fn (string $name): ITable => $name === Version002023Date20261127140000::TABLE ? $table : throw new \LogicException('Unexpected table '.$name)
		);

		$answer = (new Version002023Date20261127140000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);

		return [$schema, $answer];
	}//end migrate()

	/**
	 * A playlists table without the column gets a nullable 36 character column and its index.
	 *
	 * @return void
	 */
	public function testAddsTheNullableColumnAndItsIndex(): void {
		$calls  = [];
		$column = null;
		[$schema, $answer] = $this->migrate(hasTable: true, hasColumn: false, hasIndex: false, calls: $calls, column: $column);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(
			expected: ['column screen_dashboard_uuid', 'index lp_kiosk_screen_dash_idx on screen_dashboard_uuid'],
			actual: $calls
		);
		$this->assertSame(expected: Types::STRING, actual: $column['type']);
		$this->assertFalse($column['options']['notnull']);
		$this->assertSame(expected: 36, actual: $column['options']['length']);
		$this->assertNull($column['options']['default']);
	}//end testAddsTheNullableColumnAndItsIndex()

	/**
	 * A table that already has the column but not the index only gets the index.
	 *
	 * @return void
	 */
	public function testAddsOnlyTheMissingIndex(): void {
		$calls = [];
		[$schema, $answer] = $this->migrate(hasTable: true, hasColumn: true, hasIndex: false, calls: $calls);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['index lp_kiosk_screen_dash_idx on screen_dashboard_uuid'], actual: $calls);
	}//end testAddsOnlyTheMissingIndex()

	/**
	 * A table that has the index but not the column only gets the column.
	 *
	 * @return void
	 */
	public function testAddsOnlyTheMissingColumn(): void {
		$calls = [];
		[$schema, $answer] = $this->migrate(hasTable: true, hasColumn: false, hasIndex: true, calls: $calls);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['column screen_dashboard_uuid'], actual: $calls);
	}//end testAddsOnlyTheMissingColumn()

	/**
	 * Run again, the step changes nothing and answers null.
	 *
	 * @return void
	 */
	public function testRunAgainChangesNothing(): void {
		$calls = [];
		[, $answer] = $this->migrate(hasTable: true, hasColumn: true, hasIndex: true, calls: $calls);

		$this->assertNull($answer);
		$this->assertSame(expected: [], actual: $calls);
	}//end testRunAgainChangesNothing()

	/**
	 * A schema without the playlists table is left alone.
	 *
	 * @return void
	 */
	public function testASchemaWithoutThePlaylistsTableIsLeftAlone(): void {
		$calls = [];
		[, $answer] = $this->migrate(hasTable: false, hasColumn: false, hasIndex: false, calls: $calls);

		$this->assertNull($answer);
		$this->assertSame(expected: [], actual: $calls);
	}//end testASchemaWithoutThePlaylistsTableIsLeftAlone()
}//end class
