<?php

/**
 * Unit tests for the dashboard shares migration and orphan clean-up.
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

use OCA\LaunchPad\Migration\Version001006Date20260430130000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\IResult;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Version001006Date20260430130000.
 *
 * @spec openspec/specs/dashboard-sharing/spec.md
 */
class Version001006Date20260430130000Test extends TestCase {

	/**
	 * Build the step with the given collaborators.
	 *
	 * @param string          $flag        The cleanup_orphan_shares app config value.
	 * @param IDBConnection   $db          The database connection.
	 * @param list<string>    $users       Users that exist.
	 * @param list<string>    $groups      Groups that exist.
	 *
	 * @return Version001006Date20260430130000
	 */
	private function step(string $flag, IDBConnection $db, array $users = [], array $groups = []): Version001006Date20260430130000 {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($flag);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(
			fn (string $uid) => in_array($uid, $users, true) ? $this->createMock(IUser::class) : null
		);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturnCallback(
			fn (string $gid) => in_array($gid, $groups, true) ? $this->createMock(IGroup::class) : null
		);

		return new Version001006Date20260430130000($appConfig, $db, $userManager, $groupManager);
	}

	/**
	 * A database whose share table holds the given rows; deleted ids are recorded.
	 *
	 * @param bool         $tableExists Whether the share table exists.
	 * @param list<array>  $rows        The rows the scan returns.
	 * @param list<int>    $deleted     Receives the ids of the rows deleted.
	 *
	 * @return IDBConnection
	 */
	private function database(bool $tableExists, array $rows, array &$deleted): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('tableExists')->willReturn($tableExists);
		$db->method('getQueryBuilder')->willReturnCallback(function () use ($rows, &$deleted): IQueryBuilder {
			$queue = $rows;
			$result = $this->createMock(IResult::class);
			$result->method('fetch')->willReturnCallback(static function () use (&$queue) {
				return array_shift($queue) ?? false;
			});

			$qb = $this->createMock(IQueryBuilder::class);
			$qb->method('select')->willReturnSelf();
			$qb->method('from')->willReturnSelf();
			$qb->method('delete')->willReturnSelf();
			$qb->method('where')->willReturnSelf();
			$qb->method('executeQuery')->willReturn($result);
			$expr = $this->createMock(IExpressionBuilder::class);
			$expr->method('eq')->willReturn('id = :id');
			$qb->method('expr')->willReturn($expr);
			$pending = null;
			$qb->method('createNamedParameter')->willReturnCallback(function ($value) use (&$pending): string {
				$pending = $value;
				return ':id';
			});
			$qb->method('executeStatement')->willReturnCallback(function () use (&$pending, &$deleted): int {
				$deleted[] = $pending;
				return 1;
			});
			return $qb;
		});

		return $db;
	}

	/**
	 * The shares table is created once, with one share per dashboard and recipient and view-only as default.
	 *
	 * @return void
	 */
	public function testTheSharesTableIsCreatedOnce(): void {
		$made = [];
		$table = $this->createMock(ITable::class);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, $type, array $options = []) use (&$made): IColumn {
				$made['columns'][$name] = $options;
				return $this->createMock(IColumn::class);
			}
		);
		$table->method('setPrimaryKey')->willReturnSelf();
		$table->method('addIndex')->willReturnCallback(
			function (array $columns, ?string $index = null) use (&$made, $table): ITable {
				$made['indexes'][$index] = $columns;
				return $table;
			}
		);
		$table->method('addUniqueIndex')->willReturnCallback(
			function (array $columns, ?string $index = null) use (&$made, $table): ITable {
				$made['unique'][$index] = $columns;
				return $table;
			}
		);
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnOnConsecutiveCalls(false, true);
		$schema->expects($this->once())->method('createTable')->with('launchpad_dashboard_shares')->willReturn($table);

		$deleted = [];
		$step = $this->step('false', $this->database(true, [], $deleted));
		$output = $this->createMock(IOutput::class);

		$this->assertSame($schema, $step->changeSchema($output, static fn () => $schema, []));
		$this->assertSame('view_only', $made['columns']['permission_level']['default']);
		$this->assertSame(['launchpad_shares_unique' => ['dashboard_id', 'share_type', 'share_with']], $made['unique']);
		$this->assertSame(
			['launchpad_shares_dashboard' => ['dashboard_id'], 'launchpad_shares_recipient' => ['share_type', 'share_with']],
			$made['indexes']
		);

		$this->assertNull($step->changeSchema($output, static fn () => $schema, []));
	}

	/**
	 * With the cleanup switched off nothing is scanned or deleted.
	 *
	 * @return void
	 */
	public function testTheCleanupDoesNothingUnlessSwitchedOn(): void {
		$deleted = [];
		$rows = [['id' => '1', 'share_type' => 'user', 'share_with' => 'gone']];
		$this->step('false', $this->database(true, $rows, $deleted))
			->postSchemaChange($this->createMock(IOutput::class), static fn () => null, []);

		$this->assertSame([], $deleted);
	}

	/**
	 * With the cleanup on, shares for users and groups that no longer exist are deleted and the rest stay.
	 *
	 * @return void
	 */
	public function testOrphanSharesAreDeletedAndLiveSharesStay(): void {
		$deleted = [];
		$rows = [
			['id' => '1', 'share_type' => 'user', 'share_with' => 'gone'],
			['id' => '2', 'share_type' => 'user', 'share_with' => 'alice'],
			['id' => '3', 'share_type' => 'group', 'share_with' => 'vanished'],
			['id' => '4', 'share_type' => 'group', 'share_with' => 'staff'],
		];
		$output = $this->createMock(IOutput::class);
		$output->expects($this->exactly(2))->method('info');

		$this->step('true', $this->database(true, $rows, $deleted), ['alice'], ['staff'])
			->postSchemaChange($output, static fn () => null, []);

		$this->assertSame([1, 3], $deleted);
	}

	/**
	 * Without the shares table the cleanup returns before scanning.
	 *
	 * @return void
	 */
	public function testTheCleanupStopsWithoutTheSharesTable(): void {
		$deleted = [];
		$rows = [['id' => '1', 'share_type' => 'user', 'share_with' => 'gone']];
		$this->step('true', $this->database(false, $rows, $deleted))
			->postSchemaChange($this->createMock(IOutput::class), static fn () => null, []);

		$this->assertSame([], $deleted);
	}
}
