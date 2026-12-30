<?php

/**
 * PermissionServiceDiscussionAccessTest
 *
 * A dashboard's discussion follows the dashboard's own view guard
 * (REQ-LEAF-003): a user with no view access to a dashboard is refused
 * exactly as the dashboard itself refuses them, and losing a share ends
 * the access.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\RoleService;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Who may see the discussion of alice's personal dashboard.
 *
 * @spec openspec/specs/dashboard-talk-leaf/spec.md
 */
#[CoversClass(\OCA\LaunchPad\Service\PermissionService::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Service\GroupDashboardAccess::class)]
class PermissionServiceDiscussionAccessTest extends TestCase {

	/**
	 * The dashboards each user holds a share on, as the share service resolves them.
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $sharesByUser = [];

	/**
	 * Build the permission service around one personal dashboard of alice.
	 *
	 * @return PermissionService
	 */
	private function service(): PermissionService {
		$dashboard = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(7);
		$dashboard->setType(Dashboard::TYPE_USER);
		$dashboard->setUserId('alice');
		$dashboard->setPermissionLevel(Dashboard::PERMISSION_VIEW_ONLY);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->method('find')->willReturn($dashboard);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);

		$templates = $this->createMock(AdminTemplateService::class);
		$templates->method('getUserGroupIdsFor')->willReturn([]);

		$shares = $this->createMock(DashboardShareService::class);
		$shares->method('resolveSharedDashboards')->willReturnCallback(
			fn (string $userId): array => ($this->sharesByUser[$userId] ?? [])
		);

		return new PermissionService(
			dashboardMapper: $dashboards,
			placementMapper: $this->createMock(WidgetPlacementMapper::class),
			settingMapper: $this->createMock(AdminSettingMapper::class),
			shareService: $shares,
			groupManager: $groups,
			adminTemplateService: $templates,
			roleService: $this->createMock(RoleService::class),
		);
	}//end service()

	/**
	 * A user the dashboard is not shared with has no access to it, so the
	 * discussion, which uses this guard, is refused to them too.
	 *
	 * @return void
	 */
	public function testAUserWithoutAShareCannotViewTheDashboard(): void {
		$service = $this->service();

		$this->assertFalse(condition: $service->canViewDashboard(userId: 'bob', dashboardId: 7));
		$this->assertNull(actual: $service->resolveAccessLevel(userId: 'bob', dashboardId: 7));
	}//end testAUserWithoutAShareCannotViewTheDashboard()

	/**
	 * The owner always views their own dashboard.
	 *
	 * @return void
	 */
	public function testTheOwnerCanViewTheDashboard(): void {
		$this->assertTrue(condition: $this->service()->canViewDashboard(userId: 'alice', dashboardId: 7));
	}//end testTheOwnerCanViewTheDashboard()

	/**
	 * A share grants view access, and revoking it takes the access away again.
	 *
	 * @return void
	 */
	public function testARevokedShareEndsViewAccess(): void {
		$service = $this->service();

		$this->sharesByUser['bob'] = [7 => Dashboard::PERMISSION_VIEW_ONLY];
		$this->assertTrue(condition: $service->canViewDashboard(userId: 'bob', dashboardId: 7));

		$this->sharesByUser = [];
		$this->assertFalse(condition: $service->canViewDashboard(userId: 'bob', dashboardId: 7));
	}//end testARevokedShareEndsViewAccess()

	/**
	 * A share on another dashboard grants nothing on this one.
	 *
	 * @return void
	 */
	public function testAShareOnAnotherDashboardGrantsNothing(): void {
		$this->sharesByUser['bob'] = [8 => Dashboard::PERMISSION_FULL];

		$this->assertFalse(condition: $this->service()->canViewDashboard(userId: 'bob', dashboardId: 7));
	}//end testAShareOnAnotherDashboardGrantsNothing()
}//end class
