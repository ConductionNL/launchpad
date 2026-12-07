<?php

/**
 * Version002026Date20261129160000Test
 *
 * Publication-is-a-version: the dashboard gets its published and scheduled
 * version pointers, the version its publication moments; nothing else.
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
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version002026Date20261129160000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The columns added per table, nullable, and nothing when they exist.
 */
class Version002026Date20261129160000Test extends TestCase {

	/**
	 * Run the migration against tables that have the given columns.
	 *
	 * @param array<string, array<int, string>> $existing Columns already present per table.
	 * @param array<int, array>                 $added    Collected [table, name, type, notnull].
	 *
	 * @return ISchemaWrapper|null The migration's answer.
	 */
	private function migrate(array $existing, array &$added): ?ISchemaWrapper {
		$tables = [];
		foreach ($existing as $name => $columns) {
			$table = $this->createMock(originalClassName: ITable::class);
			$table->method('hasColumn')->willReturnCallback(static fn (string $c): bool => in_array($c, $columns, true));
			$table->method('addColumn')->willReturnCallback(
				function (string $column, string $type, array $options) use (&$added, $name) {
					$added[] = [$name, $column, $type, $options['notnull']];
					return $this->createMock(originalClassName: IColumn::class);
				}
			);
			$tables[$name] = $table;
		}

		$schema = $this->createMock(originalClassName: ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => isset($tables[$t]));
		$schema->method('getTable')->willReturnCallback(static fn (string $t): ITable => $tables[$t]);

		return (new Version002026Date20261129160000())->changeSchema(
			$this->createMock(originalClassName: IOutput::class),
			static fn () => $schema,
			[]
		);
	}//end migrate()

	/**
	 * Both tables get their nullable columns.
	 *
	 * @return void
	 */
	public function testThePointersAndThePublicationMomentsAreAdded(): void {
		$added = [];
		$this->assertNotNull(actual: $this->migrate(existing: ['launchpad_dashboards' => [], 'launchpad_dash_versions' => []], added: $added));
		$this->assertSame(
			expected: [
				['launchpad_dashboards', 'published_version_id', 'bigint', false],
				['launchpad_dashboards', 'scheduled_version_id', 'bigint', false],
				['launchpad_dash_versions', 'publish_at', 'datetime', false],
				['launchpad_dash_versions', 'published_at', 'datetime', false],
				['launchpad_dash_versions', 'unpublish_at', 'datetime', false],
				['launchpad_dash_versions', 'published_by', 'string', false],
			],
			actual: $added
		);
	}//end testThePointersAndThePublicationMomentsAreAdded()

	/**
	 * A second run, or missing tables, change nothing.
	 *
	 * @return void
	 */
	public function testNothingWhenTheColumnsOrTablesAreThere(): void {
		$added = [];
		$all   = [
			'launchpad_dashboards' => ['published_version_id', 'scheduled_version_id'],
			'launchpad_dash_versions' => ['publish_at', 'published_at', 'unpublish_at', 'published_by'],
		];
		$this->assertNull(actual: $this->migrate(existing: $all, added: $added));
		$this->assertNull(actual: $this->migrate(existing: [], added: $added));
		$this->assertSame(expected: [], actual: $added);
	}//end testNothingWhenTheColumnsOrTablesAreThere()
}//end class
