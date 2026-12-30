<?php

/**
 * Unit tests for the step that shortens the kiosk playlists index name and
 * renames the placements' acknowledgement content version column: the index
 * is swapped only when needed, and a failed rename warns instead of breaking
 * the upgrade.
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

use OCA\LaunchPad\Migration\Version002008Date20260803000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The kiosk index swap and the guarded column rename.
 */
#[CoversClass(Version002008Date20260803000000::class)]
class Version002008Date20260803000000Test extends TestCase {

	/**
	 * The step over doubles.
	 *
	 * @param IDBConnection|null $connection The connection, a plain double when null.
	 *
	 * @return Version002008Date20260803000000
	 */
	private function step(?IDBConnection $connection=null): Version002008Date20260803000000 {
		return new Version002008Date20260803000000(
			connection: ($connection ?? $this->createMock(type: IDBConnection::class)),
			config: $this->createMock(type: IConfig::class)
		);
	}//end step()

	/**
	 * Run changeSchema over a schema with (or without) the playlists table.
	 *
	 * @param bool               $hasTable Whether the playlists table exists.
	 * @param array<int, string> $indexes  The indexes the table already has.
	 * @param array<string, mixed> $calls  Receives the dropped and added indexes.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null} The schema and the answer.
	 */
	private function migrate(bool $hasTable, array $indexes, array &$calls): array {
		$table = $this->createMock(type: ITable::class);
		$table->method('hasIndex')->willReturnCallback(
			static fn (string $name): bool => in_array(needle: $name, haystack: $indexes, strict: true)
		);
		$table->method('dropIndex')->willReturnCallback(
			function (string $name) use (&$calls, $table): ITable {
				$calls['dropped'][] = $name;
				return $table;
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, string $name) use (&$calls, $table): ITable {
				$calls['added'][] = [$cols, $name];
				return $table;
			}
		);

		$schema = $this->createMock(type: ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => $hasTable && $name === 'launchpad_kiosk_playlists'
		);
		$schema->method('getTable')->willReturn($table);

		$answer = $this->step()->changeSchema($this->createMock(type: IOutput::class), static fn (): ISchemaWrapper => $schema, []);

		return [$schema, $answer];
	}//end migrate()

	/**
	 * The over-long index is dropped and the short one added on creator and revocation.
	 *
	 * @return void
	 */
	public function testTheLongIndexIsSwappedForTheShortOne(): void {
		$calls = [];
		[$schema, $answer] = $this->migrate(hasTable: true, indexes: ['launchpad_kiosk_creator_revoked'], calls: $calls);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertSame(expected: ['launchpad_kiosk_creator_revoked'], actual: $calls['dropped']);
		$this->assertSame(expected: [[['created_by', 'revoked_at'], 'lp_kiosk_creator_revoked']], actual: $calls['added']);
	}//end testTheLongIndexIsSwappedForTheShortOne()

	/**
	 * A table without either index only gets the short one.
	 *
	 * @return void
	 */
	public function testAMissingShortIndexIsAdded(): void {
		$calls = [];
		[$schema, $answer] = $this->migrate(hasTable: true, indexes: [], calls: $calls);

		$this->assertSame(expected: $schema, actual: $answer);
		$this->assertArrayNotHasKey(key: 'dropped', array: $calls);
		$this->assertSame(expected: [[['created_by', 'revoked_at'], 'lp_kiosk_creator_revoked']], actual: $calls['added']);
	}//end testAMissingShortIndexIsAdded()

	/**
	 * Run again, or without the table, the step changes nothing and answers null.
	 *
	 * @return void
	 */
	public function testNothingToChangeAnswersNull(): void {
		$calls = [];
		[, $again]  = $this->migrate(hasTable: true, indexes: ['lp_kiosk_creator_revoked'], calls: $calls);
		[, $absent] = $this->migrate(hasTable: false, indexes: [], calls: $calls);

		$this->assertNull(actual: $again);
		$this->assertNull(actual: $absent);
		$this->assertSame(expected: [], actual: $calls);
	}//end testNothingToChangeAnswersNull()

	/**
	 * A rename that cannot read the schema warns and lets the upgrade go on.
	 *
	 * @return void
	 */
	public function testAFailedRenameOnlyWarns(): void {
		$connection = $this->createMock(type: IDBConnection::class);
		$connection->method('createSchema')->willThrowException(new RuntimeException('no schema'));
		$connection->expects($this->never())->method('executeStatement');

		$output = $this->createMock(type: IOutput::class);
		$output->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'could not rename acknowledgement_content_version (no schema)')
		);

		$this->step(connection: $connection)->postSchemaChange($output, static fn (): null => null, []);
	}//end testAFailedRenameOnlyWarns()
}//end class
