<?php

/**
 * CatalogueManagerGroup
 *
 * The group whose members also hear about app requests.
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
 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/tasks.md#task-5
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCP\IGroupManager;

/**
 * Reads and stores the catalogue manager group.
 *
 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/tasks.md#task-5
 */
class CatalogueManagerGroup {
	/**
	 * Constructor.
	 *
	 * @param AdminSettingMapper $settingMapper The setting store.
	 * @param IGroupManager      $groupManager  Tells whether a group exists.
	 */
	public function __construct(
		private readonly AdminSettingMapper $settingMapper,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The group whose members also hear about requests, or ''.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/tasks.md#task-5
	 */
	public function get(): string {
		return (string)($this->settingMapper->getValue(key: CatalogueService::MANAGER_GROUP_SETTING, default: '') ?? '');
	}//end get()

	/**
	 * Set the group whose members also hear about requests; '' for none.
	 *
	 * @param string $groupId The group id.
	 *
	 * @return string The stored group id.
	 *
	 * @throws InvalidArgumentException When the group does not exist.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/tasks.md#task-5
	 */
	public function set(string $groupId): string {
		$groupId = trim(string: $groupId);
		if ($groupId !== '' && $this->groupManager->groupExists(gid: $groupId) === false) {
			throw new InvalidArgumentException(message: 'There is no such group.');
		}

		$this->settingMapper->setSetting(key: CatalogueService::MANAGER_GROUP_SETTING, value: $groupId);

		return $groupId;
	}//end set()
}//end class
