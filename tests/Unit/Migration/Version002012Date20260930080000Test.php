<?php

/**
 * Version002012Date20260930080000Test
 *
 * The profile values migration creates its table once, with every column, the
 * primary key and both indexes.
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

use OCA\LaunchPad\Migration\Version002012Date20260930080000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

class Version002012Date20260930080000Test extends TestCase {
	/**
	 * Run the migration and record what it builds.
	 *
	 * @param bool                 $hasTable Whether the table already exists.
	 * @param array<string, mixed> $built    Filled with the columns, primary key and indexes.
	 *
	 * @return ISchemaWrapper|null The migration's result.
	 */
	private function migrate(bool $hasTable, array &$built): ?ISchemaWrapper {
		$built = ['columns' => [], 'primary' => null, 'indexes' => []];
		$table = $this->createMock(ITable::class);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$built): IColumn {
				$built['columns'][$name] = $type;
				return $this->createMock(IColumn::class);
			}
		);
		$table->method('setPrimaryKey')->willReturnCallback(
			function (array $columns, ?string $name = null) use (&$built, $table): ITable {
				$built['primary'] = [$columns, $name];
				return $table;
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $columns, ?string $name = null) use (&$built, $table): ITable {
				$built['indexes'][(string) $name] = $columns;
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_profile_values')->willReturn($hasTable);
		$schema->expects($hasTable === true ? $this->never() : $this->once())
			->method('createTable')->with('launchpad_profile_values')->willReturn($table);

		return (new Version002012Date20260930080000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);
	}

	public function testTheTableIsCreatedWithItsColumnsAndIndexes(): void {
		$built = [];
		$this->assertNotNull($this->migrate(hasTable: false, built: $built));

		$this->assertSame(
			['id', 'user_id', 'field_key', 'value', 'value_search', 'source', 'scope', 'updated_at'],
			array_keys($built['columns'])
		);
		$this->assertSame([['id'], 'launchpad_pv_pk'], $built['primary']);
		$this->assertSame(
			['launchpad_pv_user' => ['user_id'], 'launchpad_pv_field' => ['field_key']],
			$built['indexes']
		);
	}

	public function testAnExistingTableIsLeftAlone(): void {
		$built = [];
		$this->assertNull($this->migrate(hasTable: true, built: $built));
		$this->assertSame([], $built['columns']);
	}
}
