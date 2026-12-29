<?php

/**
 * RoleFeaturePermissionTableBuilderTest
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

use OCA\LaunchPad\Migration\RoleFeaturePermissionTableBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The role-feature-permissions table gets its nine columns, its primary key and its group index.
 */
#[CoversClass(RoleFeaturePermissionTableBuilder::class)]
class RoleFeaturePermissionTableBuilderTest extends TestCase {
	/**
	 * A missing table is created with every column, in order, and both indexes.
	 *
	 * @return void
	 */
	public function testCreateBuildsColumnsAndIndexes(): void {
		$columns = [];
		$table   = $this->createMock(type: ITable::class);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options = []) use (&$columns) {
				$columns[$name] = [$type, $options];
				return $this->createMock(type: IColumn::class);
			}
		);
		$table->expects($this->once())->method('setPrimaryKey')->with(['id'], 'launchpad_rfp_pk')->willReturnSelf();
		$table->expects($this->once())->method('addUniqueIndex')->with(['group_id'], 'launchpad_rfp_group')->willReturnSelf();

		$schema = $this->createMock(type: ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_role_feat_perms')->willReturn(false);
		$schema->expects($this->once())->method('createTable')->with('launchpad_role_feat_perms')->willReturn($table);

		RoleFeaturePermissionTableBuilder::create($schema);

		$this->assertSame(
			expected: ['id', 'name', 'description', 'group_id', 'allowed_widgets', 'denied_widgets', 'priority_weights', 'created_at', 'updated_at'],
			actual: array_keys($columns)
		);
		$this->assertSame(expected: [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]], actual: $columns['id']);
		$this->assertSame(expected: [Types::STRING, ['notnull' => true, 'length' => 255]], actual: $columns['group_id']);
		$this->assertSame(expected: [Types::TEXT, ['notnull' => false]], actual: $columns['denied_widgets']);
		$this->assertSame(expected: [Types::STRING, ['notnull' => false, 'length' => 32]], actual: $columns['updated_at']);
	}//end testCreateBuildsColumnsAndIndexes()

	/**
	 * An existing table is left alone.
	 *
	 * @return void
	 */
	public function testCreateSkipsAnExistingTable(): void {
		$schema = $this->createMock(type: ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_role_feat_perms')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		RoleFeaturePermissionTableBuilder::create($schema);
	}//end testCreateSkipsAnExistingTable()
}//end class
