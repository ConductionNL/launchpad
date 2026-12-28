<?php

/**
 * EarlyMigrationStepsTest
 *
 * The first migration creates the four base tables, the icon column of the
 * tiles table is widened to 2000 characters, and the feed token table is
 * dropped once, each step leaving a schema without the table alone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version001000Date20240101000000;
use OCA\LaunchPad\Migration\Version001002Date20260204000000;
use OCA\LaunchPad\Migration\Version002003Date20260620000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the migration steps Version001000, Version001002 and Version002003.
 */
class EarlyMigrationStepsTest extends TestCase {

	/**
	 * Run a step against a schema and return what it answered.
	 *
	 * @param object         $step   The migration step.
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return ISchemaWrapper|null
	 */
	private function migrate(object $step, ISchemaWrapper $schema): ?ISchemaWrapper {
		return $step->changeSchema($this->createMock(IOutput::class), static fn (): ISchemaWrapper => $schema, []);
	}//end migrate()

	/**
	 * The first migration creates the dashboards, placements, settings and rules tables.
	 *
	 * @return void
	 */
	public function testTheFirstMigrationCreatesTheFourBaseTables(): void {
		$created = [];
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->method('createTable')->willReturnCallback(function (string $name) use (&$created): ITable {
			$created[] = $name;
			return $this->createMock(ITable::class);
		});

		$answer = $this->migrate(new Version001000Date20240101000000(), $schema);

		$this->assertSame($schema, $answer);
		$this->assertSame(
			['launchpad_dashboards', 'launchpad_widget_placements', 'launchpad_admin_settings', 'launchpad_conditional_rules'],
			$created
		);
	}//end testTheFirstMigrationCreatesTheFourBaseTables()

	/**
	 * The tiles icon column is widened to 2000 characters.
	 *
	 * @return void
	 */
	public function testTheTileIconColumnIsWidenedToTwoThousand(): void {
		$column = $this->createMock(IColumn::class);
		$column->expects($this->once())->method('setLength')->with(2000);
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->with('icon')->willReturn(true);
		$table->method('getColumn')->with('icon')->willReturn($column);
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_tiles')->willReturn(true);
		$schema->method('getTable')->with('launchpad_tiles')->willReturn($table);

		$this->assertSame($schema, $this->migrate(new Version001002Date20260204000000(), $schema));
	}//end testTheTileIconColumnIsWidenedToTwoThousand()

	/**
	 * A schema without the tiles table, or a table without the icon column, is left alone.
	 *
	 * @return void
	 */
	public function testNothingIsWidenedWithoutTheTableOrColumn(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');
		$this->assertSame($schema, $this->migrate(new Version001002Date20260204000000(), $schema));

		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturn(false);
		$table->expects($this->never())->method('getColumn');
		$withTable = $this->createMock(ISchemaWrapper::class);
		$withTable->method('hasTable')->willReturn(true);
		$withTable->method('getTable')->willReturn($table);
		$this->assertSame($withTable, $this->migrate(new Version001002Date20260204000000(), $withTable));
	}//end testNothingIsWidenedWithoutTheTableOrColumn()

	/**
	 * The feed token table is dropped when it exists and not looked for twice.
	 *
	 * @return void
	 */
	public function testTheFeedTokenTableIsDroppedWhenItExists(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_feed_tokens')->willReturn(true);
		$schema->expects($this->once())->method('dropTable')->with('launchpad_feed_tokens');

		$this->assertSame($schema, $this->migrate(new Version002003Date20260620000000(), $schema));
	}//end testTheFeedTokenTableIsDroppedWhenItExists()

	/**
	 * A schema without the feed token table is answered unchanged.
	 *
	 * @return void
	 */
	public function testNothingIsDroppedWhenTheTableIsGone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_feed_tokens')->willReturn(false);
		$schema->expects($this->never())->method('dropTable');

		$this->assertSame($schema, $this->migrate(new Version002003Date20260620000000(), $schema));
	}//end testNothingIsDroppedWhenTheTableIsGone()
}//end class
