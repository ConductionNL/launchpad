<?php

/**
 * Announcement, AnnouncementFollow and AppRequest entity test
 *
 * Pins the API shape of an app request and an announcement follow, and
 * that an announcement without the read-confirmation question drops its
 * deadline (REQ-ANN-007).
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
use InvalidArgumentException;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Db\AnnouncementFollow;
use OCA\LaunchPad\Db\AppRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Db\Announcement::class)]
#[CoversClass(\OCA\LaunchPad\Db\AnnouncementFollow::class)]
#[CoversClass(\OCA\LaunchPad\Db\AppRequest::class)]
class AnnouncementAndRequestEntitiesTest extends TestCase {

	public function testAppRequestSerialisesEveryColumn(): void {
		$request = new AppRequest();
		$request->setId(5);
		$request->setUuid('req-uuid');
		$request->setRequestedBy('alice');
		$request->setAppName('Mail');
		$request->setStatus('approved');
		$request->setDecidedBy('admin');
		$request->setDecisionNote('ok');
		$request->setCatalogueAppId(9);
		$request->setCreatedAt('2026-12-01 10:00:00');
		$request->setDecidedAt('2026-12-02 11:00:00');

		$this->assertSame(
			expected: [
				'id' => 5,
				'uuid' => 'req-uuid',
				'requestedBy' => 'alice',
				'appName' => 'Mail',
				'purpose' => '',
				'status' => 'approved',
				'decidedBy' => 'admin',
				'decisionNote' => 'ok',
				'catalogueAppId' => 9,
				'createdAt' => '2026-12-01 10:00:00',
				'decidedAt' => '2026-12-02 11:00:00',
			],
			actual: $request->jsonSerialize()
		);
	}//end testAppRequestSerialisesEveryColumn()

	public function testAppRequestKeepsAGivenPurposeAndStartsOpen(): void {
		$request = new AppRequest();
		$request->setPurpose('For the newsletter');

		$data = $request->jsonSerialize();

		$this->assertSame(expected: 'For the newsletter', actual: $data['purpose']);
		$this->assertSame(expected: 'open', actual: $data['status']);
		$this->assertNull($data['decidedAt']);
	}//end testAppRequestKeepsAGivenPurposeAndStartsOpen()

	public function testFollowSerialisesItsCreationTimeAsAtom(): void {
		$follow = new AnnouncementFollow();
		$follow->setId(3);
		$follow->setUserId('bob');
		$follow->setCategory('hr');
		$follow->setCreatedAt(new DateTime('2026-12-01T10:00:00+00:00'));

		$this->assertSame(
			expected: ['id' => 3, 'userId' => 'bob', 'category' => 'hr', 'createdAt' => '2026-12-01T10:00:00+00:00'],
			actual: $follow->jsonSerialize()
		);
		$this->assertNull((new AnnouncementFollow())->jsonSerialize()['createdAt']);
	}//end testFollowSerialisesItsCreationTimeAsAtom()

	public function testWithoutTheConfirmationQuestionTheDeadlineIsDropped(): void {
		$announcement = new Announcement();
		$announcement->setRequiresConfirmation(0);
		$announcement->setPublishAt(new DateTime('2026-12-05T10:00:00+00:00'));
		// A deadline before the publish time would be refused if the question were asked.
		$announcement->setConfirmBefore(new DateTime('2026-12-01T10:00:00+00:00'));

		$announcement->settleConfirmation();

		$this->assertNull($announcement->getConfirmBefore());
	}//end testWithoutTheConfirmationQuestionTheDeadlineIsDropped()

	public function testADeadlineNotAfterThePublishTimeIsRefused(): void {
		$announcement = new Announcement();
		$announcement->setRequiresConfirmation(1);
		$announcement->setPublishAt(new DateTime('2026-12-05T10:00:00+00:00'));
		$announcement->setConfirmBefore(new DateTime('2026-12-05T10:00:00+00:00'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The confirm-before date must be after the publish time');

		$announcement->settleConfirmation();
	}//end testADeadlineNotAfterThePublishTimeIsRefused()

	public function testADeadlineAfterThePublishTimeIsKept(): void {
		$announcement = new Announcement();
		$announcement->setRequiresConfirmation(1);
		$announcement->setPublishAt(new DateTime('2026-12-05T10:00:00+00:00'));
		$deadline = new DateTime('2026-12-06T10:00:00+00:00');
		$announcement->setConfirmBefore($deadline);

		$announcement->settleConfirmation();

		$this->assertSame(expected: $deadline, actual: $announcement->getConfirmBefore());
	}//end testADeadlineAfterThePublishTimeIsKept()
}//end class
