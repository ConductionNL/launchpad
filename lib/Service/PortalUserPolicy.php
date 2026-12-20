<?php

/**
 * PortalUserPolicy
 *
 * Whether a user only signs in to a portal and therefore gets no Launchpad
 * dashboard (REQ-DASH-041).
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * A portal-only user is one whose every group is listed in the app config
 * `portal_groups` (a JSON list of group ids, empty by default) and who is
 * not an administrator. Configuration, never a hard-coded group name: an
 * admin lists the portal's resident or client groups there
 * (`occ config:app:set launchpad portal_groups --value='["portal-residents"]'`).
 *
 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/dashboards/spec.md#requirement-req-dash-041-portal-only-users-get-no-launchpad-dashboard
 */
class PortalUserPolicy {
	/**
	 * The app config key holding the portal groups.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'portal_groups';

	/**
	 * Constructor
	 *
	 * @param IAppConfig           $appConfig    The app config.
	 * @param IGroupManager        $groupManager Answers whether the user is an admin.
	 * @param AdminTemplateService $groups       The user's groups (the one place that reads them, REQ-TMPL-013).
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IGroupManager $groupManager,
		private readonly AdminTemplateService $groups,
	) {
	}//end __construct()

	/**
	 * Whether the user only signs in to a portal.
	 *
	 * @param string $userId The user.
	 *
	 * @return bool True when every group of theirs is a portal group and they are no admin.
	 *
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-5
	 */
	public function isPortalOnly(string $userId): bool {
		$portalGroups = $this->portalGroups();
		if ($portalGroups === [] || $this->groupManager->isAdmin(userId: $userId) === true) {
			return false;
		}

		$groups = $this->groups->getUserGroupIdsFor(userId: $userId);
		return $groups !== [] && array_diff($groups, $portalGroups) === [];
	}//end isPortalOnly()

	/**
	 * The configured portal groups.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-5
	 */
	public function portalGroups(): array {
		$decoded = json_decode(
			$this->appConfig->getValueString(app: Application::APP_ID, key: self::CONFIG_KEY, default: '[]'),
			true
		);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_filter($decoded, static fn ($group): bool => is_string($group) === true && $group !== ''));
	}//end portalGroups()
}//end class
