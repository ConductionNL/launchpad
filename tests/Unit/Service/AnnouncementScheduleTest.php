<?php

/**
 * AnnouncementScheduleTest: the time rules of an announcement
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTime;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Service\AnnouncementSchedule;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AnnouncementSchedule.
 */
#[CoversClass(\OCA\LaunchPad\Service\AnnouncementSchedule::class)]
#[UsesClass(\OCA\LaunchPad\Db\Announcement::class)]
class AnnouncementScheduleTest extends TestCase {

	private const NOW = '2026-11-13T18:00:00+00:00';

	private function schedule(): AnnouncementSchedule {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): DateTime => new DateTime(self::NOW));

		return new AnnouncementSchedule($time);
	}

	private function announcement(?string $publishAt, ?string $expiresAt, string $kind = Announcement::KIND_NEWS, string $status = Announcement::STATUS_PUBLISHED): Announcement {
		$announcement = new Announcement();
		$announcement->setKind($kind);
		$announcement->setStatus($status);
		$announcement->setPublishAt($publishAt === null ? null : new DateTime($publishAt));
		$announcement->setExpiresAt($expiresAt === null ? null : new DateTime($expiresAt));

		return $announcement;
	}

	public function testNowIsTheClock(): void {
		$this->assertSame(self::NOW, $this->schedule()->now()->format('c'));
	}

	public function testLiveBetweenPublishAndEnd(): void {
		$schedule = $this->schedule();

		$this->assertTrue($schedule->isLive($this->announcement('2026-11-13T09:00:00+00:00', '2026-11-20T17:00:00+00:00')));
		$this->assertTrue($schedule->isLive($this->announcement(null, null)));
		$this->assertFalse($schedule->isLive($this->announcement('2026-11-14T09:00:00+00:00', null)));
		$this->assertFalse($schedule->isLive($this->announcement(null, '2026-11-13T18:00:00+00:00')));
	}

	public function testEndsNowOnlyWhenAPublishedAnnouncementGetsAnEndThatHasPassed(): void {
		$schedule = $this->schedule();
		$passed   = $this->announcement(null, '2026-11-13T17:00:00+00:00');

		$this->assertTrue($schedule->endsNow($passed, ['expiresAt' => '2026-11-13T17:00:00+00:00']));
		$this->assertFalse($schedule->endsNow($passed, ['title' => 'x']));
		$this->assertFalse($schedule->endsNow($this->announcement(null, '2026-11-13T17:00:00+00:00', status: Announcement::STATUS_DRAFT), ['expiresAt' => 'x']));
		$this->assertFalse($schedule->endsNow($this->announcement(null, '2026-11-20T17:00:00+00:00'), ['expiresAt' => 'x']));
		$this->assertFalse($schedule->endsNow($this->announcement(null, null), ['expiresAt' => null]));
	}

	public function testAValidAnnouncementMayBePublished(): void {
		$this->schedule()->assertPublishable($this->announcement('2026-11-13T09:00:00+00:00', '2026-11-20T17:00:00+00:00'));
		$this->schedule()->assertPublishable($this->announcement(null, null));

		$this->addToAssertionCount(1);
	}

	public function testANoticeWithoutAnEndTimeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A notice needs an end time');

		$this->schedule()->assertPublishable($this->announcement(null, null, Announcement::KIND_NOTICE));
	}

	public function testAnEndBeforeThePublishTimeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The end time must be after the publish time');

		$this->schedule()->assertPublishable($this->announcement('2026-11-20T17:00:00+00:00', '2026-11-19T17:00:00+00:00'));
	}

	public function testAnEndThatHasPassedIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The end time has already passed');

		$this->schedule()->assertPublishable($this->announcement(null, '2026-11-13T17:00:00+00:00'));
	}
}
