<?php

/**
 * ColumnMatchQueriesTest
 *
 * Unit tests for the ColumnMatchQueries trait: the equality-match delete, update and count it composes.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboards/spec.md
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\ColumnMatchQueries;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the first where and the and-where chain, the integer parameter type, the update set list and the count fallback.
 */
#[CoversClass(ColumnMatchQueries::class)]
class ColumnMatchQueriesTest extends TestCase {

	/**
	 * A class using the trait over a connection, on the table `launchpad_things`.
	 *
	 * @param IDBConnection $db The connection.
	 *
	 * @return object The class using the trait.
	 */
	private function user(IDBConnection $db): object {
		return new class($db) {
			use ColumnMatchQueries;

			/**
			 * Constructor.
			 *
			 * @param IDBConnection $db The connection.
			 */
			public function __construct(private readonly IDBConnection $db) {
			}

			/**
			 * The table the rows live in.
			 *
			 * @return string The table.
			 */
			public function getTableName(): string {
				return 'launchpad_things';
			}

			/**
			 * Count through the trait.
			 *
			 * @param array<string, mixed> $match The columns to match.
			 *
			 * @return int The count.
			 */
			public function count(array $match): int {
				return $this->countWhere(match: $match);
			}

			/**
			 * Compose an update through the trait.
			 *
			 * @param array<string, mixed> $set   The columns to set.
			 * @param array<string, mixed> $match The columns to match.
			 *
			 * @return void
			 */
			public function update(array $set, array $match): void {
				$this->updateWhere(set: $set, match: $match);
			}

			/**
			 * Compose a delete through the trait.
			 *
			 * @param array<string, mixed> $match The columns to match.
			 *
			 * @return void
			 */
			public function delete(array $match): void {
				$this->deleteWhere(match: $match);
			}

			/**
			 * The timestamp the trait stamps rows with.
			 *
			 * @return string The timestamp.
			 */
			public function stamp(): string {
				return $this->now();
			}
		};
	}//end user()

	/**
	 * The first column goes into where, the next into andWhere, and an integer is bound as an integer.
	 *
	 * @return void
	 */
	public function testCountWhereChainsTheMatchedColumns(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [['cnt' => '3']];

		$count = $this->user(db: $recorder->connection())->count(match: ['user_id' => 'alice', 'version' => 2]);

		$this->assertSame(3, $count);
		$this->assertContains('qb1.from("launchpad_things", null)', $recorder->calls);
		$this->assertContains('qb1.where("eq(\"user_id\", \":p1\", null)")', $recorder->calls);
		$this->assertContains('qb1.andWhere("eq(\"version\", \":p2\", null)")', $recorder->calls);
		$this->assertContains('qb1.createNamedParameter(2, 1, null)', $recorder->calls);
	}//end testCountWhereChainsTheMatchedColumns()

	/**
	 * A count query that returns no row, or a row without the count, is 0.
	 *
	 * @return void
	 */
	public function testCountWhereIsZeroWithoutARow(): void {
		$none = new QueryRecorder(test: $this);
		$this->assertSame(0, $this->user(db: $none->connection())->count(match: ['user_id' => 'alice']));

		$noCount = new QueryRecorder(test: $this);
		$noCount->rows = [['other' => '5']];
		$this->assertSame(0, $this->user(db: $noCount->connection())->count(match: ['user_id' => 'alice']));
	}//end testCountWhereIsZeroWithoutARow()

	/**
	 * An update sets every column of the set list and is limited by the match.
	 *
	 * @return void
	 */
	public function testUpdateWhereSetsEachColumnAndMatches(): void {
		$recorder = new QueryRecorder(test: $this);

		$this->user(db: $recorder->connection())->update(set: ['title' => 'New', 'position' => 4], match: ['id' => 9]);

		$this->assertContains('qb1.update("launchpad_things", null)', $recorder->calls);
		$this->assertContains('qb1.createNamedParameter(4, 1, null)', $recorder->calls);
		$this->assertCount(2, array_filter($recorder->calls, static fn (string $call): bool => str_starts_with($call, 'qb1.set(')));
		$this->assertCount(1, array_filter($recorder->calls, static fn (string $call): bool => str_starts_with($call, 'qb1.where(')));
	}//end testUpdateWhereSetsEachColumnAndMatches()

	/**
	 * A delete is on the table and limited by the match.
	 *
	 * @return void
	 */
	public function testDeleteWhereMatchesTheColumns(): void {
		$recorder = new QueryRecorder(test: $this);

		$this->user(db: $recorder->connection())->delete(match: ['dashboard_id' => 12]);

		$this->assertContains('qb1.delete("launchpad_things", null)', $recorder->calls);
		$this->assertContains('qb1.where("eq(\"dashboard_id\", \":p1\", null)")', $recorder->calls);
	}//end testDeleteWhereMatchesTheColumns()

	/**
	 * The timestamp is a database-format date and time.
	 *
	 * @return void
	 */
	public function testNowIsADatabaseTimestamp(): void {
		$recorder = new QueryRecorder(test: $this);

		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $this->user(db: $recorder->connection())->stamp());
	}//end testNowIsADatabaseTimestamp()
}//end class
