<?php

/**
 * CatalogueTablesMigrationTest
 *
 * The launcher app catalogue migration creates the approved-apps table and the
 * app-requests table with their columns, keys and indexes, and does nothing when
 * both exist.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/tasks.md#task-1
 */

declare(strict_types=1);

namespace Unit\Migration;

use Closure;
use OCA\LaunchPad\Migration\Version002015Date20261114130000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Version002015Date20261114130000.
 */
class CatalogueTablesMigrationTest extends TestCase {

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
	 * Runs the migration step over a schema.
	 *
	 * @param ISchemaWrapper $schema The schema double.
	 *
	 * @return ISchemaWrapper|null What the step returns.
	 */
	private function migrate(ISchemaWrapper $schema): ?ISchemaWrapper {
		return (new Version002015Date20261114130000())->changeSchema(
			$this->createMock(IOutput::class),
			Closure::fromCallable(static fn () => $schema),
			[]
		);
	}//end migrate()

	/**
	 * Both tables are made, the catalogue with a unique uuid and the requests with status indexes.
	 *
	 * @return void
	 */
	public function testBothTablesAreCreated(): void {
		$made = [];
		$schema = $this->schema([], $made);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame(['launchpad_catalogue_apps', 'launchpad_app_requests'], array_keys($made));

		$apps = $made['launchpad_catalogue_apps'];
		$this->assertSame(
			['id', 'uuid', 'name', 'description', 'icon', 'icon_type', 'link_type', 'link_value', 'target_groups', 'sort_order', 'created_at', 'updated_at'],
			array_keys($apps['columns'])
		);
		$this->assertTrue($apps['columns']['link_value']['notnull']);
		$this->assertFalse($apps['columns']['target_groups']['notnull']);
		$this->assertSame('class', $apps['columns']['icon_type']['default']);
		$this->assertSame(['launchpad_cat_apps_pk' => ['id']], $apps['primary']);
		$this->assertSame(['launchpad_cat_uuid' => ['uuid']], $apps['unique']);

		$requests = $made['launchpad_app_requests'];
		$this->assertSame(
			['id', 'uuid', 'requested_by', 'app_name', 'purpose', 'status', 'decided_by', 'decision_note', 'catalogue_app_id', 'created_at', 'decided_at'],
			array_keys($requests['columns'])
		);
		$this->assertSame('open', $requests['columns']['status']['default']);
		$this->assertFalse($requests['columns']['catalogue_app_id']['notnull']);
		$this->assertSame(['launchpad_app_req_pk' => ['id']], $requests['primary']);
		$this->assertSame(['launchpad_areq_uuid' => ['uuid']], $requests['unique']);
		$this->assertSame(
			['launchpad_areq_user_status' => ['requested_by', 'status'], 'launchpad_areq_status' => ['status']],
			$requests['indexes']
		);
	}//end testBothTablesAreCreated()

	/**
	 * Only the missing table is made, and nothing is returned when both exist.
	 *
	 * @return void
	 */
	public function testExistingTablesAreLeftAlone(): void {
		$made = [];
		$this->assertNotNull($this->migrate($this->schema(['launchpad_catalogue_apps'], $made)));
		$this->assertSame(['launchpad_app_requests'], array_keys($made));

		$made = [];
		$this->assertNull($this->migrate($this->schema(['launchpad_catalogue_apps', 'launchpad_app_requests'], $made)));
		$this->assertSame([], $made);
	}//end testExistingTablesAreLeftAlone()
}//end class
