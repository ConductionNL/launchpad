<?php

/**
 * SettingDelegationsTest
 *
 * Pins the delegation read: one bounded query over Nextcloud's
 * `authorized_groups` rows for the user's groups and the named setting
 * classes, and no query at all without groups or classes.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\SettingDelegations;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SettingDelegations.
 */
#[CoversClass(\OCA\LaunchPad\Db\SettingDelegations::class)]
class SettingDelegationsTest extends TestCase {

	/**
	 * The reader over a query builder that answers with the given row, recording what was asked.
	 *
	 * @param array|false $row    The row the query returns.
	 * @param array       $record Filled with the table, parameters and limit asked for.
	 *
	 * @return SettingDelegations
	 */
	private function reader(array|false $row, array &$record): SettingDelegations {
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetch')->willReturn($row);
		$result->expects($this->once())->method('closeCursor');

		$expr = $this->createMock(originalClassName: IExpressionBuilder::class);
		$expr->method('in')->willReturnCallback(static fn (string $column, $value): string => $column . ' IN ' . $value);

		$qb = $this->createMock(originalClassName: IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnCallback(function (string $table) use ($qb, &$record) {
			$record['table'] = $table;
			return $qb;
		});
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnCallback(function (int $limit) use ($qb, &$record) {
			$record['limit'] = $limit;
			return $qb;
		});
		$qb->method('createNamedParameter')->willReturnCallback(function ($value, $type) use (&$record): string {
			$record['params'][] = [$value, $type];
			return ':p' . count($record['params']);
		});
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return new SettingDelegations(db: $db);
	}//end reader()

	/**
	 * A delegation row for one of the groups and classes answers true, from one bounded query.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 *
	 * @return void
	 */
	public function testARowForAGroupAndClassAnswersTrue(): void {
		$record = [];
		$reader = $this->reader(row: ['id' => 3], record: $record);

		$class = 'OCA\\LaunchPad\\Settings\\LaunchPadAnnouncementsAdmin';
		$this->assertTrue(condition: $reader->anyGiven(groupIds: ['berichten', '', 'medewerkers'], classes: [$class]));
		$this->assertSame(expected: 'authorized_groups', actual: $record['table']);
		$this->assertSame(expected: 1, actual: $record['limit']);
		$this->assertSame(expected: [['berichten', 'medewerkers'], IQueryBuilder::PARAM_STR_ARRAY], actual: $record['params'][0]);
		$this->assertSame(expected: [[$class], IQueryBuilder::PARAM_STR_ARRAY], actual: $record['params'][1]);
	}//end testARowForAGroupAndClassAnswersTrue()

	/**
	 * The same question asked twice in a request is one query.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 *
	 * @return void
	 */
	public function testTheSameQuestionTwiceIsOneQuery(): void {
		$record = [];
		$reader = $this->reader(row: ['id' => 3], record: $record);
		$class = 'OCA\\LaunchPad\\Settings\\LaunchPadAnnouncementsAdmin';

		$this->assertTrue(condition: $reader->anyGiven(groupIds: ['berichten'], classes: [$class]));
		$this->assertTrue(condition: $reader->anyGiven(groupIds: ['berichten'], classes: [$class]));
		$this->assertCount(expectedCount: 2, haystack: $record['params'], message: 'the parameters of one query');
	}//end testTheSameQuestionTwiceIsOneQuery()

	/**
	 * No row answers false.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 *
	 * @return void
	 */
	public function testNoRowAnswersFalse(): void {
		$record = [];
		$reader = $this->reader(row: false, record: $record);

		$this->assertFalse(condition: $reader->anyGiven(groupIds: ['medewerkers'], classes: ['OCA\\LaunchPad\\Settings\\LaunchPadAdmin']));
	}//end testNoRowAnswersFalse()

	/**
	 * Without groups or classes there is nothing to look up, and no query is sent.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 *
	 * @return void
	 */
	public function testNothingToLookUpSendsNoQuery(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$reader = new SettingDelegations(db: $db);

		$this->assertFalse(condition: $reader->anyGiven(groupIds: [], classes: ['OCA\\LaunchPad\\Settings\\LaunchPadAdmin']));
		$this->assertFalse(condition: $reader->anyGiven(groupIds: ['', ''], classes: ['OCA\\LaunchPad\\Settings\\LaunchPadAdmin']));
		$this->assertFalse(condition: $reader->anyGiven(groupIds: ['berichten'], classes: []));
	}//end testNothingToLookUpSendsNoQuery()
}//end class
