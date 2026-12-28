<?php

/**
 * DashboardApiControllerGroupAdminTest
 *
 * The group dashboard routes for Nextcloud group admins (subadmins), through
 * the controller with the real PermissionService and GroupAdminPolicy: a
 * group admin reads their group's dashboards and saves the layout and the
 * columns, but does not rename them (REQ-PERM-012, REQ-DASH-014).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ActorResponses;
use OCA\LaunchPad\Controller\DashboardApiAccess;
use OCA\LaunchPad\Controller\DashboardApiController;
use OCA\LaunchPad\Controller\DashboardApiHistory;
use OCA\LaunchPad\Controller\DashboardApiServices;
use OCA\LaunchPad\Controller\RequestActor;
use OCA\LaunchPad\Controller\ResponseHelper;
use OCA\LaunchPad\Controller\UserResponses;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AccessPolicies;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\AnalyticsService;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\GroupAdminPolicy;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\RoleService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\Group\ISubAdmin;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Group admins on the group dashboard routes, with the real permission checks.
 *
 * Users: `sysadmin` (Nextcloud admin), `lead` (group admin of "team", not a
 * member), `saleslead` (group admin of "sales" only) and `member` (in "team").
 * Group dashboard 42 belongs to "team" and is stored as view_only.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class DashboardApiControllerGroupAdminTest extends TestCase {
	/**
	 * Who is a member of which group.
	 */
	private const MEMBERSHIPS = [
		'member' => ['team'],
		'lead' => [],
		'saleslead' => ['sales'],
		'sysadmin' => ['admin'],
	];

	/**
	 * Who is a group admin of which group.
	 */
	private const GROUP_ADMINS = [
		'lead' => ['team'],
		'saleslead' => ['sales'],
	];

	/**
	 * Whether the group dashboard is unknown.
	 *
	 * @var boolean
	 */
	private bool $missing = false;

	/**
	 * The dashboard service.
	 *
	 * @var DashboardService&MockObject
	 */
	private $dashboardService;

	/**
	 * The group dashboard of "team".
	 *
	 * @var Dashboard
	 */
	private Dashboard $dashboard;

	/**
	 * Build the stubs shared by every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dashboard = new Dashboard();
		$this->dashboard->setId(42);
		$this->dashboard->setUuid('dash-1');
		$this->dashboard->setName('Team');
		$this->dashboard->setType(Dashboard::TYPE_GROUP_SHARED);
		$this->dashboard->setGroupId('team');
		$this->dashboard->setPermissionLevel(Dashboard::PERMISSION_VIEW_ONLY);

		$this->dashboardService = $this->createMock(DashboardService::class);
		$this->dashboardService->method('findGroupDashboard')->willReturnCallback(
			fn (): Dashboard => $this->missing === true ? throw new DoesNotExistException('gone') : $this->dashboard
		);
		$this->dashboardService->method('updateGroupShared')->willReturn($this->dashboard);
		$this->dashboardService->method('userCanAccessGroup')->willReturnCallback(
			static fn (string $userId, string $groupId): bool => $userId === 'sysadmin'
				|| in_array($groupId, self::MEMBERSHIPS[$userId] ?? [], true)
		);
	}//end setUp()

	/**
	 * The real PermissionService over stubbed storage and Nextcloud lookups.
	 *
	 * @return PermissionService The permission service.
	 */
	private function permissionService(): PermissionService {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => $userId === 'sysadmin');
		$groupManager->method('get')->willReturnCallback(function (string $gid): IGroup {
			$group = $this->createMock(IGroup::class);
			$group->method('getGID')->willReturn($gid);
			return $group;
		});

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(function (string $uid): IUser {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			return $user;
		});

		$subAdmin = $this->createMock(ISubAdmin::class);
		$subAdmin->method('isSubAdminOfGroup')->willReturnCallback(
			static fn (IUser $user, IGroup $group): bool => in_array(
				$group->getGID(),
				self::GROUP_ADMINS[$user->getUID()] ?? [],
				true
			)
		);

		$mapper = $this->createMock(DashboardMapper::class);
		$mapper->method('find')->willReturn($this->dashboard);

		$roles = $this->createMock(RoleService::class);
		$roles->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => $userId === 'lpadmin');

		$templates = $this->createMock(AdminTemplateService::class);
		$templates->method('getUserGroupIdsFor')->willReturnCallback(
			static fn (string $userId): array => self::MEMBERSHIPS[$userId] ?? []
		);

		return new PermissionService(
			dashboardMapper: $mapper,
			placementMapper: $this->createMock(WidgetPlacementMapper::class),
			settingMapper: $this->createMock(AdminSettingMapper::class),
			shareService: $this->createMock(DashboardShareService::class),
			groupManager: $groupManager,
			adminTemplateService: $templates,
			roleService: $roles,
			policies: new AccessPolicies(
				groupAdmins: new GroupAdminPolicy(userManager: $userManager, groupManager: $groupManager, subAdmin: $subAdmin)
			)
		);
	}//end permissionService()

	/**
	 * The controller for a signed-in user.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return DashboardApiController The wired controller.
	 */
	private function controllerFor(string $userId): DashboardApiController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$versions = $this->createMock(DashboardVersionService::class);
		$versions->method('saveWithVersion')->willReturnCallback(
			static fn (int $dashboardId, string $createdBy, \Closure $save): Dashboard => $save()
		);

		return new DashboardApiController(
			request: $this->createMock(IRequest::class),
			services: new DashboardApiServices(dashboardService: $this->dashboardService),
			access: new DashboardApiAccess(
				permissionService: $this->permissionService(),
				history: new DashboardApiHistory(
					treeService: $this->createMock(DashboardTreeService::class),
					versionService: $versions,
					analyticsService: $this->createMock(AnalyticsService::class),
					logger: new NullLogger()
				)
			),
			context: new ActorResponses(
				actor: new RequestActor(userSession: $session, actionAuth: $this->createMock(ActionAuthService::class)),
				responses: new UserResponses(userId: $userId, responseHelper: new ResponseHelper(logger: new NullLogger()))
			)
		);
	}//end controllerFor()

	/**
	 * The status of a group update by a user.
	 *
	 * @param string               $userId The user ID.
	 * @param array<string, mixed> $fields The named arguments of updateGroup().
	 *
	 * @return int The HTTP status.
	 */
	private function updateStatus(string $userId, array $fields): int {
		return $this->controllerFor(userId: $userId)
			->updateGroup(...(['groupId' => 'team', 'uuid' => 'dash-1'] + $fields))
			->getStatus();
	}//end updateStatus()

	/**
	 * The group's admin saves the layout and the columns.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/permissions/spec.md#scenario-the-group-s-admin-saves-the-layout-and-columns-but-does-not-rename
	 */
	public function testGroupAdminSavesLayoutAndColumns(): void {
		$this->dashboardService->expects($this->exactly(2))->method('updateGroupShared');

		$this->assertSame(Http::STATUS_OK, $this->updateStatus(userId: 'lead', fields: ['placements' => [['id' => 1]]]));
		$this->assertSame(Http::STATUS_OK, $this->updateStatus(userId: 'lead', fields: ['gridColumns' => 8]));
	}//end testGroupAdminSavesLayoutAndColumns()

	/**
	 * The group's admin does not rename the dashboard or change its
	 * description, and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/permissions/spec.md#scenario-the-group-s-admin-saves-the-layout-and-columns-but-does-not-rename
	 */
	public function testGroupAdminDoesNotRename(): void {
		$this->dashboardService->expects($this->never())->method('updateGroupShared');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->updateStatus(userId: 'lead', fields: ['name' => 'Renamed']));
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->updateStatus(userId: 'lead', fields: ['description' => 'New']));
		$this->assertSame(
			Http::STATUS_FORBIDDEN,
			$this->updateStatus(userId: 'lead', fields: ['gridColumns' => 8, 'name' => 'Renamed'])
		);
	}//end testGroupAdminDoesNotRename()

	/**
	 * A group admin of another group and a plain member save nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/permissions/spec.md#scenario-a-group-admin-of-another-group-cannot-edit
	 */
	public function testOtherGroupAdminAndMemberAreRefused(): void {
		$this->dashboardService->expects($this->never())->method('updateGroupShared');

		foreach (['saleslead', 'member'] as $userId) {
			$this->assertSame(Http::STATUS_FORBIDDEN, $this->updateStatus(userId: $userId, fields: ['placements' => []]), $userId);
			$this->assertSame(Http::STATUS_FORBIDDEN, $this->updateStatus(userId: $userId, fields: ['gridColumns' => 8]), $userId);
			$this->assertSame(Http::STATUS_FORBIDDEN, $this->updateStatus(userId: $userId, fields: ['name' => 'X']), $userId);
		}
	}//end testOtherGroupAdminAndMemberAreRefused()

	/**
	 * A Nextcloud admin saves the layout, the columns and the name.
	 *
	 * @return void
	 */
	public function testSysadminSavesEverything(): void {
		$this->dashboardService->expects($this->exactly(3))->method('updateGroupShared');

		$this->assertSame(Http::STATUS_OK, $this->updateStatus(userId: 'sysadmin', fields: ['placements' => []]));
		$this->assertSame(Http::STATUS_OK, $this->updateStatus(userId: 'sysadmin', fields: ['gridColumns' => 12]));
		$this->assertSame(Http::STATUS_OK, $this->updateStatus(userId: 'sysadmin', fields: ['name' => 'Renamed']));
	}//end testSysadminSavesEverything()

	/**
	 * The group's admin reads its dashboards without being a member; a group
	 * admin of another group does not; members and admins still do.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/permissions/spec.md#scenario-the-group-s-admin-reads-the-group-s-dashboards
	 */
	public function testGroupAdminReadsTheGroupsDashboards(): void {
		$this->dashboardService->method('listGroupDashboards')->willReturn([$this->dashboard]);

		foreach (['lead' => Http::STATUS_OK, 'member' => Http::STATUS_OK, 'sysadmin' => Http::STATUS_OK, 'saleslead' => Http::STATUS_FORBIDDEN] as $userId => $status) {
			$this->assertSame($status, $this->controllerFor(userId: $userId)->getGroup(groupId: 'team', uuid: 'dash-1')->getStatus(), $userId);
			$this->assertSame($status, $this->controllerFor(userId: $userId)->listGroup(groupId: 'team')->getStatus(), $userId);
		}
	}//end testGroupAdminReadsTheGroupsDashboards()

	/**
	 * Being a group admin never opens the default group's routes.
	 *
	 * @return void
	 */
	public function testGroupAdminGetsNothingOnTheDefaultGroup(): void {
		$this->dashboardService->method('listGroupDashboards')->willReturn([]);

		$this->assertSame(
			Http::STATUS_FORBIDDEN,
			$this->controllerFor(userId: 'lead')->listGroup(groupId: Dashboard::DEFAULT_GROUP_ID)->getStatus()
		);
	}//end testGroupAdminGetsNothingOnTheDefaultGroup()
	/**
	 * A LaunchPad Admin renames a group dashboard through the group route.
	 *
	 * @return void
	 */
	public function testALaunchPadAdminRenames(): void {
		$this->dashboardService->expects($this->once())->method('updateGroupShared');

		$this->assertSame(Http::STATUS_OK, $this->updateStatus(userId: 'lpadmin', fields: ['name' => 'Renamed']));
	}//end testALaunchPadAdminRenames()

	/**
	 * An unknown group dashboard answers 404 before any permission check,
	 * and nothing is written.
	 *
	 * @return void
	 */
	public function testAnUnknownGroupDashboardAnswers404(): void {
		$this->missing = true;
		$this->dashboardService->expects($this->never())->method('updateGroupShared');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->updateStatus(userId: 'lead', fields: ['placements' => []]));
	}//end testAnUnknownGroupDashboardAnswers404()

	/**
	 * Without a group ID nobody is that group's admin.
	 *
	 * @return void
	 */
	public function testNobodyManagesAnEmptyGroupId(): void {
		$this->assertFalse($this->permissionService()->managesGroup(userId: 'lead', groupId: ''));
		$this->assertFalse($this->permissionService()->managesGroup(userId: 'lead', groupId: Dashboard::DEFAULT_GROUP_ID));
		$this->assertTrue($this->permissionService()->managesGroup(userId: 'lead', groupId: 'team'));
	}//end testNobodyManagesAnEmptyGroupId()
}//end class
