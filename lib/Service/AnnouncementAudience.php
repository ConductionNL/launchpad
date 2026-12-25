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
	 * At most this many people for "Preview as".
	 */
	private const SEARCH_LIMIT = 10;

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
	 * "Preview as": up to SEARCH_LIMIT people the target groups reach whose
	 * name or user id matches the query, sorted by name; everyone on the
	 * instance when there are no target groups. Not the share picker's
	 * directory: an announcement editor previews for the audience, whatever
	 * the sharing limits say.
	 *
	 * @param list<string> $groups The target groups; none means everyone.
	 * @param string       $query  The typed text; '' lists the first people.
	 *
	 * @return list<array{id: string, displayName: string}>
	 *
	 * @spec openspec/changes/announcement-form-explains-itself/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
	 */
	public function search(array $groups, string $query): array {
		$people = [];
		foreach ($this->matches(groups: $groups, query: $query) as $uid => $name) {
			$people[] = ['id' => (string) $uid, 'displayName' => $name];
		}

		usort($people, fn (array $a, array $b): int => strcasecmp($a['displayName'], $b['displayName']));

		return array_slice($people, 0, self::SEARCH_LIMIT);
	}//end search()

	/**
	 * The matching people by user id: the instance without target groups,
	 * else the members of each group that still exists.
	 *
	 * @param list<string> $groups The target groups; none means everyone.
	 * @param string       $query  The typed text.
	 *
	 * @return array<string, string> Display names by user id.
	 *
	 * @spec openspec/changes/announcement-form-explains-itself/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
	 */
	private function matches(array $groups, string $query): array {
		if ($groups === []) {
			return $this->named(users: $this->userManager->search(pattern: $query, limit: self::SEARCH_LIMIT));
		}

		$found = [];
		foreach ($groups as $groupId) {
			$users = $this->groupManager->get($groupId)?->searchUsers(search: $query, limit: self::SEARCH_LIMIT) ?? [];
			$found = $found + $this->named(users: $users);
		}

		return $found;
	}//end matches()

	/**
	 * Display names by user id; a user without a display name shows the id.
	 *
	 * @param iterable<IUser> $users The users.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/announcement-form-explains-itself/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
	 */
	private function named(iterable $users): array {
		$names = [];
		foreach ($users as $user) {
			$name = $user->getDisplayName();
			if ($name === '') {
				$name = $user->getUID();
			}

			$names[$user->getUID()] = $name;
		}

		return $names;
	}//end named()
}//end class
