<?php

/**
 * AdminTabCountSources
 *
 * The tables the admin page's tab pills count: the announcements, the
 * dashboards (admin templates), the role widget rules and the kiosk
 * playlists. One value object, so AdminTabCounts takes its sources and its
 * logger and nothing else.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-admin-settings-ui-req-aset-008
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Settings;

use OCA\LaunchPad\Db\AnnouncementMapper;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\KioskPlaylistMapper;
use OCA\LaunchPad\Db\RoleFeaturePermissionMapper;

/**
 * The mappers behind the admin tab pills.
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
 */
final class AdminTabCountSources {
	/**
	 * Constructor.
	 *
	 * @param AnnouncementMapper          $announcements The announcements.
	 * @param DashboardMapper             $dashboards    The dashboards (admin templates).
	 * @param RoleFeaturePermissionMapper $roleRules     The role widget rules.
	 * @param KioskPlaylistMapper         $playlists     The kiosk playlists and screen links.
	 */
	public function __construct(
		public readonly AnnouncementMapper $announcements,
		public readonly DashboardMapper $dashboards,
		public readonly RoleFeaturePermissionMapper $roleRules,
		public readonly KioskPlaylistMapper $playlists,
	) {
	}//end __construct()
}//end class
