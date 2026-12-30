<?php

/**
 * MetadataTablesBuilderTest
 *
 * The dashboard metadata tables (field definitions and per-dashboard values) are
 * created with their columns, keys and indexes, once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-metadata-fields/spec.md
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\MetadataTablesBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MetadataTablesBuilder.
 */
class MetadataTablesBuilderTest extends TestCase {

	/**
	 * A schema double recording the tables, columns and indexes created.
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
			$made[$name] = ['columns' => [], 'primary' => null, 'unique' => [], 'indexes' => []];
			$table = $this->createMock(ITable::class);
			$table->method('addColumn')->willReturnCallback(function (string $column, mixed $type, array $options = []) use (&$made, $name): IColumn {
				$made[$name]['columns'][$column] = ['notnull' => ($options['notnull'] ?? true), 'default' => ($options['default'] ?? null)];
				return $this->createMock(IColumn::class);
			});
			$table->method('setPrimaryKey')->willReturnCallback(function (array $columns, mixed $index = false) use (&$made, $name, $table): ITable {
				$made[$name]['primary'] = [(string) $index => $columns];
				return $table;
			});
			$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, ?string $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['unique'][$index] = $columns;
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
	 * The field table has its columns, a unique key per field and an order index.
	 *
	 * @return void
	 */
	public function testTheFieldTableHasAUniqueKeyPerField(): void {
		$made = [];
		MetadataTablesBuilder::create($this->schema([], $made));

		$table = $made['launchpad_meta_fields'];
		$this->assertSame(
			['id', 'field_key', 'label', 'type', 'options', 'required', 'sort_order', 'created_at', 'updated_at'],
			array_keys($table['columns'])
		);
		$this->assertFalse($table['columns']['options']['notnull']);
		$this->assertTrue($table['columns']['label']['notnull']);
		$this->assertSame(0, $table['columns']['required']['default']);
		$this->assertSame(['' => ['id']], $table['primary']);
		$this->assertSame(['launchpad_meta_fkey' => ['field_key']], $table['unique']);
		$this->assertSame(['launchpad_meta_forder' => ['sort_order']], $table['indexes']);
	}//end testTheFieldTableHasAUniqueKeyPerField()

	/**
	 * The value table holds one value per dashboard and field, indexed by each.
	 *
	 * @return void
	 */
	public function testTheValueTableHoldsOneValuePerDashboardAndField(): void {
		$made = [];
		MetadataTablesBuilder::create($this->schema([], $made));

		$table = $made['launchpad_meta_values'];
		$this->assertSame(['id', 'dashboard_uuid', 'field_id', 'value'], array_keys($table['columns']));
		$this->assertTrue($table['columns']['value']['notnull']);
		$this->assertSame(['launchpad_meta_vunique' => ['dashboard_uuid', 'field_id']], $table['unique']);
		$this->assertSame(
			['launchpad_meta_vdash' => ['dashboard_uuid'], 'launchpad_meta_vfield' => ['field_id']],
			$table['indexes']
		);
	}//end testTheValueTableHoldsOneValuePerDashboardAndField()

	/**
	 * Each table is skipped on its own when it exists.
	 *
	 * @return void
	 */
	public function testAnExistingTableIsLeftAloneAndTheOtherIsStillMade(): void {
		$made = [];
		MetadataTablesBuilder::create($this->schema(['launchpad_meta_fields'], $made));
		$this->assertSame(['launchpad_meta_values'], array_keys($made));

		$made = [];
		MetadataTablesBuilder::create($this->schema(['launchpad_meta_fields', 'launchpad_meta_values'], $made));
		$this->assertSame([], $made);
	}//end testAnExistingTableIsLeftAloneAndTheOtherIsStillMade()
}//end class
