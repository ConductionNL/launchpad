<?php

/**
 * PermissionServiceGroupAdminTest
 *
 * Who may edit a group dashboard (REQ-DASH-014): Nextcloud admins and the
 * Nextcloud group admins (subadmins) of the dashboard's own group get
 * `full`, a group admin of another group and a plain member keep the row's
 * `add_only` or read `view_only`, and the default group, which reaches
 * everyone, is managed by admins only. The level the dashboard envelope
 * reports (DashboardResolver::buildResult) is the level the write checks
 * enforce, so the page and the API agree.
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
use OCA\LaunchPad\Service\AccessPolicies;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardResolver;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\GroupAdminPolicy;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\RoleService;
use OCP\Group\ISubAdmin;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Mirrors the constructor.
 */
class PermissionServiceGroupAdminTest extends TestCase {

	private const TEAM_DASHBOARD = 20;

	private const DEFAULT_DASHBOARD = 21;

	/**
	 * Group memberships per user.
	 *
	 * @var array<string, list<string>>
	 */
	private const MEMBERSHIPS = [
		'sysadmin' => ['admin'],
		'teamlead' => ['team'],
		'salesLead' => ['sales'],
		'member' => ['team'],
	];

	/**
	 * The groups each user administers as a Nextcloud group admin.
	 *
	 * @var array<string, list<string>>
	 */
	private const SUBADMIN_OF = [
		'teamlead'  => ['team', Dashboard::DEFAULT_GROUP_ID],
		'salesLead' => ['sales'],
	];

	private DashboardMapper $dashboards;

	private PermissionService $service;

	/**
	 * Build the service for a team dashboard and a default-group dashboard,
	 * both stored with the given level.
	 *
	 * @param string $level The stored permission level of both dashboards.
	 *
	 * @return void
	 */
	private function withLevel(string $level): void {
		$team    = $this->groupDashboard(id: self::TEAM_DASHBOARD, groupId: 'team', level: $level);
		$default = $this->groupDashboard(id: self::DEFAULT_DASHBOARD, groupId: Dashboard::DEFAULT_GROUP_ID, level: $level);

		$this->dashboards = $this->createMock(DashboardMapper::class);
		$this->dashboards->method('find')->willReturnCallback(
			static fn (int $id): Dashboard => ($id === self::TEAM_DASHBOARD ? $team : $default)
		);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(function (string $uid): IUser {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			return $user;
		});

		$subAdmin = $this->createMock(ISubAdmin::class);
		$subAdmin->method('isSubAdminOfGroup')->willReturnCallback(
			static fn (IUser $user, IGroup $group): bool => in_array(
				$group->getGID(),
				self::SUBADMIN_OF[$user->getUID()] ?? [],
				true
			)
		);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => $userId === 'sysadmin');
		$groups->method('get')->willReturnCallback(function (string $gid): IGroup {
			$group = $this->createMock(IGroup::class);
			$group->method('getGID')->willReturn($gid);
			return $group;
		});

		$templates = $this->createMock(AdminTemplateService::class);
		$templates->method('getUserGroupIdsFor')->willReturnCallback(
			static fn (string $userId): array => self::MEMBERSHIPS[$userId] ?? []
		);

		$roles = $this->createMock(RoleService::class);
		$roles->method('isViewer')->willReturn(false);
		$roles->method('isAdmin')->willReturn(false);
		$roles->method('isEditorOrHigher')->willReturn(false);

