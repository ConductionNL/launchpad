<?php

/**
 * AnnouncementReceipt test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Db;

use DateTime;
use OCA\LaunchPad\Db\AnnouncementReceipt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A receipt answers its fields with ATOM dates.
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
 */
#[CoversClass(\OCA\LaunchPad\Db\AnnouncementReceipt::class)]
class AnnouncementReceiptTest extends TestCase {

	/**
	 * A confirmed receipt serialises both dates as ATOM.
	 *
	 * @return void
	 */
	public function testJsonSerializeFormatsTheDates(): void {
		$receipt = new AnnouncementReceipt();
		$receipt->setAnnouncementUuid('a-1');
		$receipt->setUserId('ann');
		$receipt->setSeenAt(new DateTime('2026-12-01T09:00:00+00:00'));
		$receipt->setConfirmedAt(new DateTime('2026-12-01T09:05:00+00:00'));
		$receipt->setConfirmedVia('check');

		$this->assertSame(
			expected: [
				'announcementUuid' => 'a-1',
				'userId'           => 'ann',
				'seenAt'           => '2026-12-01T09:00:00+00:00',
				'confirmedAt'      => '2026-12-01T09:05:00+00:00',
				'confirmedVia'     => 'check',
			],
			actual: $receipt->jsonSerialize()
		);
	}//end testJsonSerializeFormatsTheDates()

	/**
	 * An unconfirmed receipt has null dates; the id is typed as integer.
	 *
	 * @return void
	 */
	public function testAFreshReceiptHasNullFields(): void {
		$receipt = AnnouncementReceipt::fromRow(['id' => '4', 'announcement_uuid' => 'a-2', 'user_id' => 'bob']);

		$this->assertSame(expected: 4, actual: $receipt->getId());
		$this->assertSame(
			expected: ['announcementUuid' => 'a-2', 'userId' => 'bob', 'seenAt' => null, 'confirmedAt' => null, 'confirmedVia' => null],
			actual: $receipt->jsonSerialize()
		);
	}//end testAFreshReceiptHasNullFields()
}//end class
