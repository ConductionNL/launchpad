<?php

/**
 * Unit tests for three small schema steps: the dashboards table loses its
 * content and locale columns, the widget placements table gets the template
 * placement id, and the dashboards table gets the unpublish date. Each step
 * changes only what is missing, answers null when there is nothing to change,
 * and leaves a schema without its table alone.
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

use OCA\LaunchPad\Migration\Version002006Date20260723000000;
use OCA\LaunchPad\Migration\Version002009Date20260811000000;
use OCA\LaunchPad\Migration\Version002011Date20260929230000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The column steps of the dashboards and widget placements tables.
 */
#[CoversClass(Version002006Date20260723000000::class)]
#[CoversClass(Version002009Date20260811000000::class)]
#[CoversClass(Version002011Date20260929230000::class)]
class DashboardAndPlacementColumnStepsTest extends TestCase {

	/**
	 * Run a step over a schema that holds one table (or none).
	 *
	 * @param SimpleMigrationStep       $step        The step.
	 * @param string                    $tableName   The table the step works on.
	 * @param bool                      $hasTable    Whether the schema has it.
	 * @param array<int, string>        $has         The columns the table already has.
	 * @param array<int, string>        $added       Receives the columns added.
	 * @param array<int, string>        $dropped     Receives the columns dropped.
	 * @param array<string, mixed>|null $addedColumn Receives the type and options of the last column added.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null} The schema and the answer.
	 */
	private function migrate(
		SimpleMigrationStep $step,
		string $tableName,
		bool $hasTable,
		array $has,
		array &$added,
		array &$dropped,
		?array &$addedColumn=null,
	): array {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturnCallback(
			static fn (string $name): bool => in_array($name, $has, true)
		);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$added, &$addedColumn): IColumn {
				$added[]     = $name;
				$addedColumn = ['type' => $type, 'options' => $options];
				return $this->createMock(IColumn::class);
			}
		);
		$table->method('dropColumn')->willReturnCallback(
			function (string $name) use (&$dropped, $table): ITable {
				$dropped[] = $name;
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => $hasTable && $name === $tableName
		);
		$schema->method('getTable')->willReturnCallback(
			static fn (string $name): ITable => $name === $tableName ? $table : throw new \LogicException('Unexpected table '.$name)
		);

		$answer = $step->changeSchema($this->createMock(IOutput::class), static fn (): ISchemaWrapper => $schema, []);

		return [$schema, $answer];
	}//end migrate()

	/**
	 * Both leftover dashboard columns are dropped when present.
	 *
	 * @return void
	 */
	public function testTheDashboardContentAndLocaleColumnsAreDropped(): void {
		$added   = [];
		$dropped = [];
		[$schema, $answer] = $this->migrate(new Version002009Date20260811000000(), 'launchpad_dashboards', true, ['id', 'content', 'locale'], $added, $dropped);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['content', 'locale'], actual: $dropped);
		$this->assertSame(expected: [], actual: $added);
	}//end testTheDashboardContentAndLocaleColumnsAreDropped()

	/**
	 * Only the column that is still there is dropped.
	 *
	 * @return void
	 */
	public function testOnlyTheColumnThatIsStillThereIsDropped(): void {
		$added   = [];
		$dropped = [];
		[$schema, $answer] = $this->migrate(new Version002009Date20260811000000(), 'launchpad_dashboards', true, ['locale'], $added, $dropped);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['locale'], actual: $dropped);
	}//end testOnlyTheColumnThatIsStillThereIsDropped()

	/**
	 * Run again, nothing is dropped and the answer is null; so for a schema without the table.
	 *
	 * @return void
	 */
	public function testTheDropStepChangesNothingTwiceOrWithoutTheTable(): void {
		$added   = [];
		$dropped = [];
		[, $again] = $this->migrate(new Version002009Date20260811000000(), 'launchpad_dashboards', true, ['id'], $added, $dropped);
		[, $absent] = $this->migrate(new Version002009Date20260811000000(), 'launchpad_dashboards', false, ['content'], $added, $dropped);

		$this->assertNull($again);
		$this->assertNull($absent);
		$this->assertSame(expected: [], actual: $dropped);
	}//end testTheDropStepChangesNothingTwiceOrWithoutTheTable()

	/**
	 * The placements table gets a nullable unsigned integer template placement id.
	 *
	 * @return void
	 */
	public function testThePlacementsTableGetsTheTemplatePlacementId(): void {
		$added   = [];
		$dropped = [];
		$column  = null;
		[$schema, $answer] = $this->migrate(new Version002006Date20260723000000(), 'launchpad_widget_placements', true, ['id'], $added, $dropped, $column);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['template_placement_id'], actual: $added);
		$this->assertSame(expected: Types::INTEGER, actual: $column['type']);
		$this->assertFalse($column['options']['notnull']);
		$this->assertTrue($column['options']['unsigned']);
	}//end testThePlacementsTableGetsTheTemplatePlacementId()

	/**
	 * The template placement id is not added twice, and a schema without the table is returned unchanged.
	 *
	 * @return void
	 */
	public function testThePlacementIdIsAddedOnceAndANeededTableIsNotCreated(): void {
		$added   = [];
		$dropped = [];
		[$schema, $again] = $this->migrate(new Version002006Date20260723000000(), 'launchpad_widget_placements', true, ['template_placement_id'], $added, $dropped);
		[$other, $absent] = $this->migrate(new Version002006Date20260723000000(), 'launchpad_widget_placements', false, [], $added, $dropped);

		$this->assertSame(expected: $schema, actual: $again);
		$this->assertSame(expected: $other, actual: $absent);
		$this->assertSame(expected: [], actual: $added);
	}//end testThePlacementIdIsAddedOnceAndANeededTableIsNotCreated()

	/**
	 * The dashboards table gets a nullable date and time column for the unpublish moment.
	 *
	 * @return void
	 */
	public function testTheDashboardsTableGetsTheUnpublishDate(): void {
		$added   = [];
		$dropped = [];
		$column  = null;
		[$schema, $answer] = $this->migrate(new Version002011Date20260929230000(), 'launchpad_dashboards', true, ['id'], $added, $dropped, $column);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['unpublish_at'], actual: $added);
		$this->assertSame(expected: Types::DATETIME, actual: $column['type']);
		$this->assertFalse($column['options']['notnull']);
	}//end testTheDashboardsTableGetsTheUnpublishDate()

	/**
	 * Run again, or without the table, the unpublish step answers null.
	 *
	 * @return void
	 */
	public function testTheUnpublishStepChangesNothingTwiceOrWithoutTheTable(): void {
		$added   = [];
		$dropped = [];
		[, $again] = $this->migrate(new Version002011Date20260929230000(), 'launchpad_dashboards', true, ['unpublish_at'], $added, $dropped);
		[, $absent] = $this->migrate(new Version002011Date20260929230000(), 'launchpad_dashboards', false, [], $added, $dropped);

		$this->assertNull($again);
		$this->assertNull($absent);
		$this->assertSame(expected: [], actual: $added);
	}//end testTheUnpublishStepChangesNothingTwiceOrWithoutTheTable()
}//end class
