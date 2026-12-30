<?php

/**
 * Unit tests for Version002008Date20260803000000: the over-long kiosk playlist
 * index is replaced by the short one, and the over-long placement column is
 * renamed in place (or its leftover dropped), each only when it is still there.
 *
 * @category Test
 * @package  Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use Doctrine\DBAL\Schema\Schema;
use OCA\LaunchPad\Migration\Version002008Date20260803000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The index swap and the guarded column rename (the rename statements themselves need Doctrine's table class, which the standalone stubs do not carry).
 */
#[CoversClass(Version002008Date20260803000000::class)]
class Version002008Date20260803000000Test extends TestCase {

	/**
	 * Run changeSchema over a schema with (or without) the kiosk playlists table.
	 *
	 * @param bool               $hasTable Whether the playlists table exists.
	 * @param array<int, string> $indexes  The indexes the table has.
	 * @param array<int, string> $calls    Receives what was dropped and added.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null} The schema and the answer.
	 */
	private function swapIndex(bool $hasTable, array $indexes, array &$calls): array {
		$table = $this->createMock(ITable::class);
		$table->method('hasIndex')->willReturnCallback(
			static fn (string $name): bool => in_array($name, $indexes, true)
		);
		$table->method('dropIndex')->willReturnCallback(
			function (string $name) use (&$calls, $table): ITable {
				$calls[] = 'drop '.$name;
				return $table;
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $columns, string $name) use (&$calls, $table): ITable {
				$calls[] = 'add '.$name.' on '.implode(',', $columns);
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => $hasTable && $name === 'launchpad_kiosk_playlists'
		);
		$schema->method('getTable')->willReturn($table);

		$step   = new Version002008Date20260803000000(connection: $this->createMock(IDBConnection::class), config: $this->createMock(IConfig::class));
		$answer = $step->changeSchema($this->createMock(IOutput::class), static fn (): ISchemaWrapper => $schema, []);

		return [$schema, $answer];
	}//end swapIndex()

	/**
	 * Run postSchemaChange over a database that has (or lacks) the placements table.
	 *
	 * @param bool                $hasTable   Whether the placements table exists.
	 * @param array<int, string>  $statements Receives the statements executed.
	 * @param array<int, string>  $messages   Receives the output lines, each prefixed with its level.
	 * @param \Throwable|null     $failure    What the schema read throws, if anything.
	 *
	 * @return void
	 */
	private function rename(bool $hasTable, array &$statements, array &$messages, ?\Throwable $failure=null): void {
		$doctrine = new class($hasTable) extends Schema {

			/**
			 * @param bool $hasTable Whether the placements table exists.
			 */
			public function __construct(private readonly bool $hasTable) {
			}

			/**
			 * Whether the table exists.
			 *
			 * @param mixed $name The table name.
			 *
			 * @return bool
			 */
			public function hasTable($name): bool {
				return $this->hasTable;
			}
		};

		$connection = $this->createMock(IDBConnection::class);
		if ($failure !== null) {
			$connection->method('createSchema')->willThrowException($failure);
		} else {
			$connection->method('createSchema')->willReturn($doctrine);
		}

		$connection->method('executeStatement')->willReturnCallback(
			function (string $sql) use (&$statements): int {
				$statements[] = $sql;
				return 0;
			}
		);

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('oc_');

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $line) use (&$messages): void {
				$messages[] = 'info: '.$line;
			}
		);
		$output->method('warning')->willReturnCallback(
			function (string $line) use (&$messages): void {
				$messages[] = 'warning: '.$line;
			}
		);

		(new Version002008Date20260803000000(connection: $connection, config: $config))->postSchemaChange($output, static fn (): null => null, []);
	}//end rename()

	/**
	 * The long index is dropped and the short one added on the creator and revoked columns.
	 *
	 * @return void
	 */
	public function testTheLongIndexIsReplacedByTheShortOne(): void {
		$calls = [];
		[$schema, $answer] = $this->swapIndex(hasTable: true, indexes: ['launchpad_kiosk_creator_revoked'], calls: $calls);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(
			expected: ['drop launchpad_kiosk_creator_revoked', 'add lp_kiosk_creator_revoked on created_by,revoked_at'],
			actual: $calls
		);
	}//end testTheLongIndexIsReplacedByTheShortOne()

	/**
	 * A table that has neither index gets the short one only.
	 *
	 * @return void
	 */
	public function testAMissingShortIndexIsAddedWithoutADrop(): void {
		$calls = [];
		[, $answer] = $this->swapIndex(hasTable: true, indexes: [], calls: $calls);

		$this->assertNotNull($answer);
		$this->assertSame(expected: ['add lp_kiosk_creator_revoked on created_by,revoked_at'], actual: $calls);
	}//end testAMissingShortIndexIsAddedWithoutADrop()

	/**
	 * Run again, or without the table, the index step answers null and touches nothing.
	 *
	 * @return void
	 */
	public function testTheIndexStepChangesNothingTwiceOrWithoutTheTable(): void {
		$calls = [];
		[, $again] = $this->swapIndex(hasTable: true, indexes: ['lp_kiosk_creator_revoked'], calls: $calls);
		[, $absent] = $this->swapIndex(hasTable: false, indexes: [], calls: $calls);

		$this->assertNull($again);
		$this->assertNull($absent);
		$this->assertSame(expected: [], actual: $calls);
	}//end testTheIndexStepChangesNothingTwiceOrWithoutTheTable()

	/**
	 * Without the placements table, nothing is executed or reported.
	 *
	 * @return void
	 */
	public function testNothingIsRenamedWithoutThePlacementsTable(): void {
		$statements = [];
		$messages   = [];
		$this->rename(hasTable: false, statements: $statements, messages: $messages);

		$this->assertSame(expected: [], actual: $statements);
		$this->assertSame(expected: [], actual: $messages);
	}//end testNothingIsRenamedWithoutThePlacementsTable()

	/**
	 * A failing database is reported as a warning and does not stop the upgrade.
	 *
	 * @return void
	 */
	public function testAFailureIsAWarningNotAnException(): void {
		$statements = [];
		$messages   = [];
		$this->rename(hasTable: true, statements: $statements, messages: $messages, failure: new \RuntimeException('no access'));

		$this->assertSame(expected: [], actual: $statements);
		$this->assertCount(1, $messages);
		$this->assertStringStartsWith('warning: launchpad: could not rename acknowledgement_content_version (no access)', $messages[0]);
	}//end testAFailureIsAWarningNotAnException()
}//end class
