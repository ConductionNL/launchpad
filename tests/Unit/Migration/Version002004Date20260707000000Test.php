<?php

/**
 * Unit tests for Version002004Date20260707000000: the acknowledgement receipts
 * table is created once with its keys and indexes, and the placements table gets
 * the six acknowledgement columns, each only when it is missing.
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

use OCA\LaunchPad\Migration\Version002004Date20260707000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The acknowledgement tables and columns migration.
 */
#[CoversClass(Version002004Date20260707000000::class)]
class Version002004Date20260707000000Test extends TestCase {

	/**
	 * What the schema was asked to do.
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private array $log = [];

	/**
	 * Start every test with an empty log.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->log = [
			'created'  => [],
			'columns'  => [],
			'pk'       => [],
			'unique'   => [],
			'index'    => [],
			'placeCol' => [],
		];
	}//end setUp()

	/**
	 * A table double that records what is added to it, and has the named columns.
	 *
	 * @param string             $key The log key for the columns added to it.
	 * @param array<int, string> $has The columns it already has.
	 *
	 * @return ITable
	 */
	private function table(string $key, array $has=[]): ITable {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturnCallback(
			static fn (string $name): bool => in_array($name, $has, true)
		);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use ($key): IColumn {
				$this->log[$key][$name] = ['type' => $type, 'options' => $options];
				return $this->createMock(IColumn::class);
			}
		);
		$table->method('setPrimaryKey')->willReturnCallback(
			function (array $columns, string $name) use ($table): ITable {
				$this->log['pk'][$name] = $columns;
				return $table;
			}
		);
		$table->method('addUniqueIndex')->willReturnCallback(
			function (array $columns, string $name) use ($table): ITable {
				$this->log['unique'][$name] = $columns;
				return $table;
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $columns, string $name) use ($table): ITable {
				$this->log['index'][$name] = $columns;
				return $table;
			}
		);

		return $table;
	}//end table()

	/**
	 * Run the step over a schema.
	 *
	 * @param array<int, string> $tables         The tables the schema has.
	 * @param array<int, string> $placementHas   The columns the placements table has.
	 *
	 * @return ISchemaWrapper The schema the step answered.
	 */
	private function migrate(array $tables, array $placementHas=[]): ISchemaWrapper {
		$receipts   = $this->table('columns');
		$placements = $this->table('placeCol', $placementHas);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => in_array($name, $tables, true)
		);
		$schema->method('createTable')->willReturnCallback(
			function (string $name) use ($receipts): ITable {
				$this->log['created'][] = $name;
				return $receipts;
			}
		);
		$schema->method('getTable')->willReturnCallback(
			static fn (string $name): ITable => $name === 'launchpad_widget_placements' ? $placements : throw new \LogicException('Unexpected table '.$name)
		);

		$answer = (new Version002004Date20260707000000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);

		$this->assertSame(expected: $schema, actual: $answer);

		return $schema;
	}//end migrate()

	/**
	 * A fresh install gets the receipts table with its columns, primary key and both indexes.
	 *
	 * @return void
	 */
	public function testTheReceiptsTableIsCreatedWithItsKeys(): void {
		$this->migrate(tables: []);

		$this->assertSame(expected: ['launchpad_acknowledgements'], actual: $this->log['created']);
		$this->assertSame(
			expected: ['id', 'announcement_key', 'user_id', 'content_version', 'acknowledged_at'],
			actual: array_keys($this->log['columns'])
		);
		$this->assertSame(expected: Types::DATETIME, actual: $this->log['columns']['acknowledged_at']['type']);
		$this->assertSame(expected: 64, actual: $this->log['columns']['user_id']['options']['length']);
		$this->assertSame(expected: ['launchpad_ack_pk' => ['id']], actual: $this->log['pk']);
		$this->assertSame(
			expected: ['launchpad_ack_unique' => ['announcement_key', 'user_id', 'content_version']],
			actual: $this->log['unique']
		);
		$this->assertSame(expected: ['launchpad_ack_ann_ver' => ['announcement_key', 'content_version']], actual: $this->log['index']);
	}//end testTheReceiptsTableIsCreatedWithItsKeys()

	/**
	 * An existing receipts table is not created again.
	 *
	 * @return void
	 */
	public function testAnExistingReceiptsTableIsLeftAlone(): void {
		$this->migrate(tables: ['launchpad_acknowledgements']);

		$this->assertSame(expected: [], actual: $this->log['created']);
		$this->assertSame(expected: [], actual: $this->log['columns']);
	}//end testAnExistingReceiptsTableIsLeftAlone()

	/**
	 * The placements table gets all six acknowledgement columns, with the short content version name.
	 *
	 * @return void
	 */
	public function testThePlacementsTableGetsAllSixColumns(): void {
		$this->migrate(tables: ['launchpad_acknowledgements', 'launchpad_widget_placements']);

		$this->assertSame(
			expected: [
				'requires_acknowledgement',
				'acknowledgement_prompt',
				'acknowledgement_deadline',
				'reacknowledge_on_change',
				'ack_content_version',
				'announcement_key',
			],
			actual: array_keys($this->log['placeCol'])
		);
		$this->assertSame(expected: Types::TEXT, actual: $this->log['placeCol']['acknowledgement_prompt']['type']);
		$this->assertFalse($this->log['placeCol']['acknowledgement_deadline']['options']['notnull']);
		$this->assertSame(expected: 1, actual: $this->log['placeCol']['ack_content_version']['options']['default']);
		$this->assertSame(expected: 36, actual: $this->log['placeCol']['announcement_key']['options']['length']);
		$this->assertLessThanOrEqual(30, max(array_map('strlen', array_keys($this->log['placeCol']))));
	}//end testThePlacementsTableGetsAllSixColumns()

	/**
	 * Only the missing placement columns are added.
	 *
	 * @return void
	 */
	public function testOnlyTheMissingPlacementColumnsAreAdded(): void {
		$this->migrate(
			tables: ['launchpad_acknowledgements', 'launchpad_widget_placements'],
			placementHas: ['requires_acknowledgement', 'acknowledgement_prompt', 'acknowledgement_deadline', 'reacknowledge_on_change']
		);

		$this->assertSame(expected: ['ack_content_version', 'announcement_key'], actual: array_keys($this->log['placeCol']));
	}//end testOnlyTheMissingPlacementColumnsAreAdded()

	/**
	 * Without the placements table, no placement column is added.
	 *
	 * @return void
	 */
	public function testNoPlacementColumnsWithoutThePlacementsTable(): void {
		$this->migrate(tables: ['launchpad_acknowledgements']);

		$this->assertSame(expected: [], actual: $this->log['placeCol']);
	}//end testNoPlacementColumnsWithoutThePlacementsTable()
}//end class
