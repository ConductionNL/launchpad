<?php

/**
 * VersionAccessTest
 *
 * Who may open a dashboard's versions, and the backend check.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-versioning/spec.md
 */

declare(strict_types=1);

namespace Unit\Service\Versions;

use Exception;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\Versions\VersionAccess;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for VersionAccess.
 */
#[CoversClass(VersionAccess::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
class VersionAccessTest extends TestCase {

	/**
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager $groups;

	/**
	 * @var PermissionService&MockObject
	 */
	private PermissionService $permissions;

	/**
	 * Build the guard around mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->groups = $this->createMock(IGroupManager::class);
		$this->permissions = $this->createMock(PermissionService::class);
	}//end setUp()

	/**
	 * A dashboard owned by the given user, with id 5.
	 *
	 * @param string $owner The owner's user id.
	 *
	 * @return Dashboard The dashboard.
	 */
	private function dashboard(string $owner): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId(5);
		$dashboard->setUserId($owner);
		return $dashboard;
	}//end dashboard()

	/**
	 * The owner may open the versions without any further lookup.
	 *
	 * @return void
	 */
	public function testTheOwnerMayOpenTheVersions(): void {
		$this->groups->expects($this->never())->method('isAdmin');

		(new VersionAccess(groupManager: $this->groups, permissions: $this->permissions))
			->assertMayOpen(dashboard: $this->dashboard(owner: 'alice'), actorUserId: 'alice');
		$this->addToAssertionCount(1);
	}//end testTheOwnerMayOpenTheVersions()

	/**
	 * An administrator may open them.
	 *
	 * @return void
	 */
	public function testAnAdministratorMayOpenTheVersions(): void {
		$this->groups->method('isAdmin')->with(userId: 'root')->willReturn(true);

		(new VersionAccess(groupManager: $this->groups))
			->assertMayOpen(dashboard: $this->dashboard(owner: 'alice'), actorUserId: 'root');
		$this->addToAssertionCount(1);
	}//end testAnAdministratorMayOpenTheVersions()

	/**
	 * A person who may change the dashboard may open its versions.
	 *
	 * @return void
	 */
	public function testAPersonWhoMayEditTheDashboardMayOpenTheVersions(): void {
		$this->groups->method('isAdmin')->willReturn(false);
		$this->permissions->method('canEditDashboard')->with(userId: 'bob', dashboardId: 5)->willReturn(true);

		(new VersionAccess(groupManager: $this->groups, permissions: $this->permissions))
			->assertMayOpen(dashboard: $this->dashboard(owner: 'alice'), actorUserId: 'bob');
		$this->addToAssertionCount(1);
	}//end testAPersonWhoMayEditTheDashboardMayOpenTheVersions()

	/**
	 * A plain reader is refused.
	 *
	 * @return void
	 */
	public function testAPlainReaderIsRefused(): void {
		$this->groups->method('isAdmin')->willReturn(false);
		$this->permissions->method('canEditDashboard')->willReturn(false);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage(DashboardVersionService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN);
		(new VersionAccess(groupManager: $this->groups, permissions: $this->permissions))
			->assertMayOpen(dashboard: $this->dashboard(owner: 'alice'), actorUserId: 'carol');
	}//end testAPlainReaderIsRefused()

	/**
	 * A group manager that fails never authorises the caller.
	 *
	 * @return void
	 */
	public function testAFailingGroupManagerNeverAuthorises(): void {
		$this->groups->method('isAdmin')->willThrowException(new \RuntimeException('ldap down'));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage(DashboardVersionService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN);
		(new VersionAccess(groupManager: $this->groups))
			->assertMayOpen(dashboard: $this->dashboard(owner: 'alice'), actorUserId: 'carol');
	}//end testAFailingGroupManagerNeverAuthorises()

	/**
	 * A database-backed dashboard keeps versions; the check passes.
	 *
	 * @return void
	 */
	public function testADatabaseBackedDashboardIsAvailable(): void {
		$access = new VersionAccess(groupManager: $this->groups);
		$dashboard = $this->dashboard(owner: 'alice');

		$this->assertFalse($access->isGroupfolderBacked(dashboard: $dashboard));
		$access->assertAvailable(dashboard: $dashboard);
	}//end testADatabaseBackedDashboardIsAvailable()
}//end class
