<?php

/**
 * RoleAssignmentTableBuilderTest
 *
 * The role-assignments table holds a role per user or per group, with a role granted
 * once per target, and is created once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-roles/spec.md
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\RoleAssignmentTableBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RoleAssignmentTableBuilder.
 */
class RoleAssignmentTableBuilderTest extends TestCase {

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
	 * The table keeps user and group as optional targets and requires the role and who assigned it.
	 *
	 * @return void
	 */
	public function testTheTargetsAreOptionalAndTheRoleIsRequired(): void {
		$made = [];
		RoleAssignmentTableBuilder::create($this->schema([], $made));

		$this->assertSame(['launchpad_role_assignments'], array_keys($made));
		$columns = $made['launchpad_role_assignments']['columns'];
		$this->assertSame(['id', 'user_id', 'group_id', 'role', 'assigned_by', 'assigned_at'], array_keys($columns));
		$this->assertFalse($columns['user_id']['notnull']);
		$this->assertFalse($columns['group_id']['notnull']);
		$this->assertTrue($columns['role']['notnull']);
		$this->assertTrue($columns['assigned_by']['notnull']);
		$this->assertTrue($columns['assigned_at']['notnull']);
	}//end testTheTargetsAreOptionalAndTheRoleIsRequired()

	/**
	 * A role is granted once per user and once per group, and both targets are indexed for lookups.
	 *
	 * @return void
	 */
	public function testARoleIsGrantedOncePerTarget(): void {
		$made = [];
		RoleAssignmentTableBuilder::create($this->schema([], $made));

		$table = $made['launchpad_role_assignments'];
		$this->assertSame(['launchpad_role_assign_pk' => ['id']], $table['primary']);
		$this->assertSame(
			[
				'launchpad_role_user_uniq' => ['user_id', 'role'],
				'launchpad_role_group_uniq' => ['group_id', 'role'],
			],
			$table['unique']
		);
		$this->assertSame(
			['launchpad_role_user_idx' => ['user_id'], 'launchpad_role_group_idx' => ['group_id']],
			$table['indexes']
		);
	}//end testARoleIsGrantedOncePerTarget()

	/**
	 * Running again over an existing table creates nothing.
	 *
	 * @return void
	 */
	public function testAnExistingTableIsLeftAlone(): void {
		$made = [];
		RoleAssignmentTableBuilder::create($this->schema(['launchpad_role_assignments'], $made));

		$this->assertSame([], $made);
	}//end testAnExistingTableIsLeftAlone()
}//end class
