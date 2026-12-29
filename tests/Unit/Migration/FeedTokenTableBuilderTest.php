<?php

/**
 * FeedTokenTableBuilderTest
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

use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCA\LaunchPad\Migration\FeedTokenTableBuilder;
use OCP\DB\ISchemaWrapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The feed-tokens table gets its six columns and its three indexes.
 */
#[CoversClass(FeedTokenTableBuilder::class)]
class FeedTokenTableBuilderTest extends TestCase {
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
				$columns[$name] = [$type, $options];
				return $this->createMock(type: IColumn::class);
			}
		);
		$table->expects($this->once())->method('setPrimaryKey')->with(['id'])->willReturnSelf();
		$table->expects($this->once())->method('addUniqueIndex')
			->with(['user_id'], 'launchpad_feed_tok_user_uq')->willReturnSelf();
		$table->expects($this->once())->method('addIndex')
			->with(['token'], 'launchpad_feed_tok_tok_idx')->willReturnSelf();

		$schema = $this->createMock(type: ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_feed_tokens')->willReturn(false);
		$schema->expects($this->once())->method('createTable')
			->with('launchpad_feed_tokens')->willReturn($table);

		FeedTokenTableBuilder::create($schema);

		$this->assertSame(
			expected: ['id', 'user_id', 'token', 'created_at', 'last_used_at', 'revoked_at'],
			actual: array_keys($columns)
		);
		$this->assertTrue(condition: $columns['id'][1]['autoincrement']);
		$this->assertSame(expected: 64, actual: $columns['token'][1]['length']);
		$this->assertTrue(condition: $columns['user_id'][1]['notnull']);
		$this->assertTrue(condition: $columns['created_at'][1]['notnull']);
		$this->assertFalse(condition: $columns['last_used_at'][1]['notnull']);
		$this->assertFalse(condition: $columns['revoked_at'][1]['notnull']);
	}//end testCreateBuildsColumnsAndIndexes()

	/**
	 * An existing table is left alone.
	 *
	 * @return void
	 */
	public function testCreateSkipsAnExistingTable(): void {
		$schema = $this->createMock(type: ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_feed_tokens')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		FeedTokenTableBuilder::create($schema);
	}//end testCreateSkipsAnExistingTable()
}//end class
