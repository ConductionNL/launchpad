<?php

/**
 * RoleFeaturePermissionTableBuilder
 *
 * Builder for the `launchpad_role_feat_perms` schema (REQ-RFP-001..010).
 *
 * @category  Migration
 * @package   OCA\LaunchPad\Migration
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;

/**
 * Schema builder for the role-feature-permissions table.
 */
class RoleFeaturePermissionTableBuilder {
	/**
	 * The table's columns, in order: name, type and options.
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private const COLUMNS = [
		['id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		['name', Types::STRING, ['notnull' => true, 'length' => 255]],
		['description', Types::TEXT, ['notnull' => false]],
		['group_id', Types::STRING, ['notnull' => true, 'length' => 255]],
		['allowed_widgets', Types::TEXT, ['notnull' => false]],
		['denied_widgets', Types::TEXT, ['notnull' => false]],
		['priority_weights', Types::TEXT, ['notnull' => false]],
		['created_at', Types::STRING, ['notnull' => false, 'length' => 32]],
		['updated_at', Types::STRING, ['notnull' => false, 'length' => 32]],
	];

	/**
	 * Create the table when missing.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper.
	 *
	 * @return void
	 */
	public static function create(ISchemaWrapper $schema): void {
		if ($schema->hasTable(tableName: 'launchpad_role_feat_perms') === true) {
			return;
		}

		$table = $schema->createTable(tableName: 'launchpad_role_feat_perms');

		self::addColumns(table: $table);
		self::addIndexes(table: $table);
	}//end create()

	/**
	 * Add columns to the table.
	 *
	 * @param \OCP\DB\Schema\ITable $table The table instance.
	 *
	 * @return void
	 */
	private static function addColumns($table): void {
		foreach (self::COLUMNS as [$name, $type, $options]) {
			$table->addColumn(name: $name, typeName: $type, options: $options);
		}
	}//end addColumns()

	/**
	 * Add primary key + uniqueness index on group_id.
	 *
	 * @param \OCP\DB\Schema\ITable $table The table instance.
	 *
	 * @return void
	 */
	private static function addIndexes($table): void {
		$table->setPrimaryKey(columnNames: ['id'], indexName: 'launchpad_rfp_pk');
		$table->addUniqueIndex(
			columnNames: ['group_id'],
			indexName: 'launchpad_rfp_group'
		);
	}//end addIndexes()
}//end class
