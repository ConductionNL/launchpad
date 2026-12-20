<?php

/**
 * PermissionServiceAdminTemplateViewTest
 *
 * An admin template the dashboard read shows as itself (personal dashboards
 * off, REQ-TMPL-019) must let its audience read its widgets' data: the live
 * start page answered 403 on every calendar-events, reactions and
 * view-event read because a template belongs to nobody and is never shared.
 * Read access follows the template the user is served (the same picker the
 * dashboard read uses), and never grants editing.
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
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\RoleService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

/**
 * Who may read an admin template's widgets.
 *
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-019
 */
class PermissionServiceAdminTemplateViewTest extends TestCase {

	private PermissionService $service;

	protected function setUp(): void {
		$dashboards = [
			// The default template: handed to everyone without a targeted one.
			1 => $this->template(id: 1, isDefault: 1, targets: []),
			// A template for group "sales" only.
			2 => $this->template(id: 2, isDefault: 0, targets: ['sales']),
			// A second "sales" template: the lower id (2) wins, so this one
			// is served to nobody (REQ-TMPL-021).
			3 => $this->template(id: 3, isDefault: 0, targets: ['sales']),
			// An add-only template for group "desk"; full is never handed out.
			4 => $this->template(id: 4, isDefault: 0, targets: ['desk'], level: Dashboard::PERMISSION_ADD_ONLY),
			5 => $this->template(id: 5, isDefault: 0, targets: ['ops'], level: Dashboard::PERMISSION_FULL),
		];
		$placements = [
			10 => $this->placement(id: 10, dashboardId: 1),
			20 => $this->placement(id: 20, dashboardId: 2),
			30 => $this->placement(id: 30, dashboardId: 3),
		];

		$dashboardMapper = $this->createMock(DashboardMapper::class);
		$dashboardMapper->method('find')->willReturnCallback(
			static fn (int $id): Dashboard => $dashboards[$id] ?? throw new DoesNotExistException(msg: 'no dashboard ' . $id)
		);

		$dashboardMapper->method('findAdminTemplates')->willReturn(array_values($dashboards));
		$dashboardMapper->method('findDefaultTemplate')->willReturn($dashboards[1]);

		$placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$placementMapper->method('find')->willReturnCallback(
			static fn (int $id): WidgetPlacement => $placements[$id] ?? throw new DoesNotExistException(msg: 'no placement ' . $id)
		);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $u): bool => $u === 'ncadmin');

		$templates = $this->createMock(AdminTemplateService::class);
		$templates->method('getUserGroupIdsFor')->willReturnCallback(
			static fn (string $u): array => (['seller' => ['sales'], 'clerk' => ['staff'], 'deskworker' => ['desk'], 'operator' => ['ops']][$u] ?? [])
		);

		$shares = $this->createMock(DashboardShareService::class);
		$shares->method('resolveSharedDashboards')->willReturn([]);

		$this->service = new PermissionService(
			dashboardMapper: $dashboardMapper,
			placementMapper: $placementMapper,
			settingMapper: $this->createMock(AdminSettingMapper::class),
			shareService: $shares,
			groupManager: $groups,
			adminTemplateService: $templates,
			roleService: $this->createMock(RoleService::class),
		);
	}//end setUp()

	public function testAUserWithoutATargetedTemplateReadsTheDefaultOne(): void {
		$this->assertTrue($this->service->canViewDashboard(userId: 'clerk', dashboardId: 1));
		$this->assertTrue($this->service->canViewPlacement(userId: 'clerk', placementId: 10));
		$this->assertSame(Dashboard::PERMISSION_VIEW_ONLY, $this->service->resolveAccessLevel(userId: 'clerk', dashboardId: 1));
	}//end testAUserWithoutATargetedTemplateReadsTheDefaultOne()

	public function testATargetedTemplateIsReadByItsGroupOnly(): void {
		$this->assertTrue($this->service->canViewDashboard(userId: 'seller', dashboardId: 2));
		$this->assertTrue($this->service->canViewPlacement(userId: 'seller', placementId: 20));
		$this->assertFalse($this->service->canViewDashboard(userId: 'clerk', dashboardId: 2));
		$this->assertFalse($this->service->canViewPlacement(userId: 'clerk', placementId: 20));
		$this->assertNull($this->service->resolveAccessLevel(userId: 'clerk', dashboardId: 2));
	}//end testATargetedTemplateIsReadByItsGroupOnly()

	public function testOnlyTheServedTemplateIsReadable(): void {
		// The seller is served template 2, so neither the losing "sales"
		// template nor the default one is theirs to read.
		$this->assertFalse($this->service->canViewDashboard(userId: 'seller', dashboardId: 3));
		$this->assertFalse($this->service->canViewPlacement(userId: 'seller', placementId: 30));
		$this->assertFalse($this->service->canViewDashboard(userId: 'seller', dashboardId: 1));
		$this->assertFalse($this->service->canViewPlacement(userId: 'seller', placementId: 10));
	}//end testOnlyTheServedTemplateIsReadable()

	public function testTheServedLevelIsTheTemplatesOwnButNeverFull(): void {
		$this->assertSame(Dashboard::PERMISSION_ADD_ONLY, $this->service->resolveAccessLevel(userId: 'deskworker', dashboardId: 4));
		$this->assertSame(Dashboard::PERMISSION_VIEW_ONLY, $this->service->resolveAccessLevel(userId: 'operator', dashboardId: 5));
	}//end testTheServedLevelIsTheTemplatesOwnButNeverFull()

	public function testANextcloudAdminReadsEveryTemplate(): void {
		$this->assertTrue($this->service->canViewDashboard(userId: 'ncadmin', dashboardId: 2));
		$this->assertTrue($this->service->canViewPlacement(userId: 'ncadmin', placementId: 20));
		$this->assertTrue($this->service->canViewDashboard(userId: 'ncadmin', dashboardId: 3));
	}//end testANextcloudAdminReadsEveryTemplate()

	public function testReadingATemplateGrantsNoEdit(): void {
		foreach (['clerk' => [1, 10], 'deskworker' => [4, null], 'operator' => [5, null]] as $user => [$dashboardId, $placementId]) {
			$this->assertFalse($this->service->canEditDashboard(userId: $user, dashboardId: $dashboardId), $user);
			$this->assertFalse($this->service->canAddWidget(userId: $user, dashboardId: $dashboardId), $user);
			$this->assertFalse($this->service->canEditDashboardMetadata(userId: $user, dashboardId: $dashboardId), $user);
			if ($placementId !== null) {
				$this->assertFalse($this->service->canStyleWidget(userId: $user, placementId: $placementId), $user);
				$this->assertFalse($this->service->canRemoveWidget(userId: $user, placementId: $placementId), $user);
			}
		}
	}//end testReadingATemplateGrantsNoEdit()

	public function testOnlyANextcloudAdminEditsATemplate(): void {
		$this->assertTrue($this->service->canEditDashboard(userId: 'ncadmin', dashboardId: 2));
		$this->assertTrue($this->service->canAddWidget(userId: 'ncadmin', dashboardId: 2));
	}//end testOnlyANextcloudAdminEditsATemplate()

	public function testAnUnknownDashboardStaysRefused(): void {
		$this->assertFalse($this->service->canViewDashboard(userId: 'ncadmin', dashboardId: 99));
	}//end testAnUnknownDashboardStaysRefused()

	/**
	 * An admin template; its owner is null, as stored.
	 *
	 * @param int          $id        The id.
	 * @param int          $isDefault 1 for the default template.
	 * @param list<string> $targets   Its target groups.
	 * @param string       $level     Its permission level.
	 *
	 * @return Dashboard
	 */
	private function template(int $id, int $isDefault, array $targets, string $level=Dashboard::PERMISSION_VIEW_ONLY): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$dashboard->setIsDefault($isDefault);
		$dashboard->setTargetGroups(json_encode($targets));
		$dashboard->setPermissionLevel($level);
		return $dashboard;
	}//end template()

	/**
	 * A placement on a dashboard.
	 *
	 * @param int $id          The id.
	 * @param int $dashboardId The dashboard.
	 *
	 * @return WidgetPlacement
	 */
	private function placement(int $id, int $dashboardId): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setDashboardId($dashboardId);
		return $placement;
	}//end placement()
}//end class
