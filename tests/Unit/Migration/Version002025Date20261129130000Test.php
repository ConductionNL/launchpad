<?php

/**
 * Version002025Date20261129130000Test
 *
 * The transition column is added once, defaulting to fade, and a missing
 * table or an existing column changes nothing.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Migration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version002025Date20261129130000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the transition column migration.
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
 */
class Version002025Date20261129130000Test extends TestCase {

	/**
	 * Run the migration over a schema with or without the table and column.
	 *
	 * @param bool  $hasTable  Whether the playlists table exists.
	 * @param bool  $hasColumn Whether the column exists already.
	 * @param array $added     Receives the addColumn arguments.
	 *
	 * @return ISchemaWrapper|null
	 */
	private function migrate(bool $hasTable, bool $hasColumn, array &$added): ?ISchemaWrapper {
		$table = $this->createMock(originalClassName: ITable::class);
		$table->method('hasColumn')->with('transition')->willReturn($hasColumn);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$added) {
				$added[] = [$name, $type, $options['default'], $options['notnull'], $options['length']];
				return $this->createMock(originalClassName: IColumn::class);
			}
		);

		$schema = $this->createMock(originalClassName: ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_kiosk_playlists')->willReturn($hasTable);
		$schema->method('getTable')->willReturn($table);

		return (new Version002025Date20261129130000())->changeSchema(
			$this->createMock(originalClassName: IOutput::class),
			static fn () => $schema,
			[]
		);
	}

	/**
	 * The column is added as a required string defaulting to fade.
	 *
	 * @return void
	 */
	public function testTheColumnIsAddedWithTheFadeDefault(): void {
		$added = [];
		$this->assertNotNull(actual: $this->migrate(hasTable: true, hasColumn: false, added: $added));
		$this->assertSame(expected: [['transition', 'string', 'fade', true, 16]], actual: $added);
	}

	/**
	 * A second run and a missing table change nothing.
	 *
	 * @return void
	 */
	public function testNothingElseIsTouched(): void {
		$added = [];
		$this->assertNull(actual: $this->migrate(hasTable: true, hasColumn: true, added: $added));
		$this->assertNull(actual: $this->migrate(hasTable: false, hasColumn: false, added: $added));
		$this->assertSame(expected: [], actual: $added);
	}
}//end class
