<?php

/**
 * DashboardShareTableBuilderTest
 *
 * The dashboard-shares table holds one row per dashboard and recipient, defaults to
 * view-only access, and is created once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-sharing/spec.md
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\DashboardShareTableBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DashboardShareTableBuilder.
 */
class DashboardShareTableBuilderTest extends TestCase {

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
				$made[$name]['columns'][$column] = [
					'notnull' => ($options['notnull'] ?? true),
					'default' => ($options['default'] ?? null),
					'length' => ($options['length'] ?? null),
				];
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
	 * The table has the recipient columns, view-only as the default level, and an optional update time.
	 *
	 * @return void
	 */
	public function testTheSharesTableDefaultsToViewOnlyAccess(): void {
		$made = [];
		DashboardShareTableBuilder::create($this->schema([], $made));

		$this->assertSame(['launchpad_dashboard_shares'], array_keys($made));
		$columns = $made['launchpad_dashboard_shares']['columns'];
		$this->assertSame(
			['id', 'dashboard_id', 'share_type', 'share_with', 'permission_level', 'created_at', 'updated_at'],
			array_keys($columns)
		);
		$this->assertSame('view_only', $columns['permission_level']['default']);
		$this->assertTrue($columns['created_at']['notnull']);
		$this->assertFalse($columns['updated_at']['notnull']);
	}//end testTheSharesTableDefaultsToViewOnlyAccess()

	/**
	 * A dashboard is shared with a recipient once, and the lookups by dashboard and recipient are indexed.
	 *
	 * @return void
	 */
	public function testADashboardIsSharedWithARecipientOnce(): void {
		$made = [];
		DashboardShareTableBuilder::create($this->schema([], $made));

		$table = $made['launchpad_dashboard_shares'];
		$this->assertSame(['launchpad_dash_shares_pk' => ['id']], $table['primary']);
		$this->assertSame(
			['launchpad_share_unique_idx' => ['dashboard_id', 'share_type', 'share_with']],
			$table['unique']
		);
		$this->assertSame(
			[
				'launchpad_share_dash_idx' => ['dashboard_id'],
				'launchpad_share_recip_idx' => ['share_type', 'share_with'],
			],
			$table['indexes']
		);
	}//end testADashboardIsSharedWithARecipientOnce()

	/**
	 * Running again over an existing table creates nothing.
	 *
	 * @return void
	 */
	public function testAnExistingTableIsLeftAlone(): void {
		$made = [];
		DashboardShareTableBuilder::create($this->schema(['launchpad_dashboard_shares'], $made));

		$this->assertSame([], $made);
	}//end testAnExistingTableIsLeftAlone()
}//end class
