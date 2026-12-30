<?php

/**
 * TableBuilderMigrationsTest
 *
 * Each migration step that only delegates to a table builder creates exactly
 * its table with a primary key and columns, and does nothing when it exists.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use Closure;
use OCA\LaunchPad\Migration\Version001015Date20260502130000;
use OCA\LaunchPad\Migration\Version001016Date20260502130000;
use OCA\LaunchPad\Migration\Version001017Date20260502130000;
use OCA\LaunchPad\Migration\Version001019Date20260502130000;
use OCA\LaunchPad\Migration\Version001020Date20260502130000;
use OCA\LaunchPad\Migration\Version001021Date20260502130000;
use OCA\LaunchPad\Migration\Version001023Date20260502130000;
use OCA\LaunchPad\Migration\Version002007Date20260724000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the builder-delegating migration steps.
 */
class TableBuilderMigrationsTest extends TestCase {

	/**
	 * The migrations and the tables each one creates.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: list<string>}>
	 */
	public static function migrations(): array {
		return [
			'dashboard versions' => [Version001015Date20260502130000::class, ['launchpad_dash_versions']],
			'metadata tables' => [Version001016Date20260502130000::class, ['launchpad_meta_fields', 'launchpad_meta_values']],
			'dashboard translations' => [Version001017Date20260502130000::class, ['launchpad_dash_translations']],
			'dashboard views' => [Version001019Date20260502130000::class, ['launchpad_dashboard_views']],
			'feed tokens' => [Version001020Date20260502130000::class, ['launchpad_feed_tokens']],
			'dashboard locks' => [Version001021Date20260502130000::class, ['launchpad_dashboard_locks']],
			'feed cache' => [Version001023Date20260502130000::class, ['launchpad_feed_cache']],
			'tile clicks' => [Version002007Date20260724000000::class, ['launchpad_tile_clicks']],
		];
	}//end migrations()

	/**
	 * A schema double recording tables created, with their columns and primary key.
	 *
	 * @param list<string>                         $existing Tables that already exist.
	 * @param array<string, array<string, mixed>> $made     Filled per table.
	 *
	 * @return ISchemaWrapper
	 */
	private function schema(array $existing, array &$made): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(function (string $name) use (&$made): ITable {
			$made[$name] = ['columns' => [], 'primary' => null];
			$table = $this->createMock(ITable::class);
			$table->method('addColumn')->willReturnCallback(function (string $column) use (&$made, $name): IColumn {
				$made[$name]['columns'][] = $column;
				return $this->createMock(IColumn::class);
			});
			$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use (&$made, $name, $table): ITable {
				$made[$name]['primary'] = $columns;
				return $table;
			});
			$table->method('addIndex')->willReturn($table);
			$table->method('addUniqueIndex')->willReturn($table);
			return $table;
		});

		return $schema;
	}//end schema()

	/**
	 * Runs a step over a schema.
	 *
	 * @param SimpleMigrationStep $step   The step.
	 * @param ISchemaWrapper      $schema The schema double.
	 *
	 * @return ISchemaWrapper|null What the step returns.
	 */
	private function migrate(SimpleMigrationStep $step, ISchemaWrapper $schema): ?ISchemaWrapper {
		return $step->changeSchema(
			$this->createMock(IOutput::class),
			Closure::fromCallable(static fn () => $schema),
			[]
		);
	}//end migrate()

	/**
	 * The step creates its tables, each with an id primary key and columns, and returns the schema.
	 *
	 * @param class-string<SimpleMigrationStep> $class  The migration class.
	 * @param list<string>                      $tables The tables it must create.
	 *
	 * @return void
	 */
	#[DataProvider('migrations')]
	public function testStepCreatesItsTables(string $class, array $tables): void {
		$made = [];
		$schema = $this->schema([], $made);

		$this->assertSame($schema, $this->migrate(new $class(), $schema));
		$this->assertSame($tables, array_keys($made));
		foreach ($made as $table) {
			$this->assertContains('id', $table['columns']);
			$this->assertGreaterThan(1, count($table['columns']));
			$this->assertSame(['id'], $table['primary']);
		}
	}//end testStepCreatesItsTables()

	/**
	 * Tables that already exist are not created again.
	 *
	 * @param class-string<SimpleMigrationStep> $class  The migration class.
	 * @param list<string>                      $tables The tables it creates.
	 *
	 * @return void
	 */
	#[DataProvider('migrations')]
	public function testExistingTablesAreLeftAlone(string $class, array $tables): void {
		$made = [];
		$this->migrate(new $class(), $this->schema($tables, $made));

		$this->assertSame([], $made);
	}//end testExistingTablesAreLeftAlone()
}//end class
