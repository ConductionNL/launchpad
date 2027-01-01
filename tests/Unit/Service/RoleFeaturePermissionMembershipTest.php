<?php

/**
 * RoleFeaturePermissionService membership scenarios
 *
 * Pins the two role-resolution scenarios that follow a user's group
 * membership: a changed membership shows on the next request, and a user
 * whose groups have no permission row is not filtered.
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

use OCA\LaunchPad\Db\RoleFeaturePermission;
use OCA\LaunchPad\Db\RoleFeaturePermissionMapper;
use OCA\LaunchPad\Db\RoleLayoutDefaultMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * A user's effective widget set follows the groups the user is in.
 */
class RoleFeaturePermissionMembershipTest extends TestCase {
	/**
	 * One request's service: the user is in the given groups, the stored rows are the given ones.
	 *
	 * @param array<int, string>                  $userGroups The groups the user belongs to on this request
	 * @param array<int, RoleFeaturePermission>   $rows       The permission rows of the user's groups
	 * @param array<int, string>                  $order      The admin's group order
	 *
	 * @return RoleFeaturePermissionService
	 */
	private function serviceFor(array $userGroups, array $rows, array $order): RoleFeaturePermissionService {
		$groupManager = $this->createStub(type: IGroupManager::class);
		$groupManager->method(constraint: 'isAdmin')->willReturn(value: false);

		$userManager = $this->createStub(type: IUserManager::class);
		$userManager->method(constraint: 'get')->willReturn(value: $this->createStub(type: IUser::class));

		$templates = $this->createStub(type: AdminTemplateService::class);
		$templates->method(constraint: 'getUserGroupIdsFor')->willReturn(value: $userGroups);

		$settings = $this->createStub(type: AdminSettingsService::class);
		$settings->method(constraint: 'getGroupOrder')->willReturn(value: $order);

		$mapper = $this->createStub(type: RoleFeaturePermissionMapper::class);
		$mapper->method(constraint: 'findByGroupIds')->willReturn(value: $rows);
		$mapper->method(constraint: 'findByGroupId')->willThrowException(exception: new DoesNotExistException(msg: 'no row'));

		return new RoleFeaturePermissionService(
			permissionMapper: $mapper,
			defaultMapper: $this->createStub(type: RoleLayoutDefaultMapper::class),
			placementMapper: $this->createStub(type: WidgetPlacementMapper::class),
			adminSettings: $settings,
			adminTemplateService: $templates,
			userManager: $userManager,
			groupManager: $groupManager,
		);
	}//end serviceFor()

	/**
	 * A permission row for one group.
	 *
	 * @param string             $groupId The group
	 * @param array<int, string> $allowed The allowed widget ids
	 *
	 * @return RoleFeaturePermission
	 */
	private function row(string $groupId, array $allowed): RoleFeaturePermission {
		$entity = new RoleFeaturePermission();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setName('perm-' . $groupId);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setGroupId($groupId);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setAllowedWidgets(json_encode(value: $allowed));
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setDeniedWidgets(json_encode(value: []));
		return $entity;
	}//end row()

	/**
	 * Adding the user to a higher-priority group changes the set on the next request, and the old set no longer applies.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md
	 *
	 * @return void
	 */
	public function testAMembershipChangeShowsOnTheNextRequest(): void {
		$employees = $this->row(groupId: 'medewerkers', allowed: ['activity']);
		$managers  = $this->row(groupId: 'managers', allowed: ['reports']);
		$order     = ['managers', 'medewerkers'];

		$before = $this->serviceFor(userGroups: ['medewerkers'], rows: [$employees], order: $order);
		$this->assertSame(expected: ['activity'], actual: $before->getAllowedWidgetIds(userId: 'noor.yilmaz'));

		$after = $this->serviceFor(userGroups: ['medewerkers', 'managers'], rows: [$employees, $managers], order: $order);
		$set   = $after->getAllowedWidgetIds(userId: 'noor.yilmaz');

		// The managers row comes first in the group order and the medewerkers row widens it.
		$this->assertSame(expected: ['activity', 'reports'], actual: $set);
	}//end testAMembershipChangeShowsOnTheNextRequest()

	/**
	 * Rows exist for another group only, and no default row: the user is not filtered.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md
	 *
	 * @return void
	 */
	public function testPermissionsForOtherGroupsLeaveTheUserUnfiltered(): void {
		$service = $this->serviceFor(userGroups: ['medewerkers'], rows: [], order: ['managers', 'medewerkers']);

		$this->assertNull(actual: $service->getAllowedWidgetIds(userId: 'jan.de.vries'));
		$this->assertTrue(condition: $service->isWidgetAllowed(userId: 'jan.de.vries', widgetId: 'anything'));
	}//end testPermissionsForOtherGroupsLeaveTheUserUnfiltered()
}
