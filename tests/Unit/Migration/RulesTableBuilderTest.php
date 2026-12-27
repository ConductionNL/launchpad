<?php

/**
 * RulesTableBuilderTest
 *
 * The conditional rules table is created with its columns, key and placement
 * index, once, and left alone when it exists.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\RulesTableBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RulesTableBuilder.
 */
class RulesTableBuilderTest extends TestCase {

	/**
	 * A schema double recording the table, columns and indexes created.
	 *
	 * @param list<string>                        $existing Tables that already exist.
	 * @param array<string, array<string, mixed>> $made     Filled per table.
	 *
	 * @return ISchemaWrapper
	 */
	private function schema(array $existing, array &$made): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(function (string $name) use (&$made): ITable {
			$made[$name] = ['columns' => [], 'primary' => null, 'indexes' => []];
			$table = $this->createMock(ITable::class);
			$table->method('addColumn')->willReturnCallback(function (string $column, mixed $type, array $options = []) use (&$made, $name): IColumn {
				$made[$name]['columns'][$column] = ['notnull' => ($options['notnull'] ?? true), 'default' => ($options['default'] ?? null)];
				return $this->createMock(IColumn::class);
			});
			$table->method('setPrimaryKey')->willReturnCallback(function (array $columns, ?string $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['primary'] = [$index => $columns];
				return $table;
			});
			$table->method('addIndex')->willReturnCallback(function (array $columns, ?string $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['indexes'][$index] = $columns;
				return $table;
			});
			return $table;
		});

		return $schema;
	}//end schema()

	/**
	 * The rules table has its columns, an id key and an index on the widget placement.
	 *
	 * @return void
	 */
	public function testTheRulesTableIsCreatedWithItsColumnsKeyAndPlacementIndex(): void {
		$made = [];
		RulesTableBuilder::create($this->schema([], $made));

		$this->assertSame(['launchpad_conditional_rules'], array_keys($made));
		$table = $made['launchpad_conditional_rules'];
		$this->assertSame(
			['id', 'widget_placement_id', 'rule_type', 'rule_config', 'is_include', 'created_at'],
			array_keys($table['columns'])
		);
		$this->assertTrue($table['columns']['widget_placement_id']['notnull']);
		$this->assertTrue($table['columns']['rule_type']['notnull']);
		$this->assertFalse($table['columns']['rule_config']['notnull']);
		$this->assertSame(1, $table['columns']['is_include']['default']);
		$this->assertSame(['launchpad_rule_pk' => ['id']], $table['primary']);
		$this->assertSame(['launchpad_rule_placement' => ['widget_placement_id']], $table['indexes']);
	}//end testTheRulesTableIsCreatedWithItsColumnsKeyAndPlacementIndex()

	/**
	 * Running again over an existing table creates nothing.
	 *
	 * @return void
	 */
	public function testAnExistingRulesTableIsLeftAlone(): void {
		$made = [];
		RulesTableBuilder::create($this->schema(['launchpad_conditional_rules'], $made));

		$this->assertSame([], $made);
	}//end testAnExistingRulesTableIsLeftAlone()
}//end class
