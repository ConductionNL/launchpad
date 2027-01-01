<?php

/**
 * OrphanRowQueriesTest
 *
 * Unit tests for the OrphanRowQueries trait: counting and deleting the rows whose parent row is gone.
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

use OCA\LaunchPad\Db\OrphanRowQueries;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the left join on the parent table, the missing-parent filter and the delete by the found ids.
 */
#[CoversClass(OrphanRowQueries::class)]
class OrphanRowQueriesTest extends TestCase {

	/**
	 * The parent link the queries are built from: alias, parent table, parent alias, foreign key.
	 *
	 * @var array<int, string>
	 */
	private const LINK = ['p', 'launchpad_dashboards', 'd', 'dashboard_id'];

	/**
	 * A class using the trait over a connection, on the table `launchpad_placements`.
	 *
	 * @param IDBConnection $db The connection.
	 *
	 * @return object The class using the trait.
	 */
	private function user(IDBConnection $db): object {
		return new class($db) {
			use OrphanRowQueries;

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
				return 'launchpad_placements';
			}

			/**
			 * Count through the trait.
			 *
			 * @param array<int, string> $link The parent link.
			 *
			 * @return int The count.
			 */
			public function count(array $link): int {
				return $this->countOrphanRows(link: $link);
			}

			/**
			 * Delete through the trait.
			 *
			 * @param array<int, string> $link The parent link.
			 *
			 * @return int The number of rows deleted.
			 */
			public function purge(array $link): int {
				return $this->deleteOrphanRows(link: $link);
			}
		};
	}//end user()

	/**
	 * The count is the count of child ids whose parent id is null after a left join on the foreign key.
	 *
	 * @return void
	 */
	public function testCountOrphanRowsCountsChildrenWithoutAParent(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [['cnt' => '7']];

		$count = $this->user(db: $recorder->connection())->count(link: self::LINK);

		$this->assertSame(7, $count);
		$this->assertContains('qb1.from("launchpad_placements", "p")', $recorder->calls);
		$this->assertContains('qb1.leftJoin("p", "launchpad_dashboards", "d", "d.id = p.dashboard_id")', $recorder->calls);
		$this->assertContains('qb1.where("isNull(\"d.id\")")', $recorder->calls);
	}//end testCountOrphanRowsCountsChildrenWithoutAParent()

	/**
	 * Without rows the delete answers 0 and sends no delete statement.
	 *
	 * @return void
	 */
	public function testDeleteOrphanRowsDoesNothingWithoutOrphans(): void {
		$recorder = new QueryRecorder(test: $this);

		$deleted = $this->user(db: $recorder->connection())->purge(link: self::LINK);

		$this->assertSame(0, $deleted);
		$this->assertNotContains('qb2 new', $recorder->calls);
	}//end testDeleteOrphanRowsDoesNothingWithoutOrphans()

	/**
	 * The ids of the orphans are read first and then deleted from the child table in one statement.
	 *
	 * @return void
	 */
	public function testDeleteOrphanRowsDeletesTheFoundIds(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => '4'], ['id' => '9']];

		$deleted = $this->user(db: $recorder->connection())->purge(link: self::LINK);

		$this->assertSame(1, $deleted);
		$this->assertContains('qb1.select("p.id")', $recorder->calls);
		$this->assertContains('qb2.delete("launchpad_placements", null)', $recorder->calls);
		$this->assertContains('qb2.createNamedParameter([4,9], 101, null)', $recorder->calls);
	}//end testDeleteOrphanRowsDeletesTheFoundIds()
}//end class
