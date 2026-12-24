<?php

/**
 * AcknowledgementReportTest
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\LaunchPad\Service\AcknowledgementReport;
use PHPUnit\Framework\TestCase;

/**
 * The read-receipt report: rows in audience order, the two lists and counts,
 * and a deadline that is overdue only once it lies before today.
 *
 * @covers \OCA\LaunchPad\Service\AcknowledgementReport
 *
 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
 */
class AcknowledgementReportTest extends TestCase {

	/**
	 * Every audience member gets a row, acknowledged or pending, in order.
	 *
	 * @return void
	 */
	public function testRowsFollowTheAudience(): void {
		$rows = (new AcknowledgementReport())->rows(audience: ['bea', 'ann'], ackMap: ['ann' => '2026-12-01 10:00:00']);

		$this->assertSame(
			expected: [
				['userId' => 'bea', 'status' => 'pending', 'acknowledgedAt' => null],
				['userId' => 'ann', 'status' => 'acknowledged', 'acknowledgedAt' => '2026-12-01 10:00:00'],
			],
			actual: $rows
		);
	}//end testRowsFollowTheAudience()

	/**
	 * The payload counts and lists both kinds of row.
	 *
	 * @return void
	 */
	public function testThePayloadListsAndCountsBothKinds(): void {
		$report  = new AcknowledgementReport();
		$rows    = $report->rows(audience: ['bea', 'ann', 'cas'], ackMap: ['ann' => 'at']);
		$payload = $report->payload(announcementKey: 'k', contentVersion: 3, deadline: null, rows: $rows);

		$this->assertSame(expected: ['bea', 'cas'], actual: $payload['pending']);
		$this->assertSame(expected: [['userId' => 'ann', 'acknowledgedAt' => 'at']], actual: $payload['acknowledged']);
		$this->assertSame(expected: 2, actual: $payload['pendingCount']);
		$this->assertSame(expected: 1, actual: $payload['acknowledgedCount']);
		$this->assertSame(expected: 3, actual: $payload['contentVersion']);
		$this->assertFalse(condition: $payload['overdue']);
	}//end testThePayloadListsAndCountsBothKinds()

	/**
	 * A deadline of today is not overdue yet; yesterday's is.
	 *
	 * @return void
	 */
	public function testADeadlineIsOverdueOnlyAfterItsDay(): void {
		$report    = new AcknowledgementReport();
		$today     = (new DateTimeImmutable(datetime: 'today'))->format(format: 'Y-m-d');
		$yesterday = (new DateTimeImmutable(datetime: 'yesterday'))->format(format: 'Y-m-d');

		$this->assertFalse(condition: $report->payload(announcementKey: 'k', contentVersion: 1, deadline: $today, rows: [])['overdue']);
		$this->assertTrue(condition: $report->payload(announcementKey: 'k', contentVersion: 1, deadline: $yesterday, rows: [])['overdue']);
		$this->assertFalse(condition: $report->payload(announcementKey: 'k', contentVersion: 1, deadline: '', rows: [])['overdue']);
	}//end testADeadlineIsOverdueOnlyAfterItsDay()
}//end class
