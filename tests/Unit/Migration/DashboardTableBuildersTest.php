<?php

/**
 * DashboardTableBuildersTest
 *
 * The dashboard lock, translation, version and feed cache tables are created
 * with their columns, keys and indexes, and left alone when they exist.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\DashboardLockTableBuilder;
use OCA\LaunchPad\Migration\DashboardTranslationTableBuilder;
use OCA\LaunchPad\Migration\DashboardVersionTableBuilder;
use OCA\LaunchPad\Migration\FeedCacheTableBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the dashboard-related table builders.
 */
class DashboardTableBuildersTest extends TestCase {

	/**
	 * A schema double recording the table, columns and indexes created.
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
			$made[$name] = ['columns' => [], 'primary' => null, 'indexes' => [], 'unique' => []];
			$table = $this->createMock(ITable::class);
			$table->method('addColumn')->willReturnCallback(function (string $column, mixed $type, array $options = []) use (&$made, $name): IColumn {
				$made[$name]['columns'][$column] = ['notnull' => ($options['notnull'] ?? true), 'default' => ($options['default'] ?? null)];
				return $this->createMock(IColumn::class);
			});
			$table->method('setPrimaryKey')->willReturnCallback(function (array $columns, mixed $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['primary'] = [(string) ($index ?: 'unnamed') => $columns];
				return $table;
			});
			$table->method('addIndex')->willReturnCallback(function (array $columns, ?string $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['indexes'][$index] = $columns;
				return $table;
			});
			$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, mixed $index = null) use (&$made, $name, $table): ITable {
				$made[$name]['unique'][$index] = $columns;
				return $table;
			});
			return $table;
		});

		return $schema;
	}//end schema()

	/**
	 * The lock table has its columns, a unique lock per dashboard and two lookup indexes.
	 *
	 * @return void
	 */
	public function testTheLockTableHoldsOneLockPerDashboard(): void {
		$made = [];
		DashboardLockTableBuilder::create($this->schema([], $made));

		$this->assertSame(['launchpad_dashboard_locks'], array_keys($made));
		$table = $made['launchpad_dashboard_locks'];
		$this->assertSame(['id', 'dashboard_uuid', 'user_id', 'display_name', 'created_at', 'updated_at'], array_keys($table['columns']));
		$this->assertSame(['launchpad_dash_locks_pk' => ['id']], $table['primary']);
		$this->assertSame(['launchpad_lock_dash_unique' => ['dashboard_uuid']], $table['unique']);
		$this->assertSame(
			['launchpad_lock_user_idx' => ['user_id'], 'launchpad_lock_updated_idx' => ['updated_at']],
			$table['indexes']
		);
	}//end testTheLockTableHoldsOneLockPerDashboard()

	/**
	 * The translation table is unique per dashboard and language, and its texts are optional.
	 *
	 * @return void
	 */
	public function testTheTranslationTableIsUniquePerDashboardAndLanguage(): void {
		$made = [];
		DashboardTranslationTableBuilder::create($this->schema([], $made));

		$table = $made['launchpad_dash_translations'];
		$this->assertSame(
			['id', 'dashboard_uuid', 'language_code', 'name', 'description', 'widget_tree_json', 'is_primary', 'created_at', 'updated_at'],
			array_keys($table['columns'])
		);
		$this->assertTrue($table['columns']['language_code']['notnull']);
		$this->assertFalse($table['columns']['name']['notnull']);
		$this->assertFalse($table['columns']['widget_tree_json']['notnull']);
		$this->assertSame(0, $table['columns']['is_primary']['default']);
		$this->assertSame(['launchpad_trans_pk' => ['id']], $table['primary']);
		$this->assertSame(['launchpad_trans_unique_idx' => ['dashboard_uuid', 'language_code']], $table['unique']);
		$this->assertSame(
			['launchpad_trans_dash_idx' => ['dashboard_uuid'], 'launchpad_trans_primary_idx' => ['dashboard_uuid', 'is_primary']],
			$table['indexes']
		);
	}//end testTheTranslationTableIsUniquePerDashboardAndLanguage()

	/**
	 * The version table numbers each snapshot once per dashboard and keeps the note optional.
	 *
	 * @return void
	 */
	public function testTheVersionTableNumbersSnapshotsPerDashboard(): void {
		$made = [];
		DashboardVersionTableBuilder::create($this->schema([], $made));

		$table = $made['launchpad_dash_versions'];
		$this->assertSame(
			['id', 'dashboard_uuid', 'version_number', 'snapshot_json', 'created_by', 'created_at', 'note'],
			array_keys($table['columns'])
		);
		$this->assertTrue($table['columns']['snapshot_json']['notnull']);
		$this->assertFalse($table['columns']['note']['notnull']);
		$this->assertSame(['launchpad_dash_vers_pk' => ['id']], $table['primary']);
		$this->assertSame(['launchpad_dvers_uuid_num' => ['dashboard_uuid', 'version_number']], $table['unique']);
		$this->assertSame(['launchpad_dvers_uuid_ts' => ['dashboard_uuid', 'created_at']], $table['indexes']);
	}//end testTheVersionTableNumbersSnapshotsPerDashboard()

	/**
	 * The feed cache holds one row per feed URL, with every fetch detail optional.
	 *
	 * @return void
	 */
	public function testTheFeedCacheHoldsOneRowPerFeedUrl(): void {
		$made = [];
		FeedCacheTableBuilder::create($this->schema([], $made));

		$table = $made['launchpad_feed_cache'];
		$this->assertSame(
			['id', 'feed_url', 'last_fetched_at', 'last_success_at', 'last_failure_reason', 'etag', 'last_modified', 'items_json'],
			array_keys($table['columns'])
		);
		$this->assertTrue($table['columns']['feed_url']['notnull']);
		$this->assertFalse($table['columns']['etag']['notnull']);
		$this->assertFalse($table['columns']['items_json']['notnull']);
		$this->assertSame(['unnamed' => ['id']], $table['primary']);
		$this->assertSame(['launchpad_feed_cache_url_uq' => ['feed_url']], $table['unique']);
	}//end testTheFeedCacheHoldsOneRowPerFeedUrl()

	/**
	 * Running a builder again over an existing table creates nothing.
	 *
	 * @return void
	 */
	public function testExistingTablesAreLeftAlone(): void {
		$made = [];
		$existing = ['launchpad_dashboard_locks', 'launchpad_dash_translations'];
		$schema = $this->schema($existing, $made);
		DashboardLockTableBuilder::create($schema);
		DashboardTranslationTableBuilder::create($schema);

		$this->assertSame([], $made);
	}//end testExistingTablesAreLeftAlone()
}//end class
