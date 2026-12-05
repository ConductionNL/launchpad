<?php

/**
 * AdminOrgNavigationControllerTest
 *
 * The former organisation menu endpoints answer 410 Gone with the dashboard
 * the menu went to (menu-widget task 6).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\AdminOrgNavigationController;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\OrgMenuMigration;
use OCA\LaunchPad\Service\RequestGuard;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\AppFramework\OCS\OCSForbiddenException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-6
 */
class AdminOrgNavigationControllerTest extends TestCase {

	/** @var OrgMenuMigration&MockObject */
	private $migration;

	/** @var DashboardMapper&MockObject */
	private $dashboards;

	/** @var IGroupManager&MockObject */
	private $groupManager;

	/** @var IUserSession&MockObject */
	private $userSession;

	/** @var ActionAuthService&MockObject */
	private $actionAuth;

	/** @var AdminOrgNavigationController The controller under test. */
	private AdminOrgNavigationController $controller;

	/**
	 * Build the controller over mocked services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->migration    = $this->createMock(originalClassName: OrgMenuMigration::class);
		$this->dashboards   = $this->createMock(originalClassName: DashboardMapper::class);
		$this->groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$this->userSession  = $this->createMock(originalClassName: IUserSession::class);
		$this->actionAuth   = $this->createMock(originalClassName: ActionAuthService::class);

		$this->controller = new AdminOrgNavigationController(
			request: $this->createMock(originalClassName: IRequest::class),
			migration: $this->migration,
			dashboards: $this->dashboards,
			guard: new RequestGuard(userSession: $this->userSession, groupManager: $this->groupManager, actionAuth: $this->actionAuth),
		);
	}//end setUp()

	/**
	 * Sign a user in.
	 *
	 * @param string $uid   The user id.
	 * @param bool   $admin Whether the user is an administrator.
	 *
	 * @return void
	 */
	private function loginAs(string $uid, bool $admin): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->with($uid)->willReturn($admin);
	}//end loginAs()

	/**
	 * Record a migration onto a dashboard.
	 *
	 * @param string $uuid The dashboard uuid.
	 * @param string $name The dashboard name.
	 * @param string $slug The dashboard slug.
	 *
	 * @return void
	 */
	private function migratedTo(string $uuid, string $name, string $slug): void {
		$this->migration->method('recorded')->willReturn(['dashboardUuid' => $uuid, 'placementIds' => [7]]);
		$dashboard = new Dashboard();
		$dashboard->setUuid($uuid);
		$dashboard->setName($name);
		$dashboard->setSlug($slug);
		$this->dashboards->method('findByUuid')->with($uuid)->willReturn($dashboard);
	}//end migratedTo()

	/**
	 * The read answers 410 and names the dashboard.
	 *
	 * @return void
	 */
	public function testTheReadIsGoneAndNamesTheDashboard(): void {
		$this->loginAs(uid: 'bob', admin: false);
		$this->migratedTo(uuid: 'd-1', name: 'Today', slug: 'today');

		$response = $this->controller->getOrgNavigation();

		$this->assertSame(expected: Http::STATUS_GONE, actual: $response->getStatus());
		$this->assertSame(expected: 'd-1', actual: $response->getData()['dashboardUuid']);
		$this->assertSame(expected: 'Today', actual: $response->getData()['dashboardName']);
		$this->assertSame(expected: 'today', actual: $response->getData()['dashboardSlug']);
	}//end testTheReadIsGoneAndNamesTheDashboard()

	/**
	 * A visitor is refused before anything is read.
	 *
	 * @return void
	 */
	public function testTheReadRefusesAVisitorFirst(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->migration->expects($this->never())->method('recorded');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller->getOrgNavigation()->getStatus());
	}//end testTheReadRefusesAVisitorFirst()

	/**
	 * The read keeps its action check.
	 *
	 * @return void
	 */
	public function testTheReadKeepsTheActionCheck(): void {
		$this->loginAs(uid: 'bob', admin: false);
		$this->actionAuth->method('requireAction')->willThrowException(new OCSForbiddenException());

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller->getOrgNavigation()->getStatus());
	}//end testTheReadKeepsTheActionCheck()

	/**
	 * The write answers 410 for an administrator.
	 *
	 * @return void
	 */
	public function testTheWriteIsGoneForAnAdministrator(): void {
		$this->loginAs(uid: 'alice', admin: true);
		$this->migratedTo(uuid: 'd-1', name: 'Today', slug: 'today');

		$response = $this->controller->updateOrgNavigation();

		$this->assertSame(expected: Http::STATUS_GONE, actual: $response->getStatus());
		$this->assertSame(expected: 'd-1', actual: $response->getData()['dashboardUuid']);
	}//end testTheWriteIsGoneForAnAdministrator()

	/**
	 * The write refuses a non-administrator first.
	 *
	 * @return void
	 */
	public function testTheWriteRefusesANonAdministrator(): void {
		$this->loginAs(uid: 'bob', admin: false);
		$this->migration->expects($this->never())->method('recorded');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller->updateOrgNavigation()->getStatus());
	}//end testTheWriteRefusesANonAdministrator()

	/**
	 * Without a migration no dashboard is named.
	 *
	 * @return void
	 */
	public function testNothingMigratedNamesNoDashboard(): void {
		$this->loginAs(uid: 'bob', admin: false);
		$this->migration->method('recorded')->willReturn(['dashboardUuid' => '', 'placementIds' => []]);
		$this->dashboards->expects($this->never())->method('findByUuid');

		$response = $this->controller->getOrgNavigation();

		$this->assertSame(expected: Http::STATUS_GONE, actual: $response->getStatus());
		$this->assertSame(expected: '', actual: $response->getData()['dashboardUuid']);
	}//end testNothingMigratedNamesNoDashboard()

	/**
	 * A deleted dashboard is not named.
	 *
	 * @return void
	 */
	public function testADeletedDashboardIsNotNamed(): void {
		$this->loginAs(uid: 'bob', admin: false);
		$this->migration->method('recorded')->willReturn(['dashboardUuid' => 'gone', 'placementIds' => [7]]);
		$this->dashboards->method('findByUuid')->willThrowException(new DoesNotExistException('none'));

		$data = $this->controller->getOrgNavigation()->getData();

		$this->assertSame(expected: '', actual: $data['dashboardUuid']);
		$this->assertSame(expected: '', actual: $data['dashboardName']);
	}//end testADeletedDashboardIsNotNamed()
}//end class
