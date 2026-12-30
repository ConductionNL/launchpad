<?php

/**
 * DashboardTranslationTableBuilderTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Migration
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Migration;

use OCA\LaunchPad\Migration\DashboardTranslationTableBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The dashboard translations table gets its nine columns, its key and its three indexes.
 */
#[CoversClass(DashboardTranslationTableBuilder::class)]
class DashboardTranslationTableBuilderTest extends TestCase {
	/**
	 * A missing table is created with every column and index.
	 *
	 * @return void
	 */
	public function testCreateBuildsColumnsAndIndexes(): void {
		$columns = [];
		$table = $this->createMock(type: ITable::class);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options = []) use (&$columns) {
				$columns[$name] = $options;
				return $this->createMock(type: IColumn::class);
			}
		);
		$table->expects($this->once())->method('setPrimaryKey')
			->with(['id'], 'launchpad_trans_pk')->willReturnSelf();
		$table->expects($this->once())->method('addUniqueIndex')
			->with(['dashboard_uuid', 'language_code'], 'launchpad_trans_unique_idx')->willReturnSelf();
		$indexes = [];
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, string $name) use (&$indexes, $table) {
				$indexes[$name] = $cols;
				return $table;
			}
		);

		$schema = $this->createMock(type: ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_dash_translations')->willReturn(false);
		$schema->expects($this->once())->method('createTable')
			->with('launchpad_dash_translations')->willReturn($table);

		DashboardTranslationTableBuilder::create($schema);

		$this->assertSame(
			expected: [
				'id',
				'dashboard_uuid',
				'language_code',
				'name',
				'description',
				'widget_tree_json',
				'is_primary',
				'created_at',
				'updated_at',
			],
			actual: array_keys($columns)
		);
		$this->assertSame(expected: 36, actual: $columns['dashboard_uuid']['length']);
		$this->assertSame(expected: 16, actual: $columns['language_code']['length']);
		$this->assertFalse(condition: $columns['name']['notnull']);
		$this->assertSame(expected: 0, actual: $columns['is_primary']['default']);
		$this->assertTrue(condition: $columns['created_at']['notnull']);
		$this->assertSame(
			expected: [
				'launchpad_trans_dash_idx' => ['dashboard_uuid'],
				'launchpad_trans_primary_idx' => ['dashboard_uuid', 'is_primary'],
			],
			actual: $indexes
		);
	}//end testCreateBuildsColumnsAndIndexes()

	/**
	 * An existing table is left alone.
	 *
	 * @return void
	 */
	public function testCreateSkipsAnExistingTable(): void {
		$schema = $this->createMock(type: ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_dash_translations')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		DashboardTranslationTableBuilder::create($schema);
	}//end testCreateSkipsAnExistingTable()
}//end class
