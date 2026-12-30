<?php

/**
 * Unit tests for Version002027Date20261129180000: the text translations column is
 * added to the widget placements table once; a schema without the table, or one
 * that already has the column, is left alone.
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
 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version002027Date20261129180000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The text translations column migration.
 */
#[CoversClass(Version002027Date20261129180000::class)]
class Version002027Date20261129180000Test extends TestCase {

	/**
	 * Run changeSchema over a schema that holds (or lacks) the placements table.
	 *
	 * @param bool                      $hasTable  Whether the placements table exists.
	 * @param bool                      $hasColumn Whether the column exists.
	 * @param array<int, string>        $added     Receives the names of the columns added.
	 * @param array<string, mixed>|null $column    Receives the column's type and options.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null} The schema and the answer.
	 */
	private function migrate(bool $hasTable, bool $hasColumn, array &$added, ?array &$column = null): array {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturnCallback(
			static fn (string $name): bool => $hasColumn && $name === Version002027Date20261129180000::COLUMN
		);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$added, &$column): IColumn {
				$added[] = $name;
				$column  = ['type' => $type, 'options' => $options];
				return $this->createMock(IColumn::class);
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => $hasTable && $name === Version002027Date20261129180000::TABLE
		);
		$schema->method('getTable')->willReturnCallback(
			static fn (string $name): ITable => $name === Version002027Date20261129180000::TABLE ? $table : throw new \LogicException('Unexpected table '.$name)
		);

		$answer = (new Version002027Date20261129180000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);

		return [$schema, $answer];
	}//end migrate()

	/**
	 * A placements table without the column gets a nullable text column and the changed schema is returned.
	 *
	 * @return void
	 */
	public function testAddsTheNullableTextColumn(): void {
		$added  = [];
		$column = null;
		[$schema, $answer] = $this->migrate(hasTable: true, hasColumn: false, added: $added, column: $column);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['text_translations'], actual: $added);
		$this->assertSame(expected: Types::TEXT, actual: $column['type']);
		$this->assertFalse($column['options']['notnull']);
		$this->assertNull($column['options']['default']);
	}//end testAddsTheNullableTextColumn()

	/**
	 * Run again, the step changes nothing and answers null.
	 *
	 * @return void
	 */
	public function testRunAgainChangesNothing(): void {
		$added = [];
		[, $answer] = $this->migrate(hasTable: true, hasColumn: true, added: $added);

		$this->assertNull($answer);
		$this->assertSame(expected: [], actual: $added);
	}//end testRunAgainChangesNothing()

	/**
	 * A schema without the placements table is left alone.
	 *
	 * @return void
	 */
	public function testASchemaWithoutThePlacementsTableIsLeftAlone(): void {
		$added = [];
		[, $answer] = $this->migrate(hasTable: false, hasColumn: false, added: $added);

		$this->assertNull($answer);
		$this->assertSame(expected: [], actual: $added);
	}//end testASchemaWithoutThePlacementsTableIsLeftAlone()
}//end class
