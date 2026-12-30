<?php

/**
 * Unit tests for the kiosk playlists migration.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Migration
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version002002Date20260614000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Version002002Date20260614000000.
 *
 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
 */
class Version002002Date20260614000000Test extends TestCase {

	/**
	 * Run the migration over a schema that has or lacks the playlists table.
	 *
	 * @param bool  $exists Whether the playlists table exists already.
	 * @param array $made   Receives the table as created.
	 *
	 * @return void
	 */
	private function migrate(bool $exists, array &$made): void {
		$table = $this->createMock(ITable::class);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, $type, array $options = []) use (&$made): IColumn {
				$made['columns'][$name] = [$type, $options];
				return $this->createMock(IColumn::class);
			}
		);
		$table->method('setPrimaryKey')->willReturnCallback(
			function (array $columns, $index = false) use (&$made, $table): ITable {
				$made['primary'] = [(string) $index => $columns];
				return $table;
			}
		);
		$table->method('addUniqueIndex')->willReturnCallback(
			function (array $columns, ?string $index = null) use (&$made, $table): ITable {
				$made['unique'][$index] = $columns;
				return $table;
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $columns, ?string $index = null) use (&$made, $table): ITable {
				$made['indexes'][$index] = $columns;
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_kiosk_playlists')->willReturn($exists);
		$schema->method('createTable')->willReturnCallback(
			function (string $name) use (&$made, $table): ITable {
				$made = ['name' => $name, 'columns' => [], 'primary' => null, 'unique' => [], 'indexes' => []];
				return $table;
			}
		);

		$result = (new Version002002Date20260614000000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn () => $schema,
			[]
		);
		$this->assertSame($schema, $result);
	}

	/**
	 * The playlist keeps its name, token, entries and refresh interval, with a five-minute default refresh.
	 *
	 * @return void
	 */
	public function testThePlaylistColumnsAndTheRefreshDefault(): void {
		$made = [];
		$this->migrate(exists: false, made: $made);

		$this->assertSame('launchpad_kiosk_playlists', $made['name']);
		$this->assertSame(
			['id', 'name', 'token', 'entries', 'refresh_seconds', 'created_by', 'created_at', 'revoked_at'],
			array_keys($made['columns'])
		);
		$this->assertSame(300, $made['columns']['refresh_seconds'][1]['default']);
		$this->assertSame(Types::TEXT, $made['columns']['entries'][0]);
		$this->assertFalse($made['columns']['revoked_at'][1]['notnull']);
		$this->assertNull($made['columns']['revoked_at'][1]['default']);
	}

	/**
	 * A token opens one playlist, and every identifier stays within the 30 characters Nextcloud accepts.
	 *
	 * @return void
	 */
	public function testTheTokenIsUniqueAndTheIdentifiersFitNextcloud(): void {
		$made = [];
		$this->migrate(exists: false, made: $made);

		$this->assertSame(['launchpad_kiosk_pk' => ['id']], $made['primary']);
		$this->assertSame(['launchpad_kiosk_token_unique' => ['token']], $made['unique']);
		$this->assertSame(['lp_kiosk_creator_revoked' => ['created_by', 'revoked_at']], $made['indexes']);

		$identifiers = [
			...array_keys($made['primary']),
			...array_keys($made['unique']),
			...array_keys($made['indexes']),
			$made['name'],
		];
		foreach ($identifiers as $identifier) {
			$this->assertLessThanOrEqual(30, strlen($identifier), $identifier);
		}
	}

	/**
	 * A rerun over an existing table creates nothing.
	 *
	 * @return void
	 */
	public function testARerunChangesNothing(): void {
		$made = [];
		$this->migrate(exists: true, made: $made);

		$this->assertSame([], $made);
	}
}