		$this->service = new PermissionService(
			dashboardMapper: $this->dashboards,
			placementMapper: $this->createMock(WidgetPlacementMapper::class),
			settingMapper: $this->createMock(AdminSettingMapper::class),
			shareService: $this->createMock(DashboardShareService::class),
			groupManager: $groups,
			adminTemplateService: $templates,
			roleService: $roles,
			policies: new AccessPolicies(
				groupAdmins: new GroupAdminPolicy(
					userManager: $users,
					groupManager: $groups,
					subAdmin: $subAdmin,
				),
			),
		);
	}//end withLevel()

	/**
	 * A group-shared dashboard.
	 *
	 * @param int    $id      The dashboard ID.
	 * @param string $groupId The group it is shared with.
	 * @param string $level   The stored permission level.
	 *
	 * @return Dashboard
	 */
	private function groupDashboard(int $id, string $groupId, string $level): Dashboard {
		$dashboard = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId($id);
		$dashboard->setType(Dashboard::TYPE_GROUP_SHARED);
		$dashboard->setGroupId($groupId);
		$dashboard->setPermissionLevel($level);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		return $dashboard;
	}//end groupDashboard()

	/**
	 * The level each user holds on the team dashboard.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function teamDashboardLevels(): array {
		return [
			'sysadmin'                => ['sysadmin', Dashboard::PERMISSION_VIEW_ONLY, Dashboard::PERMISSION_FULL],
			'group admin of the team' => ['teamlead', Dashboard::PERMISSION_VIEW_ONLY, Dashboard::PERMISSION_FULL],
			'group admin of sales'    => ['salesLead', Dashboard::PERMISSION_VIEW_ONLY, ''],
			'plain member'            => ['member', Dashboard::PERMISSION_VIEW_ONLY, Dashboard::PERMISSION_VIEW_ONLY],
			'member, add_only row'    => ['member', Dashboard::PERMISSION_ADD_ONLY, Dashboard::PERMISSION_ADD_ONLY],
		];
	}//end teamDashboardLevels()

	/**
	 * The level a user holds on a group dashboard follows the rule, and
	 * edit access follows the level.
	 *
	 * @param string $userId   The acting user.
	 * @param string $stored   The dashboard's stored level.
	 * @param string $expected The level the user holds; '' for no access.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/permissions/spec.md
	 * @spec openspec/specs/permissions/spec.md#scenario-a-sysadmin-edits-a-view-only-group-dashboard
	 * @spec openspec/specs/permissions/spec.md#scenario-the-group-s-admin-edits-its-group-dashboard
	 */
	#[DataProvider('teamDashboardLevels')]
	public function testTheTeamDashboardLevelPerUser(string $userId, string $stored, string $expected): void {
		$this->withLevel(level: $stored);

		$this->assertSame(
			expected: ($expected === '' ? null : $expected),
			actual: $this->service->resolveAccessLevel(userId: $userId, dashboardId: self::TEAM_DASHBOARD)
		);
		$this->assertSame(
			expected: in_array($expected, [Dashboard::PERMISSION_FULL, Dashboard::PERMISSION_ADD_ONLY], true),
			actual: $this->service->canEditDashboard(userId: $userId, dashboardId: self::TEAM_DASHBOARD)
		);
	}//end testTheTeamDashboardLevelPerUser()

	/**
	 * A group admin of another group gets nothing extra: not even the read
	 * of a group they are no member of.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/permissions/spec.md#scenario-a-group-admin-of-another-group-cannot-edit
	 */
	public function testAGroupAdminOfAnotherGroupCannotEdit(): void {
		$this->withLevel(level: Dashboard::PERMISSION_VIEW_ONLY);

		$this->assertFalse(condition: $this->service->canEditDashboard(userId: 'salesLead', dashboardId: self::TEAM_DASHBOARD));
		$this->assertFalse(condition: $this->service->canAddWidget(userId: 'salesLead', dashboardId: self::TEAM_DASHBOARD));
	}//end testAGroupAdminOfAnotherGroupCannotEdit()

	/**
	 * The group's admin adds widgets to its dashboard, like a sysadmin.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/permissions/spec.md#scenario-the-group-s-admin-edits-its-group-dashboard
	 */
	public function testTheGroupAdminAddsWidgets(): void {
		$this->withLevel(level: Dashboard::PERMISSION_VIEW_ONLY);

		$this->assertTrue(condition: $this->service->canAddWidget(userId: 'teamlead', dashboardId: self::TEAM_DASHBOARD));
		$this->assertTrue(condition: $this->service->canAddWidget(userId: 'sysadmin', dashboardId: self::TEAM_DASHBOARD));
		$this->assertFalse(condition: $this->service->canAddWidget(userId: 'member', dashboardId: self::TEAM_DASHBOARD));
	}//end testTheGroupAdminAddsWidgets()

	/**
	 * The default group reaches everyone, so being a group admin of it
	 * grants nothing: only sysadmins edit its dashboard.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/permissions/spec.md#scenario-the-default-group-dashboard-stays-read-only-for-group-admins
	 */
	public function testTheDefaultGroupDashboardStaysReadOnlyForAGroupAdmin(): void {
		$this->withLevel(level: Dashboard::PERMISSION_VIEW_ONLY);

		$this->assertSame(
			expected: Dashboard::PERMISSION_VIEW_ONLY,
			actual: $this->service->resolveAccessLevel(userId: 'teamlead', dashboardId: self::DEFAULT_DASHBOARD)
		);
		$this->assertFalse(condition: $this->service->canEditDashboard(userId: 'teamlead', dashboardId: self::DEFAULT_DASHBOARD));
		$this->assertTrue(condition: $this->service->canEditDashboard(userId: 'sysadmin', dashboardId: self::DEFAULT_DASHBOARD));
	}//end testTheDefaultGroupDashboardStaysReadOnlyForAGroupAdmin()

	/**
	 * The level the dashboard envelope reports to the page is the level the
	 * write checks enforce, for every user: a sysadmin and the group admin
	 * see an editable dashboard, a member a read-only one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/permissions/spec.md
	 * @spec openspec/specs/permissions/spec.md#scenario-a-sysadmin-edits-a-view-only-group-dashboard
	 * @spec openspec/specs/permissions/spec.md#scenario-the-group-s-admin-edits-its-group-dashboard
	 */
	public function testTheEnvelopeLevelMatchesTheEditCheck(): void {
		$this->withLevel(level: Dashboard::PERMISSION_VIEW_ONLY);
		$resolver = new DashboardResolver(
			dashboardMapper: $this->dashboards,
			placementMapper: $this->createMock(WidgetPlacementMapper::class),
			permissions: $this->service,
		);
		$team = $this->dashboards->find(id: self::TEAM_DASHBOARD);

		foreach (['sysadmin' => true, 'teamlead' => true, 'member' => false] as $userId => $mayEdit) {
			$level = $resolver->forUser(userId: $userId)->buildResult(dashboard: $team, placements: [])['permissionLevel'];

			$this->assertSame(
				expected: $mayEdit,
				actual: $this->service->canEditDashboard(userId: $userId, dashboardId: self::TEAM_DASHBOARD),
				message: $userId
			);
			$this->assertSame(
				expected: $mayEdit,
				actual: $level !== Dashboard::PERMISSION_VIEW_ONLY,
				message: $userId.' sees '.$level
			);
		}
	}//end testTheEnvelopeLevelMatchesTheEditCheck()
}//end class
