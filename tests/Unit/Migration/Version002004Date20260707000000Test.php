<?php

/**
 * Unit tests for the step that adds acknowledgements: it creates the
 * acknowledgements table once and adds the acknowledgement columns the
 * widget placements table is still missing.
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
 * The acknowledgements table and the placements' acknowledgement columns.
 */
#[CoversClass(Version002004Date20260707000000::class)]
class Version002004Date20260707000000Test extends TestCase {

	/**
	 * A table double that records what is added to it.
	 *
	 * @param array<int, string>                 $has     The columns it already has.
	 * @param array<string, array<string,mixed>> $columns Receives each added column's type and options.
	 * @param array<string, mixed>               $keys    Receives the primary key and indexes.
	 *
	 * @return ITable The double.
	 */
	private function table(array $has, array &$columns, array &$keys): ITable {
		$table = $this->createMock(type: ITable::class);
		$table->method('hasColumn')->willReturnCallback(
			static fn (string $name): bool => in_array(needle: $name, haystack: $has, strict: true)
		);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$columns): IColumn {
				$columns[$name] = ['type' => $type, 'options' => $options];
				return $this->createMock(type: IColumn::class);
			}
		);
		$table->method('setPrimaryKey')->willReturnCallback(
			function (array $cols, string $name) use (&$keys, $table): ITable {
				$keys['primary'] = [$cols, $name];
				return $table;
			}
		);
		$table->method('addUniqueIndex')->willReturnCallback(
			function (array $cols, string $name) use (&$keys, $table): ITable {
				$keys['unique'][] = [$cols, $name];
				return $table;
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, string $name) use (&$keys, $table): ITable {
				$keys['index'][] = [$cols, $name];
				return $table;
			}
		);

		return $table;
	}//end table()

	/**
	 * Run the step over a schema.
	 *
	 * @param bool               $hasAcks       Whether the acknowledgements table exists.
	 * @param bool               $hasPlacements Whether the placements table exists.
	 * @param array<int, string> $placementHas  The columns the placements table already has.
	 * @param array<int, string> $created       Receives the names of the tables created.
	 * @param array              $ackColumns    Receives the acknowledgements table's columns.
	 * @param array              $ackKeys       Receives the acknowledgements table's keys.
	 * @param array              $placedColumns Receives the columns added to the placements table.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null} The schema and the answer.
	 */
	private function migrate(
		bool $hasAcks,
		bool $hasPlacements,
		array $placementHas,
		array &$created,
		array &$ackColumns,
		array &$ackKeys,
		array &$placedColumns,
	): array {
		$placementKeys = [];
		$acks          = $this->table(has: [], columns: $ackColumns, keys: $ackKeys);
		$placements    = $this->table(has: $placementHas, columns: $placedColumns, keys: $placementKeys);

		$schema = $this->createMock(type: ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => ($name === 'launchpad_acknowledgements' && $hasAcks)
				|| ($name === 'launchpad_widget_placements' && $hasPlacements)
		);
		$schema->method('createTable')->willReturnCallback(
			function (string $name) use (&$created, $acks): ITable {
				$created[] = $name;
				return $acks;
			}
		);
		$schema->method('getTable')->willReturnCallback(
			static function (string $name) use ($placements): ITable {
				if ($name !== 'launchpad_widget_placements') {
					throw new \LogicException('Unexpected table '.$name);
				}

				return $placements;
			}
		);

		$answer = (new Version002004Date20260707000000())->changeSchema(
			$this->createMock(type: IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);

		return [$schema, $answer];
	}//end migrate()

	/**
	 * A fresh schema gets the acknowledgements table with its columns, keys and indexes.
	 *
	 * @return void
	 */
	public function testCreatesTheAcknowledgementsTable(): void {
		$created = [];
		$columns = [];
		$keys    = [];
		$placed  = [];
		[$schema, $answer] = $this->migrate(
			hasAcks: false,
			hasPlacements: false,
			placementHas: [],
			created: $created,
			ackColumns: $columns,
			ackKeys: $keys,
			placedColumns: $placed
		);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['launchpad_acknowledgements'], actual: $created);
		$this->assertSame(
			expected: ['id', 'announcement_key', 'user_id', 'content_version', 'acknowledged_at'],
			actual: array_keys(array: $columns)
		);
		$this->assertTrue(condition: $columns['id']['options']['autoincrement']);
		$this->assertSame(expected: 36, actual: $columns['announcement_key']['options']['length']);
		$this->assertSame(expected: 64, actual: $columns['user_id']['options']['length']);
		$this->assertSame(expected: 1, actual: $columns['content_version']['options']['default']);
		$this->assertSame(expected: Types::DATETIME, actual: $columns['acknowledged_at']['type']);
		$this->assertSame(expected: [['id'], 'launchpad_ack_pk'], actual: $keys['primary']);
		$this->assertSame(
			expected: [[['announcement_key', 'user_id', 'content_version'], 'launchpad_ack_unique']],
			actual: $keys['unique']
		);
		$this->assertSame(
			expected: [[['announcement_key', 'content_version'], 'launchpad_ack_ann_ver']],
			actual: $keys['index']
		);
		$this->assertSame(expected: [], actual: $placed);
	}//end testCreatesTheAcknowledgementsTable()

	/**
	 * The placements table gets the six acknowledgement columns it is missing, and the existing table is not created again.
	 *
	 * @return void
	 */
	public function testAddsTheMissingPlacementColumns(): void {
		$created = [];
		$columns = [];
		$keys    = [];
		$placed  = [];
		$this->migrate(
			hasAcks: true,
			hasPlacements: true,
			placementHas: ['id'],
			created: $created,
			ackColumns: $columns,
			ackKeys: $keys,
			placedColumns: $placed
		);

		$this->assertSame(expected: [], actual: $created);
		$this->assertSame(
			expected: [
				'requires_acknowledgement',
				'acknowledgement_prompt',
				'acknowledgement_deadline',
				'reacknowledge_on_change',
				'ack_content_version',
				'announcement_key',
			],
			actual: array_keys(array: $placed)
		);
		$this->assertSame(expected: Types::SMALLINT, actual: $placed['requires_acknowledgement']['type']);
		$this->assertSame(expected: 0, actual: $placed['requires_acknowledgement']['options']['default']);
		$this->assertSame(expected: Types::TEXT, actual: $placed['acknowledgement_prompt']['type']);
		$this->assertFalse(condition: $placed['acknowledgement_prompt']['options']['notnull']);
		$this->assertSame(expected: Types::DATE, actual: $placed['acknowledgement_deadline']['type']);
		$this->assertSame(expected: 1, actual: $placed['ack_content_version']['options']['default']);
		$this->assertFalse(condition: $placed['announcement_key']['options']['notnull']);
	}//end testAddsTheMissingPlacementColumns()

	/**
	 * Only the columns still missing are added, and a schema without the placements table is not asked for it.
	 *
	 * @return void
	 */
	public function testAddsOnlyWhatIsMissing(): void {
		$created = [];
		$columns = [];
		$keys    = [];
		$placed  = [];
		$present = [
			'requires_acknowledgement',
			'acknowledgement_prompt',
			'acknowledgement_deadline',
			'reacknowledge_on_change',
			'ack_content_version',
		];
		[$schema, $answer] = $this->migrate(
			hasAcks: true,
			hasPlacements: true,
			placementHas: $present,
			created: $created,
			ackColumns: $columns,
			ackKeys: $keys,
			placedColumns: $placed
		);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['announcement_key'], actual: array_keys(array: $placed));

		$placed = [];
		$this->migrate(
			hasAcks: true,
			hasPlacements: false,
			placementHas: [],
			created: $created,
			ackColumns: $columns,
			ackKeys: $keys,
			placedColumns: $placed
		);
		$this->assertSame(expected: [], actual: $placed);
		$this->assertSame(expected: [], actual: $columns);
	}//end testAddsOnlyWhatIsMissing()
}//end class
