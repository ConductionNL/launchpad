<?php

/**
 * AdminTabCounts
 *
 * The numbers on the admin page's tab pills (board LpBeheerAlgemeen and the
 * other LpBeheer* boards: Announcements 4, Templates 4, Roles 4). Each pill
 * counts the rows its tab lists: the live announcements, the admin dashboard
 * templates, the role widget rules and the kiosk playlists (not the screen
 * links, board LpBeheerKiosk). Only tabs the viewer holds get a
 * number, and a count that cannot be read is left out, so a failing table
 * never breaks the page.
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

use DateTime;
use OCA\LaunchPad\Db\KioskPlaylist;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Counts the rows behind the admin page's tab pills.
 */
class AdminTabCounts {
	/**
	 * Constructor.
	 *
	 * @param AdminTabCountSources $sources The tables the pills count.
	 * @param LoggerInterface      $logger  Where a failed count is noted.
	 *
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
	 */
	public function __construct(
		private readonly AdminTabCountSources $sources,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The pill number per held tab id, for the tabs that show one.
	 *
	 * @param string[] $tabs The tab ids the viewer holds.
	 *
	 * @return array<string, int> Tab id to count.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-admin-settings-ui-req-aset-008
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
	 */
	public function counts(array $tabs): array {
		$readers = [
			'announcements'     => fn (): int => count($this->sources->announcements->findLive(now: new DateTime())),
			'templates'         => fn (): int => count($this->sources->dashboards->findAdminTemplates()),
			'roles-permissions' => fn (): int => count($this->sources->roleRules->findAll()),
			// Board LpBeheerKiosk: the playlists made on the tab, not the screen links.
			'kiosk'             => fn (): int => count(
				array_filter(
					array: $this->sources->playlists->findAllActive(),
					callback: static fn (KioskPlaylist $playlist): bool => $playlist->getScreenDashboardUuid() === null
				)
			),
		];

		$counts = [];
		foreach ($readers as $tab => $read) {
			if (in_array(needle: $tab, haystack: $tabs, strict: true) === false) {
				continue;
			}

			try {
				$counts[$tab] = $read();
			} catch (Throwable $e) {
				$this->logger->warning(
					message: 'LaunchPad admin tab count failed',
					context: ['tab' => $tab, 'exception' => $e]
				);
			}
		}

		return $counts;
	}//end counts()
}//end class
