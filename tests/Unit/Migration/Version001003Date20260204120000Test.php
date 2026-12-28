<?php

/**
 * Unit tests for the tile configuration columns migration.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Migration
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version001003Date20260204120000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Version001003Date20260204120000.
 *
 * @spec openspec/specs/app-tile-widget/spec.md
 */
class Version001003Date20260204120000Test extends TestCase {

	private const COLUMNS = [
		'tile_type',
		'tile_title',
		'tile_icon',
		'tile_icon_type',
		'tile_background_color',
		'tile_text_color',
		'tile_link_type',
		'tile_link_value',
	];

	/**
	 * Run the migration over a schema whose placements table has or lacks columns.
	 *
	 * @param bool         $hasTable Whether the placements table exists.
	 * @param list<string> $existing Columns that exist already.
	 * @param array        $added    Receives the addColumn arguments, keyed by column name.
	 *
	 * @return ISchemaWrapper
	 */
	private function migrate(bool $hasTable, array $existing, array &$added): ISchemaWrapper {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$table->method('addColumn')->willReturnCallback(
			function (string $name, $type, array $options) use (&$added): IColumn {
				$added[$name] = [$type, $options];
				return $this->createMock(IColumn::class);
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_widget_placements')->willReturn($hasTable);
		$schema->method('getTable')->willReturn($table);

		$result = (new Version001003Date20260204120000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn () => $schema,
			[]
		);
		$this->assertSame($schema, $result);

		return $schema;
	}

	/**
	 * Every tile column is added, in order, as a nullable string without a default.
	 *
	 * @return void
	 */
	public function testEveryTileColumnIsAddedAsANullableString(): void {
		$added = [];
		$this->migrate(hasTable: true, existing: [], added: $added);

		$this->assertSame(self::COLUMNS, array_keys($added));
		foreach ($added as $name => [$type, $options]) {
			$this->assertSame(Types::STRING, $type, $name);
			$this->assertFalse($options['notnull'], $name);
			$this->assertNull($options['default'], $name);
		}

		$this->assertSame(7, $added['tile_background_color'][1]['length']);
		$this->assertSame(2000, $added['tile_icon'][1]['length']);
	}

	/**
	 * A column that already exists is not added again, so a rerun changes nothing.
	 *
	 * @return void
	 */
	public function testExistingColumnsAreNotAddedAgain(): void {
		$added = [];
		$this->migrate(hasTable: true, existing: ['tile_type', 'tile_title'], added: $added);
		$this->assertSame(array_slice(self::COLUMNS, 2), array_keys($added));

		$none = [];
		$this->migrate(hasTable: true, existing: self::COLUMNS, added: $none);
		$this->assertSame([], $none);
	}

	/**
	 * Without the placements table nothing is added.
	 *
	 * @return void
	 */
	public function testNothingIsAddedWithoutThePlacementsTable(): void {
		$added = [];
		$this->migrate(hasTable: false, existing: [], added: $added);
		$this->assertSame([], $added);
	}
}
