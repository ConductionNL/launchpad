<?php

/**
 * AdminApiReads
 *
 * The API reads the admin settings page makes as it mounts (the settings, the
 * footer settings, where the former organisation menu went, the group
 * dashboards of every curated group, the setup wizard's state and the admin
 * tour's two preferences), answered while the page renders so the page
 * carries them in its initial state instead of the browser asking for each.
 *
 * @category  Settings
 * @package   OCA\LaunchPad\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-12-admin-page-carries-its-first-reads/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Settings;

use OCA\LaunchPad\Controller\AdminController;
use OCA\LaunchPad\Controller\AdminOrgNavigationController;
use OCA\LaunchPad\Controller\CarriedApiRead;
use OCA\LaunchPad\Controller\DashboardApiController;
use OCA\LaunchPad\Controller\PreferencesController;
use OCP\AppFramework\Http;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Answers the admin page's first API reads in-process, through the controller
 * actions the browser would call. The settings, the wizard state and the footer
 * settings are only read for a viewer who holds the Launchpad admin setting, the check
 * `#[AuthorizedAdminSetting(LaunchPadAdmin::class)]` makes on those routes
 * before the action runs; every other check is in the actions themselves.
 *
 * @spec openspec/changes/archive/2026-12-12-admin-page-carries-its-first-reads/specs/admin-settings/spec.md
 */
class AdminApiReads {

	/**
	 * The admin tour's preferences the page reads (src/utils/adminWalkthrough.js).
	 */
	public const TOUR_PREFERENCES = ['admin-walkthrough-completed-version', 'admin-walkthrough-paused-version'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The app container; a controller is
	 *                                      built only when its read is made.
	 * @param AdminPageAccess    $access    Whether the viewer holds the admin setting.
	 * @param LoggerInterface    $logger    Logs a read that failed.
	 *
	 * @spec openspec/changes/archive/2026-12-12-admin-page-carries-its-first-reads/specs/admin-settings/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly AdminPageAccess $access,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The reads, as `[{path, params, data}]`. A read that is refused, fails or
	 * answers anything but 200 is left out, so the browser asks for it and
	 * meets the same answer.
	 *
	 * @param list<string> $configuredGroups The curated groups, in the admin's order.
	 *
	 * @return list<array{path: string, params: array<string, mixed>, data: mixed, status?: int}> The reads.
	 *
	 * @spec openspec/changes/archive/2026-12-12-admin-page-carries-its-first-reads/specs/admin-settings/spec.md
	 */
	public function firstLoad(array $configuredGroups): array {
		$carry = new CarriedApiRead(logger: $this->logger);
		$reads = [];
		if ($this->access->allows() === true) {
			$admin   = fn (): AdminController => $this->container->get(AdminController::class);
			$reads[] = $carry->read(
				request: ['path' => '/api/admin/settings'],
				read: fn (): mixed => $admin()->getSettings()
			);
			$reads[] = $carry->read(
				request: ['path' => '/api/admin/setup-wizard/state'],
				read: fn (): mixed => $admin()->getWizardState()
			);
			$reads[] = $carry->read(
				request: ['path' => '/api/admin/footer-settings'],
				read: fn (): mixed => $admin()->getFooterSettings()
			);
		}

		// The former organisation menu answers 410 Gone, naming where it went; the page reads that answer.
		$reads[] = $carry->read(
			request: ['path' => '/api/admin/org-navigation'],
			read: fn (): mixed => $this->container->get(AdminOrgNavigationController::class)->getOrgNavigation(),
			statuses: [Http::STATUS_GONE]
		);

		foreach (self::groupIds(configured: $configuredGroups) as $groupId) {
			$reads[] = $carry->read(
				request: ['path' => '/api/dashboards/group/'.rawurlencode($groupId)],
				read: fn (): mixed => $this->container->get(DashboardApiController::class)->listGroup(groupId: $groupId)
			);
		}

		foreach (self::TOUR_PREFERENCES as $key) {
			$reads[] = $carry->read(
				request: ['path' => '/api/preferences/'.$key],
				read: fn (): mixed => $this->container->get(PreferencesController::class)->getPreference(key: $key)
			);
		}

		return array_values(array_filter($reads, static fn (?array $read): bool => $read !== null));
	}//end firstLoad()

	/**
	 * The groups whose dashboards the page lists, as AdminSettings.vue
	 * `resolveAdminGroupIds()` picks them: the curated groups with `default`
	 * first when it is missing, or `default` alone.
	 *
	 * @param list<string> $configured The curated groups.
	 *
	 * @return list<string> The group ids.
	 *
	 * @spec openspec/changes/archive/2026-12-12-admin-page-carries-its-first-reads/specs/admin-settings/spec.md
	 */
	public static function groupIds(array $configured): array {
		if ($configured === []) {
			return ['default'];
		}

		if (in_array('default', $configured, true) === true) {
			return $configured;
		}

		return ['default', ...$configured];
	}//end groupIds()
}//end class
