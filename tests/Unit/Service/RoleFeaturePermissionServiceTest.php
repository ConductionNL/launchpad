<?php

/**
 * RoleFeaturePermissionService Test
 *
 * Pins the multi-group resolution algorithm (REQ-RFP-005), the deny-wins
 * rule, the no-restriction backwards-compat fallback (REQ-RFP-009), and
 * the seedLayoutFromRoleDefaults zero-existing-placements guard
 * (REQ-RFP-002 scenario 3).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\RoleFeaturePermission;
use OCA\LaunchPad\Db\RoleFeaturePermissionMapper;
use OCA\LaunchPad\Db\RoleLayoutDefault;
use OCA\LaunchPad\Db\RoleLayoutDefaultMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

class RoleFeaturePermissionServiceTest extends TestCase {
	private RoleFeaturePermissionService $service;

	private RoleFeaturePermissionMapper $permMapper;

	private RoleLayoutDefaultMapper $defaultMapper;

	private WidgetPlacementMapper $placementMapper;

	private AdminSettingsService $adminSettings;

	private AdminTemplateService $adminTemplateService;

	private IUserManager $userManager;

	private IGroupManager $groupManager;

	protected function setUp(): void {
		$this->permMapper = $this->createMock(originalClassName: RoleFeaturePermissionMapper::class);
		$this->defaultMapper = $this->createMock(originalClassName: RoleLayoutDefaultMapper::class);
		$this->placementMapper = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$this->adminSettings = $this->createMock(originalClassName: AdminSettingsService::class);
		$this->adminTemplateService = $this->createMock(originalClassName: AdminTemplateService::class);
		$this->userManager = $this->createMock(originalClassName: IUserManager::class);
		$this->groupManager = $this->createMock(originalClassName: IGroupManager::class);

		// Default: the user under test is NOT an admin so the existing
		// role-resolution assertions exercise the group-matching path.
		$this->groupManager->method('isAdmin')->willReturn(false);

		$this->service = new RoleFeaturePermissionService(
			permissionMapper: $this->permMapper,
			defaultMapper: $this->defaultMapper,
			placementMapper: $this->placementMapper,
			adminSettings: $this->adminSettings,
			adminTemplateService: $this->adminTemplateService,
			userManager: $this->userManager,
			groupManager: $this->groupManager,
		);
	}//end setUp()

	/**
	 * Build a RoleFeaturePermission entity from arrays.
	 */
	private function makePerm(
		string $groupId,
		array $allowed,
		array $denied = [],
	): RoleFeaturePermission {
		$entity = new RoleFeaturePermission();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setName('perm-' . $groupId);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setGroupId($groupId);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setAllowedWidgets(json_encode(value: $allowed));
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setDeniedWidgets(json_encode(value: $denied));
		return $entity;
	}//end makePerm()

	/**
	 * Mock IUserManager + AdminTemplateService so the user is in a list
	 * of groups. The service calls
	 * {@see AdminTemplateService::getUserGroupIdsFor()} to honour the
	 * REQ-TMPL-013 routing-resolver invariant — group lookups never
	 * touch IGroupManager directly.
	 */
	private function withUserGroups(string $userId, array $groupIds): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$this->userManager->method('get')
			->willReturn(value: $user);
		$this->adminTemplateService->method('getUserGroupIdsFor')
			->willReturn(value: $groupIds);
	}//end withUserGroups()

	public function testNoRestrictionConfiguredReturnsNull(): void {
		$this->withUserGroups(userId: 'alice', groupIds: ['employees']);
		$this->adminSettings->method('getGroupOrder')
			->willReturn(value: ['employees']);
		$this->permMapper->method('findByGroupIds')
			->willReturn(value: []);
		$this->permMapper->method('findByGroupId')
			->will($this->throwException(exception: new DoesNotExistException(msg: 'no row')));

		$result = $this->service->getAllowedWidgetIds(userId: 'alice');
		$this->assertNull(actual: $result);
	}//end testNoRestrictionConfiguredReturnsNull()

	/**
	 * One request reads a user's allow-list once; saving a permission row
	 * reads it again.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 *
	 * @return void
	 */
	public function testTheAllowListIsReadOncePerRequestUntilARowIsSaved(): void {
		$this->withUserGroups(userId: 'alice', groupIds: ['employees']);
		$this->adminSettings->method('getGroupOrder')->willReturn(value: ['employees']);
		$this->permMapper->expects($this->exactly(count: 2))->method('findByGroupIds')
			->willReturnOnConsecutiveCalls(
				[$this->makePerm(groupId: 'employees', allowed: ['activity'])],
				[$this->makePerm(groupId: 'employees', allowed: ['activity', 'files'])]
			);
		$this->permMapper->method('findByGroupId')->willReturn($this->makePerm(groupId: 'employees', allowed: ['activity']));
		$this->permMapper->method('update')->willReturnArgument(0);
		$this->permMapper->method('insert')->willReturnArgument(0);

		$this->assertSame(expected: ['activity'], actual: $this->service->getAllowedWidgetIds(userId: 'alice'));
		$this->assertSame(expected: ['activity'], actual: $this->service->getAllowedWidgetIds(userId: 'alice'));
		$this->service->savePermission(data: ['groupId' => 'employees', 'name' => 'Medewerkers', 'allowedWidgets' => ['activity', 'files']]);
		$this->assertSame(expected: ['activity', 'files'], actual: $this->service->getAllowedWidgetIds(userId: 'alice'));
	}//end testTheAllowListIsReadOncePerRequestUntilARowIsSaved()

	public function testSingleGroupReturnsAllowedSet(): void {
		$this->withUserGroups(userId: 'alice', groupIds: ['employees']);
		$this->adminSettings->method('getGroupOrder')
			->willReturn(value: ['employees', 'managers']);
		$this->permMapper->method('findByGroupIds')
			->willReturn(value: [
				$this->makePerm(groupId: 'employees', allowed: ['activity', 'recommendations']),
			]);

		$result = $this->service->getAllowedWidgetIds(userId: 'alice');
		$this->assertSame(expected: ['activity', 'recommendations'], actual: $result);
	}//end testSingleGroupReturnsAllowedSet()

	/**
	 * A role that lists only other widgets still keeps the title widget
	 * (REQ-TTL-003): no role hides it or refuses it.
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-title-widget-cannot-be-removed-duplicated-or-hidden-req-ttl-003
	 *
	 * @return void
	 */
	public function testEveryRoleKeepsTheTitle(): void {
		$this->withUserGroups(userId: 'alice', groupIds: ['employees']);
		$this->adminSettings->method('getGroupOrder')->willReturn(value: ['employees']);
		$this->permMapper->method('findByGroupIds')->willReturn(value: [$this->makePerm(groupId: 'employees', allowed: ['activity'])]);

		$shown = $this->service->hideUnpermittedPlacements(
			placements: [['id' => 1, 'widgetId' => 'title', 'isVisible' => 1], ['id' => 2, 'widgetId' => 'news', 'isVisible' => 1]],
			userId: 'alice'
		);

		$this->assertSame(expected: [1, 0], actual: array_column($shown, 'isVisible'));
		$this->assertTrue($this->service->isWidgetAllowed(userId: 'alice', widgetId: 'title'));
	}//end testEveryRoleKeepsTheTitle()

	/**
	 * A role that lists only other widgets still keeps the active filters,
	 * which show only what the reader set (REQ-CWF-007).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
	 */
	public function testEveryRoleKeepsTheActiveFilters(): void {
		$this->withUserGroups(userId: 'alice', groupIds: ['employees']);
		$this->adminSettings->method('getGroupOrder')->willReturn(value: ['employees']);
		$this->permMapper->method('findByGroupIds')->willReturn(value: [$this->makePerm(groupId: 'employees', allowed: ['activity'])]);

		$shown = $this->service->hideUnpermittedPlacements(
			placements: [['id' => 1, 'widgetId' => 'active-filters', 'isVisible' => 1], ['id' => 2, 'widgetId' => 'news', 'isVisible' => 1]],
			userId: 'alice'
		);

		$this->assertSame(expected: [1, 0], actual: array_column($shown, 'isVisible'));
		$this->assertTrue(condition: $this->service->isWidgetAllowed(userId: 'alice', widgetId: 'active-filters'));
	}//end testEveryRoleKeepsTheActiveFilters()

	public function testMultiGroupUnionWidens(): void {
		$this->withUserGroups(userId: 'alice', groupIds: ['employees', 'managers']);
		$this->adminSettings->method('getGroupOrder')
			->willReturn(value: ['employees', 'managers']);
		$this->permMapper->method('findByGroupIds')
			->willReturn(value: [
				$this->makePerm(groupId: 'employees', allowed: ['activity']),
				$this->makePerm(groupId: 'managers', allowed: ['analytics']),
			]);

		$result = $this->service->getAllowedWidgetIds(userId: 'alice');
		$this->assertSame(expected: ['activity', 'analytics'], actual: $result);
	}//end testMultiGroupUnionWidens()

	public function testDenyWinsOverAllow(): void {
		$this->withUserGroups(userId: 'alice', groupIds: ['employees', 'security']);
		$this->adminSettings->method('getGroupOrder')
			->willReturn(value: ['employees', 'security']);
		$this->permMapper->method('findByGroupIds')
			->willReturn(value: [
				$this->makePerm(groupId: 'employees', allowed: ['activity', 'analytics']),
				$this->makePerm(groupId: 'security', allowed: [], denied: ['analytics']),
			]);

		$result = $this->service->getAllowedWidgetIds(userId: 'alice');
		$this->assertSame(expected: ['activity'], actual: $result);
	}//end testDenyWinsOverAllow()

	public function testDeniesAccumulateAcrossGroupsAndOverlappingAllowsCollapse(): void {
		$this->withUserGroups(userId: 'alice', groupIds: ['employees', 'managers', 'security']);
		$this->adminSettings->method('getGroupOrder')
			->willReturn(value: ['employees', 'managers', 'security']);
		$this->permMapper->method('findByGroupIds')
			->willReturn(value: [
				$this->makePerm(groupId: 'employees', allowed: ['a', 'b'], denied: ['a']),
				$this->makePerm(groupId: 'managers', allowed: ['b', 'c']),
				$this->makePerm(groupId: 'security', allowed: [], denied: ['c']),
			]);

		$result = $this->service->getAllowedWidgetIds(userId: 'alice');
		$this->assertSame(expected: ['b'], actual: $result);
	}//end testDeniesAccumulateAcrossGroupsAndOverlappingAllowsCollapse()

	public function testFallbackToDefaultGroupWhenNoGroupOrderMatch(): void {
		$this->withUserGroups(userId: 'alice', groupIds: ['unmapped']);
		$this->adminSettings->method('getGroupOrder')
			->willReturn(value: []);
		$this->permMapper->method('findByGroupIds')
			->willReturn(value: []);
		$this->permMapper->method('findByGroupId')
			->with($this->equalTo(value: RoleFeaturePermission::GROUP_DEFAULT))
			->willReturn(value: $this->makePerm(groupId: 'default', allowed: ['recommendations']));

		$result = $this->service->getAllowedWidgetIds(userId: 'alice');
		$this->assertSame(expected: ['recommendations'], actual: $result);
	}//end testFallbackToDefaultGroupWhenNoGroupOrderMatch()

	public function testIsWidgetAllowedTrueWhenUnconfigured(): void {
		$this->withUserGroups(userId: 'alice', groupIds: []);
		$this->permMapper->method('findByGroupId')
			->will($this->throwException(exception: new DoesNotExistException(msg: 'no row')));

		$this->assertTrue(condition: $this->service->isWidgetAllowed(
			userId: 'alice',
			widgetId: 'whatever'
		));
	}//end testIsWidgetAllowedTrueWhenUnconfigured()

	/**
	 * A placement of a widget the role does not permit comes back hidden,
	 * not dropped; a permitted one and a tile (type `tile`) stay visible.
	 */
	public function testHideUnpermittedPlacementsHidesOnlyTheUnpermitted(): void {
		$this->withUserGroups(userId: 'jan', groupIds: ['employees']);
		$this->adminSettings->method('getGroupOrder')
			->willReturn(value: ['employees']);
		$this->permMapper->method('findByGroupIds')
			->willReturn(value: [
				$this->makePerm(groupId: 'employees', allowed: ['recommendations', 'tile']),
			]);

		$result = $this->service->hideUnpermittedPlacements(
			placements: [
				['id' => 1, 'widgetId' => 'files-favorites', 'isVisible' => 1],
				['id' => 2, 'widgetId' => 'recommendations', 'isVisible' => 1],
				['id' => 3, 'widgetId' => 'tile-6566f0a1b2c3d', 'isVisible' => 1],
			],
			userId: 'jan'
		);

		$this->assertSame(
			expected: [[1, 0], [2, 1], [3, 1]],
			actual: array_map(callback: static fn (array $p): array => [$p['id'], $p['isVisible']], array: $result)
		);
	}//end testHideUnpermittedPlacementsHidesOnlyTheUnpermitted()

	/**
	 * With nothing configured every placement keeps its visibility.
	 */
	public function testHideUnpermittedPlacementsLeavesAllWhenUnconfigured(): void {
		$this->withUserGroups(userId: 'alice', groupIds: []);
		$this->permMapper->method('findByGroupId')
			->will($this->throwException(exception: new DoesNotExistException(msg: 'no row')));

		$placements = [['id' => 1, 'widgetId' => 'files-favorites', 'isVisible' => 1]];
		$this->assertSame(
			expected: $placements,
			actual: $this->service->hideUnpermittedPlacements(placements: $placements, userId: 'alice')
		);
	}//end testHideUnpermittedPlacementsLeavesAllWhenUnconfigured()

	/**
	 * Admin break-glass: a Nextcloud admin is never restricted by the
	 * role-feature-permission allow-list, even when a restrictive `default`
	 * row exists (the bug — admins were falling back to the demo-seeded
	 * `default` row and getting 403 on their own dashboard).
	 */
	public function testAdminBypassesDefaultRestriction(): void {
		$admin = $this->createMock(originalClassName: IGroupManager::class);
		$admin->method('isAdmin')->willReturn(true);

		$service = new RoleFeaturePermissionService(
			permissionMapper: $this->permMapper,
			defaultMapper: $this->defaultMapper,
			placementMapper: $this->placementMapper,
			adminSettings: $this->adminSettings,
			adminTemplateService: $this->adminTemplateService,
			userManager: $this->userManager,
			groupManager: $admin,
		);

		// Even if a restrictive `default` row would be returned, the admin
		// short-circuit must run first: getAllowedWidgetIds → null (no
		// restriction) and isWidgetAllowed → true for any widget.
		$this->permMapper->method('findByGroupId')
			->willReturn(value: $this->makePerm(groupId: 'default', allowed: ['activity']));

		$this->assertNull(actual: $service->getAllowedWidgetIds(userId: 'admin'));
		$this->assertTrue(condition: $service->isWidgetAllowed(
			userId: 'admin',
			widgetId: 'links'
		));
	}//end testAdminBypassesDefaultRestriction()

	public function testSeedLayoutNoOpWhenDashboardHasPlacements(): void {
		$dashboard = new Dashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(42);
		$existing = new WidgetPlacement();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$existing->setWidgetId('activity');
		$this->placementMapper->method('findByDashboardId')
			->willReturn(value: [$existing]);

		// No mapper / group manager calls expected because the guard fires first.
		$this->defaultMapper->expects($this->never())
			->method('findByGroupId');

		$created = $this->service->seedLayoutFromRoleDefaults(
			userId: 'alice',
			dashboard: $dashboard
		);
		$this->assertSame(expected: 0, actual: $created);
	}//end testSeedLayoutNoOpWhenDashboardHasPlacements()

	public function testSeedLayoutCreatesPlacementsWhenEmpty(): void {
		$dashboard = new Dashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(99);

		$this->placementMapper->method('findByDashboardId')
			->willReturn(value: []);
		$this->withUserGroups(userId: 'alice', groupIds: ['managers']);
		$this->adminSettings->method('getGroupOrder')
			->willReturn(value: ['managers']);

		$rld = new RoleLayoutDefault();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setName('manager-activity');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setGroupId('managers');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setWidgetId('activity');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setGridX(0);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setGridY(0);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setGridWidth(6);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setGridHeight(5);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setSortOrder(0);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setIsCompulsory(1);

		$this->defaultMapper->method('findByGroupId')
			->willReturn(value: [$rld]);

		$this->placementMapper->expects($this->once())
			->method('insert')
			->with($this->callback(static fn (WidgetPlacement $p): bool => $p->getIsCompulsory() === 1));

		$created = $this->service->seedLayoutFromRoleDefaults(
			userId: 'alice',
			dashboard: $dashboard
		);
		$this->assertSame(expected: 1, actual: $created);
	}//end testSeedLayoutCreatesPlacementsWhenEmpty()

	/**
	 * A new dashboard holds only its title widget (REQ-TTL-002): the role
	 * defaults are still seeded, under the title.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md#req-rfp-002-role-based-default-dashboard-layout
	 */
	public function testSeedLayoutGoesUnderTheTitleWidget(): void {
		$dashboard = new Dashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(7);

		$title = new WidgetPlacement();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$title->setWidgetId(WidgetPlacement::TITLE_WIDGET_ID);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$title->setGridY(0);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$title->setGridHeight(2);
		$this->placementMapper->method('findByDashboardId')
			->willReturn(value: [$title]);
		$this->withUserGroups(userId: 'alice', groupIds: ['managers']);
		$this->adminSettings->method('getGroupOrder')
			->willReturn(value: ['managers']);

		$rld = new RoleLayoutDefault();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setGroupId('managers');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setWidgetId('activity');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setGridX(0);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setGridY(1);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setGridWidth(6);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setGridHeight(5);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setSortOrder(0);
		$this->defaultMapper->method('findByGroupId')
			->willReturn(value: [$rld]);

		$inserted = [];
		$this->placementMapper->method('insert')
			->willReturnCallback(callback: static function (WidgetPlacement $placement) use (&$inserted): WidgetPlacement {
				$inserted[] = $placement;
				return $placement;
			});

		$created = $this->service->seedLayoutFromRoleDefaults(userId: 'alice', dashboard: $dashboard);

		$this->assertSame(expected: 1, actual: $created);
		$this->assertSame(expected: 'activity', actual: $inserted[0]->getWidgetId());
		$this->assertSame(expected: 3, actual: (int) $inserted[0]->getGridY(), message: 'row 1 counted from under the two-row title');
	}//end testSeedLayoutGoesUnderTheTitleWidget()
	/**
	 * An unknown user has no groups, so no role layout applies.
	 *
	 * @return void
	 */
	public function testAnUnknownUserHasNoRoleLayoutDefaults(): void {
		$this->userManager->method('get')->willReturn(value: null);
		$this->adminTemplateService->expects($this->never())->method('getUserGroupIdsFor');
		$this->defaultMapper->expects($this->never())->method('findByGroupId');

		$this->assertFalse($this->service->hasRoleLayoutDefaultsFor(userId: 'ghost'));
	}//end testAnUnknownUserHasNoRoleLayoutDefaults()

	/**
	 * Only a group the user is in, in group order, with rows, counts.
	 *
	 * @return void
	 */
	public function testRoleLayoutDefaultsComeFromTheFirstOrderedGroupWithRows(): void {
		$this->withUserGroups(userId: 'alice', groupIds: ['staff', 'managers']);
		$this->adminSettings->method('getGroupOrder')->willReturn(value: ['admins', 'staff', 'managers']);
		$rld = new RoleLayoutDefault();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rld->setGroupId('managers');
		$this->defaultMapper->expects($this->exactly(2))->method('findByGroupId')->willReturnCallback(
			static fn (string $groupId): array => ($groupId === 'managers') ? [$rld] : []
		);

		$this->assertTrue($this->service->hasRoleLayoutDefaultsFor(userId: 'alice'));
	}//end testRoleLayoutDefaultsComeFromTheFirstOrderedGroupWithRows()

	/**
	 * No ordered group of the user carries rows: nothing applies and an
	 * empty dashboard is left empty.
	 *
	 * @return void
	 */
	public function testNoGroupWithRowsSeedsNothing(): void {
		$dashboard = new Dashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(5);
		$this->placementMapper->method('findByDashboardId')->willReturn(value: []);
		$this->withUserGroups(userId: 'alice', groupIds: ['staff']);
		$this->adminSettings->method('getGroupOrder')->willReturn(value: ['staff']);
		$this->defaultMapper->method('findByGroupId')->willReturn(value: []);
		$this->placementMapper->expects($this->never())->method('insert');

		$this->assertFalse($this->service->hasRoleLayoutDefaultsFor(userId: 'alice'));
		$this->assertSame(expected: 0, actual: $this->service->seedLayoutFromRoleDefaults(userId: 'alice', dashboard: $dashboard));
	}//end testNoGroupWithRowsSeedsNothing()
}//end class
