<?php

/**
 * LaunchPadAdminDelegation
 *
 * Whether LaunchPad's admin settings are delegated to a user.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/shell-boot-reads-from-initial-state/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Db\SettingDelegations;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Answers whether a non-admin passes `#[AuthorizedAdminSetting(LaunchPadAdmin)]`:
 * Nextcloud lets a user through when an admin delegated that setting to one
 * of their groups.
 *
 * @spec openspec/changes/shell-boot-reads-from-initial-state/tasks.md#task-1
 */
class LaunchPadAdminDelegation {
	/**
	 * Constructor.
	 *
	 * @param IUserManager         $userManager  Resolves the user.
	 * @param IGroupManager        $groupManager Administrators.
	 * @param AdminTemplateService $userGroups   The user's groups.
	 * @param SettingDelegations   $delegations  Which groups Nextcloud's admin delegation gave a setting.
	 *
	 * @spec openspec/changes/shell-boot-reads-from-initial-state/tasks.md#task-1
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
		private readonly AdminTemplateService $userGroups,
		private readonly SettingDelegations $delegations,
	) {
	}//end __construct()

	/**
	 * Whether LaunchPad's admin settings are delegated to the user.
	 *
	 * @param string $userId The user's uid.
	 *
	 * @return bool True when the user may use them.
	 *
	 * @spec openspec/changes/shell-boot-reads-from-initial-state/tasks.md#task-1
	 */
	public function isDelegated(string $userId): bool {
		$user = $this->userManager->get($userId);
		if ($user === null) {
			return false;
		}

		// An administrator holds every admin setting. For anyone else, the delegation
		// rows Nextcloud's own check reads: asking IManager::getAllowedAdminSettings()
		// builds every app's admin settings class on each call (~7 ms per page render).
		// LaunchPadAdmin is not a sub-admin setting, so only delegation gives it.
		if ($this->groupManager->isAdmin($userId) === true) {
			return true;
		}

		return $this->delegations->anyGiven(groupIds: $this->userGroups->getUserGroupIdsFor($userId), classes: [LaunchPadAdmin::class]);
	}//end isDelegated()
}//end class
