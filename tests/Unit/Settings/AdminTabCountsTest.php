<?php

/**
 * AdminTabCountsTest
 *
 * The admin page's tab pills count the rows each held tab lists, and a count
 * that cannot be read is left out.
 *
 * @category  Tests
 * @package   OCA\LaunchPad\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-admin-settings-ui-req-aset-008
 */

declare(strict_types=1);

namespace Unit\Settings;

use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Db\AnnouncementMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\KioskPlaylist;
use OCA\LaunchPad\Db\KioskPlaylistMapper;
use OCA\LaunchPad\Db\RoleFeaturePermission;
use OCA\LaunchPad\Db\RoleFeaturePermissionMapper;
use OCA\LaunchPad\Settings\AdminTabCounts;
use OCA\LaunchPad\Settings\AdminTabCountSources;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for {@see AdminTabCounts}.
 */
class AdminTabCountsTest extends TestCase {
	/**
	 * @var AnnouncementMapper&MockObject
	 */
	private AnnouncementMapper $announcements;

	/**
	 * @var DashboardMapper&MockObject
	 */
	private DashboardMapper $dashboards;

	/**
	 * @var RoleFeaturePermissionMapper&MockObject
	 */
	private RoleFeaturePermissionMapper $roleRules;

	/**
	 * @var KioskPlaylistMapper&MockObject
	 */
	private KioskPlaylistMapper $playlists;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the counter with mocked mappers.
	 *
	 * @return AdminTabCounts
	 */
	private function counter(): AdminTabCounts {
		$this->announcements = $this->createMock(originalClassName: AnnouncementMapper::class);
		$this->dashboards    = $this->createMock(originalClassName: DashboardMapper::class);
		$this->roleRules     = $this->createMock(originalClassName: RoleFeaturePermissionMapper::class);
		$this->playlists     = $this->createMock(originalClassName: KioskPlaylistMapper::class);
		$this->logger        = $this->createMock(originalClassName: LoggerInterface::class);

		return new AdminTabCounts(
			sources: new AdminTabCountSources(
				announcements: $this->announcements,
				dashboards: $this->dashboards,
				roleRules: $this->roleRules,
				playlists: $this->playlists,
			),
			logger: $this->logger,
		);
	}//end counter()

	/**
	 * Each held tab gets the number of rows it lists.
	 *
	 * @return void
	 */
	public function testEveryHeldTabGetsItsRowCount(): void {
		$counter = $this->counter();
		$this->announcements->method('findLive')->willReturn([new Announcement(), new Announcement()]);
		$this->dashboards->method('findAdminTemplates')->willReturn([new Dashboard(), new Dashboard(), new Dashboard()]);
		$this->roleRules->method('findAll')->willReturn([new RoleFeaturePermission()]);

		$this->assertSame(
			expected: ['announcements' => 2, 'templates' => 3, 'roles-permissions' => 1],
			actual: $counter->counts(tabs: ['general', 'announcements', 'templates', 'roles-permissions', 'sharing'])
		);
	}//end testEveryHeldTabGetsItsRowCount()

	/**
	 * A tab the viewer does not hold is not counted.
	 *
	 * @return void
	 */
	public function testATabNotHeldIsNotCounted(): void {
		$counter = $this->counter();
		$this->dashboards->expects($this->never())->method('findAdminTemplates');
		$this->roleRules->expects($this->never())->method('findAll');
		$this->announcements->method('findLive')->willReturn([]);

		$this->assertSame(expected: ['announcements' => 0], actual: $counter->counts(tabs: ['announcements']));
	}//end testATabNotHeldIsNotCounted()

	/**
	 * A count that fails is left out and logged; the others stay.
	 *
	 * @return void
	 */
	public function testAFailingCountIsLeftOut(): void {
		$counter = $this->counter();
		$this->announcements->method('findLive')->willThrowException(new RuntimeException('no table'));
		$this->roleRules->method('findAll')->willReturn([]);
		$this->logger->expects($this->once())->method('warning');

		$this->assertSame(
			expected: ['roles-permissions' => 0],
			actual: $counter->counts(tabs: ['announcements', 'roles-permissions'])
		);
	}//end testAFailingCountIsLeftOut()

	/**
	 * The Kiosk pill counts the playlists made on the tab, not the screen links.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
	 */
	public function testTheKioskPillCountsThePlaylistsNotTheScreenLinks(): void {
		$counter = $this->counter();
		$lobby   = new KioskPlaylist();
		$hall    = new KioskPlaylist();
		$screen  = new KioskPlaylist();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- Entity setters resolve via __call.
		$screen->setScreenDashboardUuid('dash-kantine');
		$this->playlists->method('findAllActive')->willReturn([$lobby, $screen, $hall]);

		$this->assertSame(expected: ['kiosk' => 2], actual: $counter->counts(tabs: ['kiosk']));
		$this->assertSame(expected: [], actual: $counter->counts(tabs: ['general']));
	}//end testTheKioskPillCountsThePlaylistsNotTheScreenLinks()
}//end class
