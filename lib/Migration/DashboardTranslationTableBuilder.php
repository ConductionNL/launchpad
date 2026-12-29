<?php

/**
 * DashboardTranslationTableBuilder
 *
 * Builder for the oc_launchpad_dash_translations database table schema
 * — per-language content variants for dashboards. REQ-DASH-038.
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
use OCP\DB\Schema\ITable;
use OCP\DB\Types;

/**
 * Builder for the dashboard_translations database table schema.
 */
class DashboardTranslationTableBuilder {
	/**
	 * Create the launchpad_dash_translations table.
	 *
	 * Idempotent — returns immediately when the table already exists.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper.
	 *
	 * @return void
	 */
	public static function create(ISchemaWrapper $schema): void {
		if ($schema->hasTable('launchpad_dash_translations') === true) {
			return;
		}

		$table = $schema->createTable('launchpad_dash_translations');
		self::addKeyColumns(table: $table);
		self::addContentColumns(table: $table);
		self::addIndexes(table: $table);
	}//end create()

	/**
	 * Add the id, dashboard and language columns that identify a translation row.
	 *
	 * @param ITable $table The table being created.
	 *
	 * @return void
	 * @spec openspec/changes/archive/2026-05-02-dashboard-rss-feeds/specs/dashboard-rss-feeds/spec.md
	 */
	private static function addKeyColumns(ITable $table): void {
		$table->addColumn(
			'id',
			Types::BIGINT,
			[
				'autoincrement' => true,
				'notnull' => true,
				'unsigned' => true,
			]
		);
		$table->addColumn('dashboard_uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn(
			'language_code',
			Types::STRING,
			[
				'notnull' => true,
				'length' => 16,
				'comment' => 'ISO 639-1 base code (nl, en, de, fr); normalised by mapper.',
			]
		);
	}//end addKeyColumns()

	/**
	 * Add the translated content, primary flag and timestamp columns.
	 *
	 * @param ITable $table The table being created.
	 *
	 * @return void
	 * @spec openspec/changes/archive/2026-05-02-dashboard-rss-feeds/specs/dashboard-rss-feeds/spec.md
	 */
	private static function addContentColumns(ITable $table): void {
		$table->addColumn('name', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addColumn('description', Types::TEXT, ['notnull' => false]);
		$table->addColumn(
			'widget_tree_json',
			Types::TEXT,
			[
				'notnull' => false,
				'comment' => 'Localised widget tree JSON — mirrors oc_launchpad_dashboards shape.',
			]
		);
		$table->addColumn(
			'is_primary',
			Types::SMALLINT,
			[
				'notnull' => true,
				'default' => 0,
				'unsigned' => true,
				'comment' => 'Exactly one row per dashboard MUST have is_primary=1 (service-enforced).',
			]
		);
		$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
		$table->addColumn('updated_at', Types::DATETIME, ['notnull' => false]);
	}//end addContentColumns()

	/**
	 * Add the primary key and the three lookup indexes.
	 *
	 * @param ITable $table The table being created.
	 *
	 * @return void
	 * @spec openspec/changes/archive/2026-05-02-dashboard-rss-feeds/specs/dashboard-rss-feeds/spec.md
	 */
	private static function addIndexes(ITable $table): void {
		$table->setPrimaryKey(['id'], 'launchpad_trans_pk');
		$table->addIndex(['dashboard_uuid'], 'launchpad_trans_dash_idx');
		$table->addUniqueIndex(['dashboard_uuid', 'language_code'], 'launchpad_trans_unique_idx');
		$table->addIndex(['dashboard_uuid', 'is_primary'], 'launchpad_trans_primary_idx');
	}//end addIndexes()
}//end class
