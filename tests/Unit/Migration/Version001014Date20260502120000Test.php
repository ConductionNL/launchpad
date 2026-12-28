<?php

/**
 * Unit tests for the dashboard reactions migration.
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

use OCA\LaunchPad\Migration\Version001014Date20260502120000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Version001014Date20260502120000.
 *
 * @spec openspec/specs/dashboard-reactions/spec.md
 */
class Version001014Date20260502120000Test extends TestCase {

	/**
	 * Run the migration over a schema that has or lacks the tables and the toggle column.
	 *
	 * @param list<string> $existing      Tables that exist already.
	 * @param bool         $hasToggle     Whether the dashboards table already has the toggle column.
	 * @param array        $made          Receives the reactions table as created.
	 * @param array        $toggleColumns Receives the addColumn arguments on the dashboards table.
	 *
	 * @return void
	 */
	private function migrate(array $existing, bool $hasToggle, array &$made, array &$toggleColumns): void {
		$reactions = $this->createMock(ITable::class);
		$reactions->method('addColumn')->willReturnCallback(
			function (string $name, $type, array $options = []) use (&$made): IColumn {
				$made['columns'][$name] = [$type, $options];
				return $this->createMock(IColumn::class);
			}
		);
		$reactions->method('setPrimaryKey')->willReturnCallback(
			function (array $columns, $index = false) use (&$made, $reactions): ITable {
				$made['primary'] = [(string) $index => $columns];
				return $reactions;
			}
		);
		$reactions->method('addUniqueIndex')->willReturnCallback(
			function (array $columns, ?string $index = null) use (&$made, $reactions): ITable {
				$made['unique'][$index] = $columns;
				return $reactions;
			}
		);
		$reactions->method('addIndex')->willReturnCallback(
			function (array $columns, ?string $index = null) use (&$made, $reactions): ITable {
				$made['indexes'][$index] = $columns;
				return $reactions;
			}
		);

		$dashboards = $this->createMock(ITable::class);
		$dashboards->method('hasColumn')->with('reactions_enabled')->willReturn($hasToggle);
		$dashboards->method('addColumn')->willReturnCallback(
			function (string $name, $type, array $options = []) use (&$toggleColumns): IColumn {
				$toggleColumns[] = [$name, $type, $options];
				return $this->createMock(IColumn::class);
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(
			function (string $name) use (&$made, $reactions): ITable {
				$made = ['name' => $name, 'columns' => [], 'primary' => null, 'unique' => [], 'indexes' => []];
				return $reactions;
			}
		);
		$schema->method('getTable')->with('launchpad_dashboards')->willReturn($dashboards);

		$result = (new Version001014Date20260502120000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn () => $schema,
			[]
		);
		$this->assertSame($schema, $result);
	}

	/**
	 * A reaction is one emoji by one user on one dashboard, so repeating it changes nothing.
	 *
	 * @return void
	 */
	public function testAReactionIsUniquePerDashboardUserAndEmoji(): void {
		$made = [];
		$toggle = [];
		$this->migrate(existing: [], hasToggle: false, made: $made, toggleColumns: $toggle);

		$this->assertSame('launchpad_dash_reactions', $made['name']);
		$this->assertSame(['id', 'dashboard_uuid', 'user_id', 'emoji', 'reacted_at'], array_keys($made['columns']));
		$this->assertSame(['launchpad_react_pk' => ['id']], $made['primary']);
		$this->assertSame(['launchpad_react_user_emoji' => ['dashboard_uuid', 'user_id', 'emoji']], $made['unique']);
		$this->assertSame(
			['launchpad_react_uuid' => ['dashboard_uuid'], 'launchpad_react_emoji' => ['emoji']],
			$made['indexes']
		);
	}

	/**
	 * The dashboards table gets a nullable toggle column when the dashboards table exists and lacks it.
	 *
	 * @return void
	 */
	public function testTheToggleColumnIsAddedToExistingDashboards(): void {
		$made = [];
		$toggle = [];
		$this->migrate(existing: ['launchpad_dashboards'], hasToggle: false, made: $made, toggleColumns: $toggle);

		$this->assertSame([['reactions_enabled', Types::SMALLINT, ['notnull' => false]]], $toggle);
	}

	/**
	 * A rerun neither recreates the reactions table nor adds the toggle column twice.
	 *
	 * @return void
	 */
	public function testARerunChangesNothing(): void {
		$made = [];
		$toggle = [];
		$this->migrate(existing: ['launchpad_dash_reactions', 'launchpad_dashboards'], hasToggle: true, made: $made, toggleColumns: $toggle);

		$this->assertSame([], $made);
		$this->assertSame([], $toggle);
	}

	/**
	 * Without a dashboards table no toggle column is added.
	 *
	 * @return void
	 */
	public function testNoToggleColumnWithoutTheDashboardsTable(): void {
		$made = [];
		$toggle = [];
		$this->migrate(existing: [], hasToggle: false, made: $made, toggleColumns: $toggle);

		$this->assertSame([], $toggle);
	}
}
