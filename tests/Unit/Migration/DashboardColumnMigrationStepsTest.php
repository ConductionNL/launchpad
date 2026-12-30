<?php

/**
 * DashboardColumnMigrationStepsTest
 *
 * The steps that add the tree, template discovery, comments toggle and icon
 * columns of the dashboards, and the content column of the placements, add each
 * column only when it is missing and handle a schema without the table.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version001006Date20260502000000;
use OCA\LaunchPad\Migration\Version001010Date20260502120000;
use OCA\LaunchPad\Migration\Version001012Date20260503000000;
use OCA\LaunchPad\Migration\Version001013Date20260502120000;
use OCA\LaunchPad\Migration\Version001025Date20260508060000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the migration steps that add columns to the dashboards and placements.
 */
class DashboardColumnMigrationStepsTest extends TestCase {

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
	 * Each step adds its columns in order to a table that has none of them.
	 *
	 * @return void
	 */
	public function testEachStepAddsItsColumnsInOrder(): void {
		$cases = [
			[new Version001006Date20260502000000(), 'launchpad_dashboards', ['icon']],
			[new Version001010Date20260502120000(), 'launchpad_dashboards', ['parent_uuid', 'slug', 'sort_order']],
			[new Version001012Date20260503000000(), 'launchpad_dashboards', ['template_category', 'template_description', 'template_preview_image']],
			[new Version001013Date20260502120000(), 'launchpad_dashboards', ['comments_enabled']],
			[new Version001025Date20260508060000(), 'launchpad_widget_placements', ['content']],
		];

		foreach ($cases as [$step, $tableName, $columns]) {
			$added = [];
			$schema = $this->schemaWith($tableName, $this->table([], $added));
			$this->assertSame($schema, $this->migrate($step, $schema), get_class($step));
			$this->assertSame($columns, $added, get_class($step));
		}
	}//end testEachStepAddsItsColumnsInOrder()

	/**
	 * A column the table already has is not added again.
	 *
	 * @return void
	 */
	public function testAColumnThatExistsIsNotAddedAgain(): void {
		$added = [];
		$schema = $this->schemaWith('launchpad_dashboards', $this->table(['parent_uuid', 'slug'], $added));
		$this->migrate(new Version001010Date20260502120000(), $schema);
		$this->assertSame(['sort_order'], $added);

		$schema = $this->schemaWith('launchpad_dashboards', $this->table(['comments_enabled'], $added));
		$this->migrate(new Version001013Date20260502120000(), $schema);
		$this->assertSame([], $added);

		$schema = $this->schemaWith('launchpad_widget_placements', $this->table(['content'], $added));
		$this->migrate(new Version001025Date20260508060000(), $schema);
		$this->assertSame([], $added);
	}//end testAColumnThatExistsIsNotAddedAgain()

	/**
	 * Without the table the icon and content steps answer null, the others the schema unchanged.
	 *
	 * @return void
	 */
	public function testASchemaWithoutTheTableIsHandled(): void {
		$this->assertNull($this->migrate(new Version001006Date20260502000000(), $this->schemaWith('launchpad_dashboards', null)));
		$this->assertNull($this->migrate(new Version001025Date20260508060000(), $this->schemaWith('launchpad_widget_placements', null)));

		foreach ([new Version001010Date20260502120000(), new Version001012Date20260503000000(), new Version001013Date20260502120000()] as $step) {
			$bare = $this->schemaWith('launchpad_dashboards', null);
			$this->assertSame($bare, $this->migrate($step, $bare), get_class($step));
		}
	}//end testASchemaWithoutTheTableIsHandled()
}//end class
