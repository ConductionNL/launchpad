<?php

/**
 * Who an announcement is addressed to: template groups, clone holders, shares and group dashboards.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\PlacementAudience;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

class PlacementAudienceTest extends TestCase {

	/**
	 * @param array<string, string[]> $groups Group id to member uids.
	 * @param array<int, array>       $shares Shares by dashboard id.
	 *
	 * @return PlacementAudience The audience under test.
	 */
	private function audience(array $groups=[], array $shares=[]): PlacementAudience {
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('get')->willReturnCallback(
			function (string $gid) use ($groups): ?IGroup {
				if (isset($groups[$gid]) === false) {
					return null;
				}

				$members = array_map(
					function (string $uid): IUser {
						$user = $this->createMock(IUser::class);
						$user->method('getUID')->willReturn($uid);
						return $user;
					},
					$groups[$gid]
				);
				$group   = $this->createMock(IGroup::class);
				$group->method('getUsers')->willReturn($members);
				return $group;
			}
		);
		$shareMapper = $this->createMock(DashboardShareMapper::class);
		$shareMapper->method('findByDashboardId')->willReturnCallback(static fn (int $id): array => ($shares[$id] ?? []));

		return new PlacementAudience(groupManager: $manager, shareMapper: $shareMapper);
	}

	/**
	 * @param int         $id       The dashboard id.
	 * @param string      $type     The dashboard type.
	 * @param string|null $userId   The owner.
	 * @param string|null $groupId  The group of a group dashboard.
	 * @param array       $targets  The template's target groups.
	 *
	 * @return Dashboard A dashboard with the given type and owner.
	 */
	private function dashboard(int $id, string $type, ?string $userId=null, ?string $groupId=null, array $targets=[]): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setType($type);
		$dashboard->setUserId($userId);
		$dashboard->setGroupId($groupId);
		$dashboard->setTargetGroups(json_encode($targets));

		return $dashboard;
	}

	/**
	 * @param int $dashboardId The dashboard it sits on.
	 *
	 * @return WidgetPlacement A placement on the dashboard.
	 */
	private function placement(int $dashboardId): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setDashboardId($dashboardId);

		return $placement;
	}

	/**
	 * @param string $with The user or group id.
	 * @param string $type The share type.
	 *
	 * @return DashboardShare A share with a user or a group.
	 */
	private function share(string $with, string $type): DashboardShare {
		$share = new DashboardShare();
		$share->setShareWith($with);
		$share->setShareType($type);

		return $share;
	}

	/**
	 * @param Dashboard[] $dashboards Dashboards by id.
	 *
	 * @return \Closure Maps a placement to its dashboard.
	 */
	private function lookup(array $dashboards): \Closure {
		return static fn (WidgetPlacement $placement): ?Dashboard => ($dashboards[(int)$placement->getDashboardId()] ?? null);
	}

	public function testTemplateGroupsGiveTheirLiveMembersSortedAndWithoutDuplicates(): void {
		$dashboards = [1 => $this->dashboard(1, Dashboard::TYPE_ADMIN_TEMPLATE, targets: ['staff', 'ops', 'gone'])];
		$audience   = $this->audience(groups: ['staff' => ['carol', 'alice'], 'ops' => ['alice', 'bob']]);

		$ids = $audience->resolve(array_map($this->lookup($dashboards), [$this->placement(1)]));

		$this->assertSame(['alice', 'bob', 'carol'], $ids);
	}

	public function testATemplateWithoutGroupsFallsBackToTheRecipientsHoldingAClone(): void {
		$dashboards = [
			1 => $this->dashboard(1, Dashboard::TYPE_ADMIN_TEMPLATE),
			2 => $this->dashboard(2, Dashboard::TYPE_USER, userId: 'dave'),
			3 => $this->dashboard(3, Dashboard::TYPE_USER, userId: ''),
		];

		$ids = $this->audience()->resolve(
			array_map($this->lookup($dashboards), [$this->placement(1), $this->placement(2), $this->placement(3), $this->placement(9)])
		);

		$this->assertSame(['dave'], $ids);
	}

	public function testTheRecipientsOfASharedPersonalDashboardJoinIncludingGroupMembers(): void {
		$dashboards = [2 => $this->dashboard(2, Dashboard::TYPE_USER, userId: 'dave')];
		$shares     = [2 => [
			$this->share('erin', DashboardShare::SHARE_TYPE_USER),
			$this->share('team', DashboardShare::SHARE_TYPE_GROUP),
			$this->share('', DashboardShare::SHARE_TYPE_USER),
		]];

		$ids = $this->audience(groups: ['team' => ['frank']], shares: $shares)->resolve(
			array_map($this->lookup($dashboards), [$this->placement(2)])
		);

		$this->assertSame(['dave', 'erin', 'frank'], $ids);
	}

	public function testTheSharesComeFromTheHoldersReadAlreadyWhenGiven(): void {
		$dashboards = [2 => $this->dashboard(2, Dashboard::TYPE_USER, userId: 'dave')];
		$holders    = ['shares' => [2 => [$this->share('gina', DashboardShare::SHARE_TYPE_USER)]]];

		$ids = $this->audience(shares: [2 => [$this->share('wrong', DashboardShare::SHARE_TYPE_USER)]])->resolve(
			array_map($this->lookup($dashboards), [$this->placement(2)]),
			$holders
		);

		$this->assertSame(['dave', 'gina'], $ids);
	}

	public function testAGroupDashboardAddsItsGroupMembersButTheDefaultGroupAddsNoOne(): void {
		$dashboards = [
			4 => $this->dashboard(4, Dashboard::TYPE_GROUP_SHARED, groupId: 'staff'),
			5 => $this->dashboard(5, Dashboard::TYPE_GROUP_SHARED, groupId: Dashboard::DEFAULT_GROUP_ID),
		];

		$ids = $this->audience(groups: ['staff' => ['hank'], Dashboard::DEFAULT_GROUP_ID => ['everyone']])->resolve(
			array_map($this->lookup($dashboards), [$this->placement(4), $this->placement(5)])
		);

		$this->assertSame(['hank'], $ids);
	}

	public function testNumericUserIdsComeBackAsStrings(): void {
		$dashboards = [1 => $this->dashboard(1, Dashboard::TYPE_ADMIN_TEMPLATE, targets: ['staff'])];

		$ids = $this->audience(groups: ['staff' => ['42', '7']])->resolve(array_map($this->lookup($dashboards), [$this->placement(1)]));

		$this->assertSame(['7', '42'], $ids);
	}
}
