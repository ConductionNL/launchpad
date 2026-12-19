<?php

/**
 * AnnouncementAudience
 *
 * Who an announcement is for: the members of its target groups, or, for an
 * announcement to everyone, every user who has logged in. Shared by the
 * Seen and confirmed report and the reminder (REQ-ANN-009).
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\Announcement;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Resolves the audience of an announcement.
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
 */
class AnnouncementAudience {

	/**
	 * Constructor.
	 *
	 * @param IGroupManager $groupManager The members of a target group.
	 * @param IUserManager  $userManager  Everyone, for an announcement to all.
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * The audience, sorted.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return string[] User ids.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	public function members(Announcement $announcement): array {
		$members = [];
		$targets = $announcement->getTargetGroupList();
		if ($targets === []) {
			$this->userManager->callForSeenUsers(
				callback: static function (IUser $user) use (&$members): bool {
					$members[$user->getUID()] = true;
					return true;
				}
			);
		}

		foreach ($targets as $groupId) {
			foreach ($this->groupManager->get($groupId)?->getUsers() ?? [] as $user) {
				$members[$user->getUID()] = true;
			}
		}

		$audience = array_map('strval', array_keys($members));
		sort($audience);

		return $audience;
	}//end members()

	/**
	 * "Preview as": up to $limit people the target groups reach whose name or
	 * user id matches the query; everyone on the instance when there are no
	 * target groups. Not the share picker's directory: an announcement
	 * editor previews for the audience, whatever the sharing limits say.
	 *
	 * @param list<string> $groups The target groups; none means everyone.
	 * @param string       $query  The typed text; '' lists the first people.
	 * @param int          $limit  At most this many people.
	 *
	 * @return list<array{id: string, displayName: string}>
	 *
	 * @spec openspec/changes/announcement-form-explains-itself/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
	 */
	public function search(array $groups, string $query, int $limit=10): array {
		$limit = max(1, min(50, $limit));
		$found = [];
		if ($groups === []) {
			foreach ($this->userManager->search(pattern: $query, limit: $limit) as $user) {
				$found[$user->getUID()] = $user->getDisplayName();
			}
		}

		foreach ($groups as $groupId) {
			$group = $this->groupManager->get($groupId);
			if ($group === null) {
				continue;
			}

			foreach ($group->searchUsers(search: $query, limit: $limit) as $user) {
				$found[$user->getUID()] = $user->getDisplayName();
			}
		}

		$people = [];
		foreach ($found as $uid => $name) {
			if ($name === '') {
				$name = (string) $uid;
			}

			$people[] = [
				'id'          => (string) $uid,
				'displayName' => $name,
			];
		}

		usort($people, fn (array $a, array $b): int => strcasecmp($a['displayName'], $b['displayName']));

		return array_slice($people, 0, $limit);
	}//end search()
}//end class
