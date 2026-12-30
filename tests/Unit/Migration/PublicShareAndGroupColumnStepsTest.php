<?php

/**
 * Unit tests for two early schema steps: the public shares table is created
 * once with its token, key and indexes, and the dashboards table gets the group
 * id column and its type and group index, each only when it is missing.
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

use OCA\LaunchPad\Migration\Version001004Date20260601000000;
use OCA\LaunchPad\Migration\Version001005Date20260430000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The public shares table step and the dashboards group id step.
 */
#[CoversClass(Version001004Date20260601000000::class)]
#[CoversClass(Version001005Date20260430000000::class)]
class PublicShareAndGroupColumnStepsTest extends TestCase {

	/**
	 * What the steps did to the tables.
	 *
	 * @var array<string, mixed>
	 */
	private array $log = [];

	/**
	 * Start every test with an empty log.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->log = ['created' => [], 'columns' => [], 'pk' => [], 'unique' => [], 'index' => []];
	}//end setUp()

	/**
	 * A table double that records what is added to it.
	 *
	 * @param array<int, string> $hasColumns The columns it already has.
	 * @param array<int, string> $hasIndexes The indexes it already has.
	 *
	 * @return ITable
	 */
	private function table(array $hasColumns=[], array $hasIndexes=[]): ITable {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturnCallback(
			static fn (string $name): bool => in_array($name, $hasColumns, true)
		);
		$table->method('hasIndex')->willReturnCallback(
			static fn (string $name): bool => in_array($name, $hasIndexes, true)
		);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options): IColumn {
				$this->log['columns'][$name] = ['type' => $type, 'options' => $options];
				return $this->createMock(IColumn::class);
			}
		);
		$table->method('setPrimaryKey')->willReturnCallback(
			function (array $columns, string $name) use ($table): ITable {
				$this->log['pk'][$name] = $columns;
				return $table;
			}
		);
		$table->method('addUniqueIndex')->willReturnCallback(
			function (array $columns, string $name) use ($table): ITable {
				$this->log['unique'][$name] = $columns;
				return $table;
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $columns, string $name) use ($table): ITable {
				$this->log['index'][$name] = $columns;
				return $table;
			}
		);

		return $table;
	}//end table()

	/**
	 * Run a step over a schema that holds the named tables.
	 *
	 * @param SimpleMigrationStep $step    The step.
	 * @param array<int, string>  $tables  The tables the schema has.
	 * @param ITable              $existing The table `getTable` answers.
	 *
	 * @return ISchemaWrapper The schema the step answered.
	 */
	private function migrate(SimpleMigrationStep $step, array $tables, ITable $existing): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => in_array($name, $tables, true)
		);
		$schema->method('createTable')->willReturnCallback(
			function (string $name): ITable {
				$this->log['created'][] = $name;
				return $this->table();
			}
		);
		$schema->method('getTable')->willReturn($existing);

		$answer = $step->changeSchema($this->createMock(IOutput::class), static fn (): ISchemaWrapper => $schema, []);
		$this->assertSame(expected: $schema, actual: $answer);

		return $schema;
	}//end migrate()

	/**
	 * Run a step that creates its own table, and read back what the new table got.
	 *
	 * @param array<int, string> $tables The tables the schema already has.
	 *
	 * @return void
	 */
	private function createShares(array $tables): void {
		$created = $this->table();
		$schema  = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => in_array($name, $tables, true)
		);
		$schema->method('createTable')->willReturnCallback(
			function (string $name) use ($created): ITable {
				$this->log['created'][] = $name;
				return $created;
			}
		);

		$answer = (new Version001004Date20260601000000())->changeSchema(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[]
		);
		$this->assertSame(expected: $schema, actual: $answer);
	}//end createShares()

	/**
	 * The public shares table gets its columns, primary key, unique token and report index.
	 *
	 * @return void
	 */
	public function testThePublicSharesTableIsCreatedWithItsKeys(): void {
		$this->createShares(tables: []);

		$this->assertSame(expected: ['launchpad_public_shares'], actual: $this->log['created']);
		$this->assertSame(
			expected: [
				'id',
				'dashboard_uuid',
				'token',
				'password_hash',
				'expires_at',
				'created_by',
				'created_at',
				'revoked_at',
				'view_count',
				'last_viewed_at',
			],
			actual: array_keys($this->log['columns'])
		);
		$this->assertSame(expected: 64, actual: $this->log['columns']['token']['options']['length']);
		$this->assertTrue($this->log['columns']['token']['options']['notnull']);
		$this->assertFalse($this->log['columns']['password_hash']['options']['notnull']);
		$this->assertSame(expected: Types::DATETIME, actual: $this->log['columns']['revoked_at']['type']);
		$this->assertSame(expected: 0, actual: $this->log['columns']['view_count']['options']['default']);
		$this->assertSame(expected: ['launchpad_pub_shares_pk' => ['id']], actual: $this->log['pk']);
		$this->assertSame(expected: ['launchpad_pshares_token_unique' => ['token']], actual: $this->log['unique']);
		$this->assertSame(
			expected: ['launchpad_pshares_dash_revoked' => ['dashboard_uuid', 'revoked_at']],
			actual: $this->log['index']
		);
	}//end testThePublicSharesTableIsCreatedWithItsKeys()

	/**
	 * Run again, an existing public shares table is not created a second time.
	 *
	 * @return void
	 */
	public function testAnExistingPublicSharesTableIsLeftAlone(): void {
		$this->createShares(tables: ['launchpad_public_shares']);

		$this->assertSame(expected: [], actual: $this->log['created']);
		$this->assertSame(expected: [], actual: $this->log['columns']);
	}//end testAnExistingPublicSharesTableIsLeftAlone()

	/**
	 * The dashboards table gets a nullable group id column and the type and group index.
	 *
	 * @return void
	 */
	public function testTheDashboardsTableGetsTheGroupIdAndItsIndex(): void {
		$this->migrate(new Version001005Date20260430000000(), ['launchpad_dashboards'], $this->table());

		$this->assertSame(expected: ['group_id'], actual: array_keys($this->log['columns']));
		$this->assertSame(expected: Types::STRING, actual: $this->log['columns']['group_id']['type']);
		$this->assertFalse($this->log['columns']['group_id']['options']['notnull']);
		$this->assertSame(expected: 64, actual: $this->log['columns']['group_id']['options']['length']);
		$this->assertSame(expected: ['launchpad_dash_type_group' => ['type', 'group_id']], actual: $this->log['index']);
	}//end testTheDashboardsTableGetsTheGroupIdAndItsIndex()

	/**
	 * Run again, the group id step adds nothing; a table with only one of the two gets the other.
	 *
	 * @return void
	 */
	public function testTheGroupIdStepAddsOnlyWhatIsMissing(): void {
		$this->migrate(
			new Version001005Date20260430000000(),
			['launchpad_dashboards'],
			$this->table(['group_id'], ['launchpad_dash_type_group'])
		);
		$this->assertSame(expected: [], actual: $this->log['columns']);
		$this->assertSame(expected: [], actual: $this->log['index']);

		$this->migrate(new Version001005Date20260430000000(), ['launchpad_dashboards'], $this->table(['group_id'], []));
		$this->assertSame(expected: [], actual: $this->log['columns']);
		$this->assertSame(expected: ['launchpad_dash_type_group'], actual: array_keys($this->log['index']));
	}//end testTheGroupIdStepAddsOnlyWhatIsMissing()

	/**
	 * A schema without the dashboards table is returned unchanged.
	 *
	 * @return void
	 */
	public function testASchemaWithoutTheDashboardsTableIsLeftAlone(): void {
		$this->migrate(new Version001005Date20260430000000(), [], $this->table());

		$this->assertSame(expected: [], actual: $this->log['columns']);
		$this->assertSame(expected: [], actual: $this->log['index']);
	}//end testASchemaWithoutTheDashboardsTableIsLeftAlone()
}//end class
