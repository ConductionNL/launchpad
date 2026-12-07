<?php

/**
 * DemoSeedPreferences
 *
 * The per-user LaunchPad preferences a demo seed sets: which dashboard
 * opens first, and whether the getting-started tour was seen.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCP\IConfig;

/**
 * Set and clear the demo users' LaunchPad preferences.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class DemoSeedPreferences {
	/**
	 * The user preference that records which version of the getting-started
	 * tour a user completed (manifest `walkthrough.completionConfigKey`, stored
	 * by PreferencesController with its `pref_` prefix). The controller keeps
	 * only `[a-z0-9-]` of the key (PreferenceKey::stored()), so the
	 * underscores of `walkthrough_completed_version` are not in the stored
	 * name; with them the seeded mark was never read and every demo user met
	 * the tour.
	 *
	 * @var string
	 *
	 * @spec openspec/changes/shell-boot-reads-from-initial-state/tasks.md#task-1
	 */
	public const WALKTHROUGH_PREF_KEY = 'pref_walkthroughcompletedversion';

	/**
	 * The user preference holding the dashboard that opens first; the key the
	 * dashboard resolver reads as its pinned default.
	 *
	 * @var string
	 */
	public const DEFAULT_DASHBOARD_PREF_KEY = 'default_dashboard_uuid';

	/**
	 * The user preference holding the dashboard opened last.
	 *
	 * @var string
	 */
	public const ACTIVE_DASHBOARD_PREF_KEY = 'active_dashboard_uuid';

	/**
	 * Constructor.
	 *
	 * @param IConfig $config The user preferences.
	 */
	public function __construct(
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * Make a dashboard the one that opens first for a user.
	 *
	 * @param string $userId The user.
	 * @param string $uuid   The dashboard UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function setDefaultDashboard(string $userId, string $uuid): void {
		$this->config->setUserValue($userId, Application::APP_ID, self::DEFAULT_DASHBOARD_PREF_KEY, $uuid);
	}//end setDefaultDashboard()

	/**
	 * Record that a user has seen the getting-started tour, so it does not
	 * cover the demo dashboards.
	 *
	 * @param string $userId  The user.
	 * @param string $version The tour version seen.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function markTourSeen(string $userId, string $version): void {
		$this->config->setUserValue($userId, Application::APP_ID, self::WALKTHROUGH_PREF_KEY, $version);
	}//end markTourSeen()

	/**
	 * Record that a user has seen the tour of `version`, unless they already
	 * saw a newer one: a seed never sends a reader back to an older tour.
	 *
	 * @param string $userId  The user.
	 * @param string $version The tour version seen.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-a-demo-seed-marks-the-current-tour-seen-for-its-whole-cast
	 */
	public function markTourSeenAtLeast(string $userId, string $version): void {
		$current = $this->config->getUserValue($userId, Application::APP_ID, self::WALKTHROUGH_PREF_KEY, '');
		if (is_numeric($current) === true && is_numeric($version) === true && (float)$current >= (float)$version) {
			return;
		}

		$this->markTourSeen(userId: $userId, version: $version);
	}//end markTourSeenAtLeast()

	/**
	 * Set organisation-wide dashboards aside for a user, so they do not
	 * open for that user and do not cover the first-visit empty state.
	 * Nothing is deleted: the dashboards stay for everyone else.
	 *
	 * @param string             $userId The user.
	 * @param array<int, string> $uuids  The dashboard UUIDs; none clears the list.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function hideDashboards(string $userId, array $uuids): void {
		if ($uuids === []) {
			$this->config->deleteUserValue($userId, Application::APP_ID, DashboardService::HIDDEN_DASHBOARDS_PREF_KEY);
			return;
		}

		$this->config->setUserValue(
			$userId,
			Application::APP_ID,
			DashboardService::HIDDEN_DASHBOARDS_PREF_KEY,
			(string)json_encode(value: array_values(array: $uuids))
		);
	}//end hideDashboards()

	/**
	 * Clear a user's dashboard choices and tour progress.
	 *
	 * @param string $userId The user.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function clear(string $userId): void {
		$keys = [
			self::DEFAULT_DASHBOARD_PREF_KEY,
			self::ACTIVE_DASHBOARD_PREF_KEY,
			self::WALKTHROUGH_PREF_KEY,
			DashboardService::HIDDEN_DASHBOARDS_PREF_KEY,
		];
		foreach ($keys as $key) {
			$this->config->deleteUserValue($userId, Application::APP_ID, $key);
		}
	}//end clear()
}//end class
