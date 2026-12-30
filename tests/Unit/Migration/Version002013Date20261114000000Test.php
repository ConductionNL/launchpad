<?php

/**
 * Version002013Date20261114000000Test
 *
 * The migration step creates the announcements table and the follows table on
 * the schema it is given, and hands that same schema back for applying.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/engagement-announcements/tasks.md#task-1
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version002013Date20261114000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Version002013Date20261114000000.
 */
class Version002013Date20261114000000Test extends TestCase {

	/**
	 * A schema double that records the tables created and reports `$existing` as present.
	 *
	 * @param list<string> $existing Tables that already exist.
	 * @param list<string> $created  Filled with the names of the tables created.
	 *
	 * @return ISchemaWrapper
	 */
	private function schema(array $existing, array &$created): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(function (string $name) use (&$created): ITable {
			$created[] = $name;
			$table = $this->createMock(ITable::class);
			$table->method('addColumn')->willReturn($this->createMock(IColumn::class));
			$table->method('setPrimaryKey')->willReturnSelf();
			$table->method('addUniqueIndex')->willReturnSelf();
			$table->method('addIndex')->willReturnSelf();
			return $table;
		});

		return $schema;
	}//end schema()

	/**
	 * The step creates both announcement tables and returns the schema it was given.
	 *
	 * @return void
	 */
	public function testTheStepCreatesTheAnnouncementTablesAndReturnsTheSchema(): void {
		$created = [];
		$schema = $this->schema([], $created);

		$result = (new Version002013Date20261114000000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);

		$this->assertSame($schema, $result);
		$this->assertSame(['launchpad_announcements', 'launchpad_ann_follows'], $created);
	}//end testTheStepCreatesTheAnnouncementTablesAndReturnsTheSchema()

	/**
	 * Running the step over a schema that has the tables creates nothing.
	 *
	 * @return void
	 */
	public function testTheStepCreatesNothingWhenTheTablesExist(): void {
		$created = [];
		$schema = $this->schema(['launchpad_announcements', 'launchpad_ann_follows'], $created);

		(new Version002013Date20261114000000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);

		$this->assertSame([], $created);
	}//end testTheStepCreatesNothingWhenTheTablesExist()
}//end class
