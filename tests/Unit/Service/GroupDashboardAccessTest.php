<?php

/**
 * GroupDashboardAccessTest
 *
 * Who reaches and edits a group-shared dashboard (REQ-DASH-014, REQ-PERM-012).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\GroupDashboardAccess;
use OCA\LaunchPad\Service\RoleService;
use OCP\IGroupManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class GroupDashboardAccessTest extends TestCase {

	/** @var IGroupManager&MockObject */
	private IGroupManager $groupManager;

	/** @var AdminTemplateService&MockObject */
	private AdminTemplateService $templates;

	/** @var RoleService&MockObject */
	private RoleService $roles;

	private GroupDashboardAccess $access;

	protected function setUp(): void {
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->templates = $this->createMock(AdminTemplateService::class);
		$this->roles = $this->createMock(RoleService::class);
		$this->access = new GroupDashboardAccess(
			groupManager: $this->groupManager,
			adminTemplateService: $this->templates,
			roleService: $this->roles
		);
	}

	private function dashboard(string $groupId, string $level = Dashboard::PERMISSION_VIEW_ONLY): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setGroupId($groupId);
		$dashboard->setPermissionLevel($level);

		return $dashboard;
	}

	/** The default group and an empty group never count as managed by a group admin. */
	public function testDefaultAndEmptyGroupAreNeverManaged(): void {
		$this->assertFalse($this->access->managesGroup(userId: 'u', groupId: ''));
		$this->assertFalse($this->access->managesGroup(userId: 'u', groupId: Dashboard::DEFAULT_GROUP_ID));
		$this->assertFalse($this->access->managesGroup(userId: 'u', groupId: 'team'));
	}

	/** A Nextcloud admin may rename group dashboards, a plain member may not. */
	public function testAdministersDashboardsFollowsAdminRoles(): void {
		$this->groupManager->method('isAdmin')->willReturnMap([['root', true], ['bob', false]]);
		$this->roles->method('isAdmin')->willReturn(false);

		$this->assertTrue($this->access->administersDashboards(userId: 'root'));
		$this->assertFalse($this->access->administersDashboards(userId: 'bob'));
	}

	/** A member who edits gets full, a viewer of an add-only row keeps add_only, anyone else reads view_only. */
	public function testPermissionLevelByEditorAndRowLevel(): void {
		$this->groupManager->method('isAdmin')->willReturnMap([['root', true], ['bob', false]]);
		$this->roles->method('isAdmin')->willReturn(false);
		$this->roles->method('isEditorOrHigher')->willReturn(false);

		$addOnly = $this->dashboard('team', Dashboard::PERMISSION_ADD_ONLY);
		$this->assertSame(Dashboard::PERMISSION_FULL, $this->access->permissionLevel(dashboard: $addOnly, userId: 'root'));
		$this->assertSame(Dashboard::PERMISSION_ADD_ONLY, $this->access->permissionLevel(dashboard: $addOnly, userId: 'bob'));
		$this->assertSame(Dashboard::PERMISSION_VIEW_ONLY, $this->access->permissionLevel(dashboard: $addOnly, userId: null));
	}

	/** The default group reaches everyone; another group reaches its members and admins only. */
	public function testReachesDefaultGroupMembersAndAdmins(): void {
		$this->groupManager->method('isAdmin')->willReturnMap([['root', true], ['bob', false], ['eve', false]]);
		$this->roles->method('isAdmin')->willReturn(false);
		$this->templates->method('getUserGroupIdsFor')->willReturnMap([['bob', ['team']], ['eve', ['other']], ['root', []]]);

		$this->assertTrue($this->access->reaches(userId: 'eve', dashboard: $this->dashboard(Dashboard::DEFAULT_GROUP_ID)));
		$this->assertTrue($this->access->reaches(userId: 'bob', dashboard: $this->dashboard('team')));
		$this->assertTrue($this->access->reaches(userId: 'root', dashboard: $this->dashboard('team')));
		$this->assertFalse($this->access->reaches(userId: 'eve', dashboard: $this->dashboard('team')));
	}

}
