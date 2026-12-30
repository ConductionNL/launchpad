<?php

/**
 * FeedTokenTableBuilderTest
 *
 * The feed-tokens table holds one token row per user, with an index for the
 * public lookup by token, and is created once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-view-analytics/spec.md
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\FeedTokenTableBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FeedTokenTableBuilder.
 */
#[CoversNothing]
class FeedTokenTableBuilderTest extends TestCase {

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
				$made[$name]['columns'][$column] = ['notnull' => ($options['notnull'] ?? true), 'length' => ($options['length'] ?? null)];
				return $this->createMock(IColumn::class);
			});
			$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use (&$made, $name, $table): ITable {
				$made[$name]['primary'] = $columns;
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
	 * The table holds one token per user, a lookup index on the token, and nullable usage and revoke times.
	 *
	 * @return void
	 */
	public function testTheTableHoldsOneTokenPerUserWithATokenLookupIndex(): void {
		$made = [];
		FeedTokenTableBuilder::create($this->schema([], $made));

		$this->assertSame(['launchpad_feed_tokens'], array_keys($made));
		$table = $made['launchpad_feed_tokens'];
		$this->assertSame(['id', 'user_id', 'token', 'created_at', 'last_used_at', 'revoked_at'], array_keys($table['columns']));
		$this->assertSame(['id'], $table['primary']);
		$this->assertSame(['launchpad_feed_tok_user_uq' => ['user_id']], $table['unique']);
		$this->assertSame(['launchpad_feed_tok_tok_idx' => ['token']], $table['indexes']);
		$this->assertSame(64, $table['columns']['user_id']['length']);
		$this->assertSame(64, $table['columns']['token']['length']);
		$this->assertTrue($table['columns']['created_at']['notnull']);
		$this->assertFalse($table['columns']['last_used_at']['notnull']);
		$this->assertFalse($table['columns']['revoked_at']['notnull']);
	}//end testTheTableHoldsOneTokenPerUserWithATokenLookupIndex()

	/**
	 * Running again over an existing table creates nothing.
	 *
	 * @return void
	 */
	public function testRunningAgainOverTheExistingTableCreatesNothing(): void {
		$made = [];
		FeedTokenTableBuilder::create($this->schema(['launchpad_feed_tokens'], $made));

		$this->assertSame([], $made);
	}//end testRunningAgainOverTheExistingTableCreatesNothing()
}//end class
