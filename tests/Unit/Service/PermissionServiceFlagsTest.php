<?php

/**
 * PermissionService multiple-dashboards flag test
 *
 * Pins the global multiple-dashboards flag: allowed unless an
 * administrator switched it off.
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
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\RoleService;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\PermissionService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\GroupDashboardAccess::class)]
class PermissionServiceFlagsTest extends TestCase {

	private AdminSettingMapper&MockObject $settings;

	private DashboardMapper&MockObject $dashboards;

	private WidgetPlacementMapper&MockObject $placements;

	private PermissionService $service;

	protected function setUp(): void {
		$this->settings   = $this->createMock(AdminSettingMapper::class);
		$this->dashboards = $this->createMock(DashboardMapper::class);
		$this->placements = $this->createMock(WidgetPlacementMapper::class);

		$this->service = new PermissionService(
			dashboardMapper: $this->dashboards,
			placementMapper: $this->placements,
			settingMapper: $this->settings,
			shareService: $this->createMock(DashboardShareService::class),
			groupManager: $this->createMock(IGroupManager::class),
			adminTemplateService: $this->createMock(AdminTemplateService::class),
			roleService: $this->createMock(RoleService::class),
		);
	}//end setUp()

	public function testMultipleDashboardsFollowTheSettingAndDefaultToAllowed(): void {
		$stored = [];
		$this->settings->method('getValue')->willReturnCallback(
			static function (string $key, mixed $default = null) use (&$stored): mixed {
				return $stored[$key] ?? $default;
			}
		);

		$this->assertTrue($this->service->canHaveMultipleDashboards());

		$stored['allow_multiple_dashboards'] = '0';
		$this->assertFalse($this->service->canHaveMultipleDashboards());

		$stored['allow_multiple_dashboards'] = '1';
		$this->assertTrue($this->service->canHaveMultipleDashboards());
	}//end testMultipleDashboardsFollowTheSettingAndDefaultToAllowed()
}//end class
