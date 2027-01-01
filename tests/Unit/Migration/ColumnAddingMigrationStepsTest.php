<?php

/**
 * ColumnAddingMigrationStepsTest
 *
 * The steps that add the placement icon, the role tables, the dashboard content
 * columns and the dashboard footer columns add each only when it is missing and
 * leave a schema without the table alone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version001004Date20260204150000;
use OCA\LaunchPad\Migration\Version001007Date20260501120000;
use OCA\LaunchPad\Migration\Version001024Date20260503130000;
use OCA\LaunchPad\Migration\Version002001Date20260603000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the migration steps that add columns or tables.
 */
class ColumnAddingMigrationStepsTest extends TestCase {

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
	 * A table double that has the named columns and records the ones added.
	 *
	 * @param list<string>       $has   Columns the table already has.
	 * @param list<string>|null &$added Filled with the columns added.
	 *
	 * @return ITable
	 */
	private function table(array $has, ?array &$added): ITable {
		$added = [];
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $has, true));
		$table->method('addColumn')->willReturnCallback(function (string $name) use (&$added): IColumn {
			$added[] = $name;
			return $this->createMock(IColumn::class);
		});

		return $table;
	}//end table()

	/**
	 * A schema double holding one table.
	 *
	 * @param string      $name  The table name.
	 * @param ITable|null $table The table, or null for a schema without it.
	 *
	 * @return ISchemaWrapper
	 */
	private function schemaWith(string $name, ?ITable $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $asked): bool => $table !== null && $asked === $name);
		if ($table !== null) {
			$schema->method('getTable')->willReturn($table);
		}

		return $schema;
	}//end schemaWith()

	/**
	 * The custom icon column is added to the placements, once.
	 *
	 * @return void
	 */
	public function testTheCustomIconColumnIsAddedOnce(): void {
		$added = [];
		$schema = $this->schemaWith('launchpad_widget_placements', $this->table([], $added));
		$this->assertSame($schema, $this->migrate(new Version001004Date20260204150000(), $schema));
		$this->assertSame(['custom_icon'], $added);

		$schema = $this->schemaWith('launchpad_widget_placements', $this->table(['custom_icon'], $added));
		$this->migrate(new Version001004Date20260204150000(), $schema);
		$this->assertSame([], $added);
	}//end testTheCustomIconColumnIsAddedOnce()

	/**
	 * The role tables step creates both tables, or answers null when both exist.
	 *
	 * @return void
	 */
	public function testTheRoleTablesStepCreatesBothOrAnswersNull(): void {
		$created = [];
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->method('createTable')->willReturnCallback(function (string $name) use (&$created): ITable {
			$created[] = $name;
			return $this->createMock(ITable::class);
		});
		$this->assertSame($schema, $this->migrate(new Version001007Date20260501120000(), $schema));
		$this->assertSame(['launchpad_role_feat_perms', 'launchpad_role_layout_def'], $created);

		$full = $this->createMock(ISchemaWrapper::class);
		$full->method('hasTable')->willReturn(true);
		$full->expects($this->never())->method('createTable');
		$this->assertNull($this->migrate(new Version001007Date20260501120000(), $full));
	}//end testTheRoleTablesStepCreatesBothOrAnswersNull()

	/**
	 * The content storage columns are added to the dashboards, or the step answers null without the table.
	 *
	 * @return void
	 */
	public function testTheContentStorageColumnsAreAddedToDashboards(): void {
		$added = [];
		$schema = $this->schemaWith('launchpad_dashboards', $this->table([], $added));
		$this->assertSame($schema, $this->migrate(new Version002001Date20260603000000(), $schema));
		$this->assertSame(['content', 'locale'], $added);

		$schema = $this->schemaWith('launchpad_dashboards', $this->table(['content'], $added));
		$this->migrate(new Version002001Date20260603000000(), $schema);
		$this->assertSame(['locale'], $added);

		$this->assertNull($this->migrate(new Version002001Date20260603000000(), $this->schemaWith('launchpad_dashboards', null)));
	}//end testTheContentStorageColumnsAreAddedToDashboards()

	/**
	 * The footer columns are added to the dashboards, or the schema is answered unchanged without the table.
	 *
	 * @return void
	 */
	public function testTheFooterColumnsAreAddedToDashboards(): void {
		$added = [];
		$schema = $this->schemaWith('launchpad_dashboards', $this->table([], $added));
		$this->assertSame($schema, $this->migrate(new Version001024Date20260503130000(), $schema));
		$this->assertSame(['dashboard_footer_mode', 'dashboard_footer_html'], $added);

		$schema = $this->schemaWith('launchpad_dashboards', $this->table(['dashboard_footer_mode', 'dashboard_footer_html'], $added));
		$this->migrate(new Version001024Date20260503130000(), $schema);
		$this->assertSame([], $added);

		$bare = $this->schemaWith('launchpad_dashboards', null);
		$this->assertSame($bare, $this->migrate(new Version001024Date20260503130000(), $bare));
	}//end testTheFooterColumnsAreAddedToDashboards()
}//end class
