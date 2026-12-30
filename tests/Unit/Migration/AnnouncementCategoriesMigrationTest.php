<?php

/**
 * AnnouncementCategoriesMigrationTest
 *
 * The announcements table gets a nullable categories column, and every existing
 * single category is copied into it as a one-name JSON list, once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version002030Date20261219190000;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Version002030Date20261219190000.
 */
class AnnouncementCategoriesMigrationTest extends TestCase {

	/**
	 * Run the schema step against a schema.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return ISchemaWrapper|null What the step answered.
	 */
	private function migrate(ISchemaWrapper $schema): ?ISchemaWrapper {
		return (new Version002030Date20261219190000($this->createMock(IDBConnection::class)))->changeSchema(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);
	}//end migrate()

	/**
	 * A table without the column gets it, nullable with a null default, and the schema is answered.
	 *
	 * @return void
	 */
	public function testTheCategoriesColumnIsAddedNullable(): void {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->with('categories')->willReturn(false);
		$table->expects($this->once())->method('addColumn')->with(
			'categories',
			$this->anything(),
			$this->callback(static fn (array $options): bool => $options['notnull'] === false && $options['default'] === null)
		)->willReturn($this->createMock(IColumn::class));
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_announcements')->willReturn(true);
		$schema->method('getTable')->with('launchpad_announcements')->willReturn($table);

		$this->assertSame($schema, $this->migrate($schema));
	}//end testTheCategoriesColumnIsAddedNullable()

	/**
	 * Without the table, or when the column exists, the step changes nothing and answers null.
	 *
	 * @return void
	 */
	public function testNothingChangesWithoutTheTableOrWhenTheColumnExists(): void {
		$bare = $this->createMock(ISchemaWrapper::class);
		$bare->method('hasTable')->willReturn(false);
		$this->assertNull($this->migrate($bare));

		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->with('categories')->willReturn(true);
		$table->expects($this->never())->method('addColumn');
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);
		$this->assertNull($this->migrate($schema));
	}//end testNothingChangesWithoutTheTableOrWhenTheColumnExists()

	/**
	 * Each distinct category without a list is copied into one, and an empty name is skipped.
	 *
	 * @return void
	 */
	public function testEachExistingCategoryBecomesAOneNameList(): void {
		$rows = [['category' => 'News'], ['category' => ''], ['category' => 'Events']];
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnCallback(static function () use (&$rows) {
			return array_shift($rows) ?? false;
		});
		$result->expects($this->once())->method('closeCursor');

		$expr = $this->createMock(IExpressionBuilder::class);
		$select = $this->createMock(IQueryBuilder::class);
		$select->method('expr')->willReturn($expr);
		$select->method('selectDistinct')->with('category')->willReturnSelf();
		$select->method('from')->with('launchpad_announcements')->willReturnSelf();
		$select->method('where')->willReturnSelf();
		$select->method('andWhere')->willReturnSelf();
		$select->method('executeQuery')->willReturn($result);

		$stored = [];
		$updates = [];
		$updateFactory = function () use (&$stored, &$updates, $expr): IQueryBuilder {
			$update = $this->createMock(IQueryBuilder::class);
			$update->method('expr')->willReturn($expr);
			$update->method('createNamedParameter')->willReturnCallback(static fn (mixed $value) => $value);
			$update->method('update')->with('launchpad_announcements')->willReturnSelf();
			$update->method('set')->willReturnCallback(function (string $column, mixed $value) use (&$stored, $update) {
				$stored[] = [$column, $value];
				return $update;
			});
			$update->method('where')->willReturnSelf();
			$update->method('andWhere')->willReturnSelf();
			$update->method('executeStatement')->willReturnCallback(static function () use (&$updates): int {
				$updates[] = true;
				return 1;
			});
			return $update;
		};

		$builders = [$select];
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(static function () use (&$builders, $updateFactory) {
			return array_shift($builders) ?? $updateFactory();
		});

		(new Version002030Date20261219190000($db))->postSchemaChange(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => throw new \LogicException('not used'),
			[]
		);

		$this->assertSame([['categories', '["News"]'], ['categories', '["Events"]']], $stored);
		$this->assertCount(2, $updates);
	}//end testEachExistingCategoryBecomesAOneNameList()
}//end class
