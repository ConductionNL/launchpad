<?php

/**
 * AnnouncementPeople
 *
 * The people an announcement involves: how many a set of target groups
 * reaches, whether it reaches one person, and the language an author writes in.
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
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Support\AnnouncementTexts;
use OCA\LaunchPad\Support\WidgetTexts;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\L10N\IFactory;

/**
 * Counts and checks the people behind an announcement's target groups.
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
 * @SuppressWarnings(PHPMD.StaticAccess) AnnouncementTexts and WidgetTexts are stateless helpers of pure functions over the text value shape.
 */
class AnnouncementPeople {

	/**
	 * Constructor.
	 *
	 * @param IGroupManager            $groupManager Group members.
	 * @param IUserManager             $userManager  Counts everyone, for an announcement without target groups.
	 * @param AdminTemplateService     $userGroups   The reader's groups (the one place that asks Nextcloud).
	 * @param IFactory|null            $l10nFactory  The author's language, a new announcement's primary language (REQ-ATL-003).
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly IUserManager $userManager,
		private readonly AdminTemplateService $userGroups,
		private readonly ?IFactory $l10nFactory = null,
	) {
	}//end __construct()

	/**
	 * About how many people the target groups reach: everyone when there are none.
	 *
	 * @param list<string> $groups The target groups.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
	 */
	public function reach(array $groups): int {
		if ($groups === []) {
			$total = $this->userManager->countUsersTotal();
			if ($total === false) {
				return 0;
			}

			return $total;
		}

		$members = [];
		foreach ($groups as $groupId) {
			$group = $this->groupManager->get($groupId);
			if ($group === null) {
				continue;
			}

			foreach ($group->getUsers() as $user) {
				$members[$user->getUID()] = true;
			}
		}

		return count($members);
	}//end reach()

	/**
	 * "Preview as": whether target groups reach one person (D4).
	 *
	 * @param list<string> $groups The target groups; none means everyone.
	 * @param string       $userId The person to check.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
	 */
	public function reachesUser(array $groups, string $userId): bool {
		if ($this->userManager->userExists($userId) === false) {
			return false;
		}

		return $groups === [] || array_intersect($groups, $this->userGroups->getUserGroupIdsFor($userId)) !== [];
	}//end reachesUser()

	/**
	 * The language an author writes in: their Nextcloud language, the
	 * instance default without one (REQ-ATL-003).
	 *
	 * @param string $userId The author.
	 *
	 * @return string A base language code.
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-primary-language-is-a-field-of-the-announcement-req-atl-003
	 */
	public function authorLanguage(string $userId): string {
		$user = $this->userManager->get($userId);
		if ($this->l10nFactory === null || $user === null) {
			return AnnouncementTexts::FALLBACK_LANGUAGE;
		}

		$code = WidgetTexts::baseLanguage(code: $this->l10nFactory->getUserLanguage($user));
		if ($code === '') {
			return AnnouncementTexts::FALLBACK_LANGUAGE;
		}

		return $code;
	}//end authorLanguage()
}//end class
