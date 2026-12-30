<?php

/**
 * UserDashboardsTest
 *
 * @category  Test
 * @package   Unit\Service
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

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\UserDashboards;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The dashboards a user reaches through a share or a group: only other users'
 * personal dashboards count as shared, and only the user's own groups' group
 * dashboards count as group dashboards.
 *
 * @covers \OCA\LaunchPad\Service\UserDashboards
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 */
class UserDashboardsTest extends TestCase {

	private DashboardMapper&MockObject $dashboardMapper;

	private DashboardShareMapper&MockObject $shareMapper;

	private AdminTemplateService&MockObject $adminTemplateService;

	private UserDashboards $subject;

	/**
	 * Build the subject over mocked mappers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dashboardMapper      = $this->createMock(DashboardMapper::class);
		$this->shareMapper          = $this->createMock(DashboardShareMapper::class);
		$this->adminTemplateService = $this->createMock(AdminTemplateService::class);
		$this->subject              = new UserDashboards(
			dashboardMapper: $this->dashboardMapper,
			shareMapper: $this->shareMapper,
			adminTemplateService: $this->adminTemplateService
		);
	}//end setUp()

	/**
	 * A dashboard of the given type, id and owner or group.
	 *
	 * @param int         $id      The id.
	 * @param string      $type    The dashboard type.
	 * @param string|null $userId  The owner.
	 * @param string|null $groupId The group.
	 *
	 * @return Dashboard The dashboard.
	 */
	private function dashboard(int $id, string $type, ?string $userId=null, ?string $groupId=null): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setType($type);
		$dashboard->setUserId($userId);
		$dashboard->setGroupId($groupId);

		return $dashboard;
	}//end dashboard()

	/**
	 * A share of the dashboard.
	 *
	 * @param int $dashboardId The dashboard.
	 *
	 * @return DashboardShare The share.
	 */
	private function share(int $dashboardId): DashboardShare {
		$share = new DashboardShare();
		$share->setDashboardId($dashboardId);

		return $share;
	}//end share()

	/**
	 * Only another user's personal dashboards are shared with the user, once each.
	 *
	 * @return void
	 */
	public function testSharedWithKeepsOnlyOtherUsersPersonalDashboards(): void {
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturn(['staff']);
		$this->shareMapper->method('findForRecipient')->willReturn([$this->share(dashboardId: 1), $this->share(dashboardId: 1), $this->share(dashboardId: 2), $this->share(dashboardId: 3), $this->share(dashboardId: 4)]);
		$this->dashboardMapper->method('findByIds')->willReturn(
			[
				$this->dashboard(id: 1, type: Dashboard::TYPE_USER, userId: 'ann'),
				$this->dashboard(id: 2, type: Dashboard::TYPE_USER, userId: 'bea'),
				$this->dashboard(id: 3, type: Dashboard::TYPE_ADMIN_TEMPLATE),
			]
		);

		$shared = $this->subject->sharedWith(userId: 'bea');

		$this->assertSame(expected: [1], actual: array_map(static fn (Dashboard $d): int => (int)$d->getId(), $shared));
	}//end testSharedWithKeepsOnlyOtherUsersPersonalDashboards()

	/**
	 * Without a share nothing is read from the dashboard mapper.
	 *
	 * @return void
	 */
	public function testSharedWithIsEmptyWithoutShares(): void {
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturn([]);
		$this->shareMapper->method('findForRecipient')->willReturn([]);
		$this->dashboardMapper->expects($this->never())->method('findByIds');

		$this->assertSame(expected: [], actual: $this->subject->sharedWith(userId: 'bea'));
	}//end testSharedWithIsEmptyWithoutShares()

	/**
	 * A user without groups reaches no group dashboard and nothing is read.
	 *
	 * @return void
	 */
	public function testGroupDashboardsAreEmptyWithoutGroups(): void {
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturn([]);
		$this->dashboardMapper->expects($this->never())->method('findVisibleToUser');

		$this->assertSame(expected: [], actual: $this->subject->groupDashboardsOf(userId: 'bea'));
	}//end testGroupDashboardsAreEmptyWithoutGroups()

	/**
	 * Only group_shared dashboards of the user's own groups count.
	 *
	 * @return void
	 */
	public function testGroupDashboardsKeepsTheMembersGroupSharedOnes(): void {
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturn(['staff']);
		$this->dashboardMapper->method('findVisibleToUser')->willReturn(
			[
				['dashboard' => $this->dashboard(id: 1, type: Dashboard::TYPE_GROUP_SHARED, groupId: 'staff')],
				['dashboard' => $this->dashboard(id: 2, type: Dashboard::TYPE_GROUP_SHARED, groupId: 'other')],
				['dashboard' => $this->dashboard(id: 3, type: Dashboard::TYPE_USER, userId: 'bea')],
			]
		);

		$groups = $this->subject->groupDashboardsOf(userId: 'bea');

		$this->assertSame(expected: [1], actual: array_map(static fn (Dashboard $d): int => (int)$d->getId(), $groups));
	}//end testGroupDashboardsKeepsTheMembersGroupSharedOnes()
}//end class
