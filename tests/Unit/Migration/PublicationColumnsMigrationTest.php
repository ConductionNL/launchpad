<?php

/**
 * Version001011Date20260502130000 test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Migration
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboards/spec.md
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version001011Date20260502130000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

class PublicationColumnsMigrationTest extends TestCase {

	/** @var array<string, array{0: string, 1: array}> */
	private array $columns = [];

	/** @var array<string, array> */
	private array $indexes = [];

	/**
	 * A table double that records the columns and indexes the migration adds.
	 *
	 * @return ITable
	 */
	private function table(): ITable {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturnCallback(fn (string $name): bool => isset($this->columns[$name]));
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options = []) use ($table) {
				$this->columns[$name] = [$type, $options];
				return $this->createMock(IColumn::class);
			}
		);
		$table->method('hasIndex')->willReturnCallback(fn (string $name): bool => isset($this->indexes[$name]));
		$table->method('addIndex')->willReturnCallback(
			function (array $columns, string $name) use ($table) {
				$this->indexes[$name] = $columns;
				return $table;
			}
		);

		return $table;
	}

	/**
	 * Run the migration against a schema holding the dashboards table.
	 *
	 * @param ITable $table The table double.
	 *
	 * @return void
	 */
	private function migrate(ITable $table): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('launchpad_dashboards')->willReturn(true);
		$schema->method('getTable')->with('launchpad_dashboards')->willReturn($table);

		(new Version001011Date20260502130000())->changeSchema($this->createMock(IOutput::class), fn () => $schema, []);
	}

	public function testExistingDashboardsDefaultToPublishedThroughTheColumnDefault(): void {
		$table = $this->table();
		$this->migrate(table: $table);

		[$type, $options] = $this->columns['publication_status'];
		$this->assertSame(Types::STRING, $type);
		$this->assertTrue($options['notnull'], 'every existing row reads a value');
		$this->assertSame('published', $options['default'], 'the default publishes every existing row without an UPDATE');
		$this->assertSame(['user_id', 'publication_status'], $this->indexes['launchpad_dash_user_pub']);
	}

	public function testThePublicationTimestampsAreNullable(): void {
		$table = $this->table();
		$this->migrate(table: $table);

		foreach (['publish_at', 'published_at'] as $name) {
			$this->assertSame(Types::DATETIME, $this->columns[$name][0], $name);
			$this->assertFalse($this->columns[$name][1]['notnull'], $name);
		}
	}

	public function testRunningTheMigrationTwiceAddsNothingTwice(): void {
		$table = $this->table();
		$this->migrate(table: $table);
		$first = $this->columns;
		$this->migrate(table: $table);

		$this->assertSame($first, $this->columns);
		$this->assertCount(1, $this->indexes);
	}
}
