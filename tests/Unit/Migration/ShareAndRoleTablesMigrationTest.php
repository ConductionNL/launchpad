<?php

/**
 * ShareAndRoleTablesMigrationTest
 *
 * The dashboard-shares and role-assignments migrations create their table with
 * the specified columns, keys and indexes, and leave an existing table alone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use Closure;
use OCA\LaunchPad\Migration\Version001005Date20260430120000;
use OCA\LaunchPad\Migration\Version001009Date20260502120000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Version001005Date20260430120000 and Version001009Date20260502120000.
 */
class ShareAndRoleTablesMigrationTest extends TestCase {

	/**
	 * A schema double recording the tables, columns and indexes created.
	 *
	 * @param list<string>                         $existing Tables that already exist.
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
	 * Runs a migration step over a schema.
	 *
	 * @param SimpleMigrationStep $step   The step.
	 * @param ISchemaWrapper      $schema The schema double.
	 *
	 * @return ISchemaWrapper|null What the step returns.
	 */
	private function migrate(SimpleMigrationStep $step, ISchemaWrapper $schema): ?ISchemaWrapper {
		return $step->changeSchema(
			$this->createMock(IOutput::class),
			Closure::fromCallable(static fn () => $schema),
			[]
		);
	}//end migrate()

	/**
	 * The shares table gets its columns, a unique recipient per dashboard and a view-only default.
	 *
	 * @return void
	 */
	public function testShareTableIsCreated(): void {
		$made = [];
		$schema = $this->schema([], $made);

		$this->assertSame($schema, $this->migrate(new Version001005Date20260430120000(), $schema));
		$this->assertSame(['launchpad_dashboard_shares'], array_keys($made));

		$table = $made['launchpad_dashboard_shares'];
		$this->assertSame(
			['id', 'dashboard_id', 'share_type', 'share_with', 'permission_level', 'created_at', 'updated_at'],
			array_keys($table['columns'])
		);
		$this->assertSame('view_only', $table['columns']['permission_level']['default']);
		$this->assertFalse($table['columns']['updated_at']['notnull']);
		$this->assertSame(['launchpad_dash_shares_pk' => ['id']], $table['primary']);
		$this->assertSame(
			['launchpad_share_unique_idx' => ['dashboard_id', 'share_type', 'share_with']],
			$table['unique']
		);
		$this->assertSame(
			['launchpad_share_dash_idx' => ['dashboard_id'], 'launchpad_share_recip_idx' => ['share_type', 'share_with']],
			$table['indexes']
		);
	}//end testShareTableIsCreated()

	/**
	 * The role table allows a user or a group per row and one assignment per role for each.
	 *
	 * @return void
	 */
	public function testRoleTableIsCreated(): void {
		$made = [];
		$schema = $this->schema([], $made);

		$this->assertSame($schema, $this->migrate(new Version001009Date20260502120000(), $schema));
		$this->assertSame(['launchpad_role_assignments'], array_keys($made));

		$table = $made['launchpad_role_assignments'];
		$this->assertSame(
			['id', 'user_id', 'group_id', 'role', 'assigned_by', 'assigned_at'],
			array_keys($table['columns'])
		);
		$this->assertFalse($table['columns']['user_id']['notnull']);
		$this->assertFalse($table['columns']['group_id']['notnull']);
		$this->assertTrue($table['columns']['role']['notnull']);
		$this->assertSame(['launchpad_role_assign_pk' => ['id']], $table['primary']);
		$this->assertSame(
			['launchpad_role_user_uniq' => ['user_id', 'role'], 'launchpad_role_group_uniq' => ['group_id', 'role']],
			$table['unique']
		);
		$this->assertSame(
			['launchpad_role_user_idx' => ['user_id'], 'launchpad_role_group_idx' => ['group_id']],
			$table['indexes']
		);
	}//end testRoleTableIsCreated()

	/**
	 * An existing table is not recreated.
	 *
	 * @return void
	 */
	public function testExistingTablesAreLeftAlone(): void {
		$made = [];
		$schema = $this->schema(['launchpad_dashboard_shares', 'launchpad_role_assignments'], $made);

		$this->migrate(new Version001005Date20260430120000(), $schema);
		$this->migrate(new Version001009Date20260502120000(), $schema);

		$this->assertSame([], $made);
	}//end testExistingTablesAreLeftAlone()
}//end class
