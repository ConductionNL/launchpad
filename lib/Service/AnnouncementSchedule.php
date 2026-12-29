<?php

/**
 * AnnouncementSchedule
 *
 * The time rules of an announcement: whether it is inside its window now,
 * whether a change ends it now, and whether it may be published.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-notices-show-above-every-targeted-dashboard-for-their-period-req-ann-005
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Announcement;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Holds an announcement's publish and end times against the clock.
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-notices-show-above-every-targeted-dashboard-for-their-period-req-ann-005
 */
class AnnouncementSchedule {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time The clock.
	 */
	public function __construct(
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Now.
	 *
	 * @return DateTime
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-notices-show-above-every-targeted-dashboard-for-their-period-req-ann-005
	 */
	public function now(): DateTime {
		return $this->time->getDateTime();
	}//end now()

	/**
	 * Whether an announcement is inside its time window now.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-notices-show-above-every-targeted-dashboard-for-their-period-req-ann-005
	 */
	public function isLive(Announcement $announcement): bool {
		$now = $this->now();
		$publishAt = $announcement->getPublishAt();
		$expiresAt = $announcement->getExpiresAt();

		return ($publishAt === null || $publishAt <= $now) && ($expiresAt === null || $expiresAt > $now);
	}//end isLive()

	/**
	 * Whether this change ends a published announcement now: the input sets the end time, the announcement is
	 * published, and the new end is not in the future.
	 *
	 * @param Announcement         $announcement The announcement, with the input applied.
	 * @param array<string, mixed> $input        The fields to change.
	 *
	 * @return bool True for End now.
	 *
	 * @spec openspec/specs/announcements/spec.md#requirement-the-announcement-form-as-lpannouncements-draws-it-req-ann-006
	 */
	public function endsNow(Announcement $announcement, array $input): bool {
		if (array_key_exists('expiresAt', $input) === false || $announcement->getStatus() !== Announcement::STATUS_PUBLISHED) {
			return false;
		}

		$expiresAt = $announcement->getExpiresAt();

		return $expiresAt !== null && $expiresAt <= $this->now();
	}//end endsNow()

	/**
	 * Refuse to publish what may not be published.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a notice has no end time, or it ends before it starts or before now.
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-notices-show-above-every-targeted-dashboard-for-their-period-req-ann-005
	 */
	public function assertPublishable(Announcement $announcement): void {
		if ($announcement->getKind() === Announcement::KIND_NOTICE && $announcement->getExpiresAt() === null) {
			throw new InvalidArgumentException('A notice needs an end time');
		}

		$publishAt = $announcement->getPublishAt();
		$expiresAt = $announcement->getExpiresAt();
		if ($expiresAt !== null && $publishAt !== null && $expiresAt <= $publishAt) {
			throw new InvalidArgumentException('The end time must be after the publish time');
		}

		if ($expiresAt !== null && $expiresAt <= $this->now()) {
			throw new InvalidArgumentException('The end time has already passed');
		}
	}//end assertPublishable()
}//end class
