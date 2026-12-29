<?php

/**
 * DashboardCreateActionColumnMigrationTest
 *
 * The migration adds the nullable `create_action` column to the dashboards
 * once, and leaves a schema without the table alone (dashboard-create-action, task 1).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-create-action/tasks.md#task-1
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version002029Date20261211020000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Version002029Date20261211020000.
 */
#[CoversClass(Version002029Date20261211020000::class)]
class DashboardCreateActionColumnMigrationTest extends TestCase {

	/**
	 * Run the step against a schema.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return ISchemaWrapper|null What the step answered.
	 */
	private function migrate(ISchemaWrapper $schema): ?ISchemaWrapper {
		return (new Version002029Date20261211020000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);
	}//end migrate()

	/**
	 * A table without the column gets it as nullable text with no default.
	 *
	 * @return void
	 */
	public function testTheCreateActionColumnIsAddedAsNullableText(): void {
		$table = $this->createMock(ITable::class);
		$table->expects($this->once())->method('hasColumn')->with('create_action')->willReturn(false);
		$table->expects($this->once())->method('addColumn')->with(
			'create_action',
			Types::TEXT,
			$this->callback(
				static fn (array $options): bool => $options['notnull'] === false
					&& $options['default'] === null
			)
		)->willReturn($this->createMock(IColumn::class));

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_dashboards')->willReturn(true);
		$schema->method('getTable')->with('launchpad_dashboards')->willReturn($table);

		$this->assertSame($schema, $this->migrate(schema: $schema));
	}//end testTheCreateActionColumnIsAddedAsNullableText()

	/**
	 * A second run adds nothing and changes nothing.
	 *
	 * @return void
	 */
	public function testAnExistingCreateActionColumnIsLeftAlone(): void {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturn(true);
		$table->expects($this->never())->method('addColumn');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		$this->assertNull($this->migrate(schema: $schema));
	}//end testAnExistingCreateActionColumnIsLeftAlone()

	/**
	 * Without the dashboards table there is nothing to change.
	 *
	 * @return void
	 */
	public function testAMissingDashboardsTableChangesNothing(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_dashboards')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertNull($this->migrate(schema: $schema));
	}//end testAMissingDashboardsTableChangesNothing()
}//end class
