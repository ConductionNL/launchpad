<?php

/**
 * AnnouncementManagers
 *
 * Who may manage announcements (announcements REQ-ANN-001, admin-settings
 * REQ-ADM-034): a Nextcloud administrator, a delegated Launchpad
 * administrator ({@see LaunchPadAdmin}) and a person to whom Nextcloud's admin
 * delegation gives the announcements setting
 * ({@see LaunchPadAnnouncementsAdmin}). Nextcloud's delegation is the one
 * authority; the server checks it before every management operation.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\AdminSettingKey;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\SettingDelegations;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCA\LaunchPad\Settings\LaunchPadAnnouncementsAdmin;
use OCP\IUserManager;

/**
 * Answers whether a user manages announcements.
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */
class AnnouncementManagers {
	/**
	 * Constructor.
	 *
	 * @param IUserManager         $userManager     Finds the user.
	 * @param SettingDelegations   $delegations     Which groups Nextcloud's admin delegation gave a setting.
	 * @param AdminSettingMapper   $settings        Reads the former editor groups.
	 * @param AdminTemplateService $userGroups      The user's groups.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly SettingDelegations $delegations,
		private readonly AdminSettingMapper $settings,
		private readonly AdminTemplateService $userGroups,
	) {
	}//end __construct()

	/**
	 * Whether a user manages announcements.
	 *
	 * @param string $userId The user.
	 *
	 * @return bool True for a holder of either Launchpad setting, or a member of a former editor group.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	public function manages(string $userId): bool {
		$user = $this->userManager->get($userId);
		if ($user === null) {
			return false;
		}

		// The delegation rows Nextcloud's own check reads, for the two settings: asking
		// IManager::getAllowedAdminSettings() builds every app's admin settings class
		// on each call (~5 ms per page render). Neither setting is a sub-admin setting,
		// so a sub-admin holds them only by delegation too.
		$groupIds = $this->userGroups->getUserGroupIdsFor($userId);
		if ($this->delegations->anyGiven(groupIds: $groupIds, classes: [LaunchPadAdmin::class, LaunchPadAnnouncementsAdmin::class]) === true) {
			return true;
		}

		$editors = $this->settings->getValue(key: AdminSettingKey::ANNOUNCEMENT_EDITOR_GROUPS->value, default: []);
		if (is_array($editors) === false || $editors === []) {
			return false;
		}

		return array_intersect($editors, $groupIds) !== [];
	}//end manages()
}//end class
