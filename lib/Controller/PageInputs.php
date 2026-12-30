<?php

/**
 * PageInputs
 *
 * Pure helpers that shape the inputs of the workspace page: the dashboard
 * descriptors the frontend lists and the viewer's timezone.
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
 * @spec openspec/specs/runtime-shell/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Db\Dashboard;
use OCP\IConfig;

/**
 * Shapes the workspace page inputs.
 */
final class PageInputs {

	/**
	 * Split the visible dashboards into the group and the user descriptor lists.
	 *
	 * Dashboard entity has no icon column today, so an empty string keeps the
	 * frontend descriptor shape (REQ-INIT-002). A user dashboard carries no
	 * source key; every other source stays on its descriptor.
	 *
	 * @param array<int, array{dashboard: Dashboard, source: string}> $visible The visible entries.
	 *
	 * @return array{group: list<array<string, string>>, user: list<array<string, string>>}
	 *
	 * @spec openspec/specs/initial-state-contract/spec.md
	 */
	public static function splitDescriptors(array $visible): array {
		$groupDashboards = [];
		$userDashboards = [];
		foreach ($visible as $entry) {
			$dashboard = $entry['dashboard'];
			$descriptor = [
				'id' => (string)$dashboard->getUuid(),
				'name' => (string)$dashboard->getName(),
				'icon' => '',
				'source' => $entry['source'],
			];

			if ($entry['source'] === Dashboard::SOURCE_USER) {
				unset($descriptor['source']);
				$userDashboards[] = $descriptor;
				continue;
			}

			$groupDashboards[] = $descriptor;
		}

		return [
			'group' => $groupDashboards,
			'user' => $userDashboards,
		];
	}//end splitDescriptors()

	/**
	 * The user's Nextcloud timezone, the one the clock and weather widgets show (REQ-CLOCK-002).
	 *
	 * @param IConfig|null $config The Nextcloud config, or null when unavailable.
	 * @param string       $userId The user, or '' when nobody is logged in.
	 *
	 * @return string The IANA timezone name, or '' when it is unknown.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md
	 */
	public static function userTimezone(?IConfig $config, string $userId): string {
		if ($userId === '' || $config === null) {
			return '';
		}

		return $config->getUserValue(userId: $userId, appName: 'core', key: 'timezone', default: '');
	}//end userTimezone()
}//end class
