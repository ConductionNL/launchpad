<?php

/**
 * DashboardLockApiController Test
 *
 * Covers H1 (identity leak: GET /lock must respect canViewDashboard)
 * and M2 (conflict 409 must not expose userId).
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

use OCA\LaunchPad\Controller\LockApiCaller;
use OCA\LaunchPad\Controller\LockSources;
use OCA\LaunchPad\Controller\DashboardLockApiController;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardLock;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Exception\LockConflictException;
use OCA\LaunchPad\Exception\LockForbiddenException;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\DashboardLockService;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\LaunchPad\Service\RequestGuard;
use OCP\IGroupManager;

class DashboardLockApiControllerTest extends TestCase {
	/** @var IRequest&MockObject */
	private $request;
	/** @var DashboardLockService&MockObject */
	private $lockService;
	/** @var PermissionService&MockObject */
	private $permissionService;
	/** @var DashboardMapper&MockObject */
	private $dashboardMapper;
	/** @var ActionAuthService&MockObject */
	private $actionAuth;
	/** @var IUserSession&MockObject */
	private $userSession;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->lockService = $this->createMock(DashboardLockService::class);
		$this->permissionService = $this->createMock(PermissionService::class);
		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->actionAuth = $this->createMock(ActionAuthService::class);
		$this->userSession = $this->createMock(IUserSession::class);
	}

	private function makeController(?string $userId = 'user1'): DashboardLockApiController {
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$this->userSession->method('getUser')->willReturn($user);
		} else {
			$this->userSession->method('getUser')->willReturn(null);
		}

		return new DashboardLockApiController(
			request: $this->request,
			caller: new LockApiCaller(
				sources: new LockSources(
					lockService: $this->lockService,
					dashboardMapper: $this->dashboardMapper
				),
				guard: new RequestGuard(userSession: $this->userSession, groupManager: $this->createMock(IGroupManager::class), actionAuth: $this->actionAuth)
			),
			permissionService: $this->permissionService,
			userId: $userId
		);
	}

	/**
	 * H1: GET /lock MUST return 404 when caller has no view access,
	 * rather than leaking the lock holder's identity.
	 */
	public function testGetReturns404WhenCallerCannotViewDashboard(): void {
		$dashboard = new Dashboard();
		$dashboard->setId(42);
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->permissionService
			->method('canViewDashboard')
			->willReturn(false);

		$controller = $this->makeController(userId: 'outsider');
		$response = $controller->get('some-uuid');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	/**
	 * H1: GET /lock MUST return the lock when caller has view access.
	 */
	public function testGetReturnsLockWhenCallerCanView(): void {
		$dashboard = new Dashboard();
		$dashboard->setId(42);
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->permissionService
			->method('canViewDashboard')
			->willReturn(true);

		$lock = new DashboardLock();
		$lock->setDashboardUuid('some-uuid');
		$lock->setUserId('owner');
		$lock->setDisplayName('Owner Name');
		$lock->setCreatedAt('2026-05-28 10:00:00');
		$lock->setUpdatedAt('2026-05-28 10:00:00');
		$this->lockService->method('getLockState')->willReturn($lock);

		$controller = $this->makeController(userId: 'viewer');
		$response = $controller->get('some-uuid');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	/**
	 * M2: acquire 409 response MUST NOT include userId in the lock payload.
	 */
	public function testAcquireConflictResponseDoesNotLeakUserId(): void {
		$dashboard = new Dashboard();
		$dashboard->setId(42);
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);

		$existingLock = new DashboardLock();
		$existingLock->setDashboardUuid('some-uuid');
		$existingLock->setUserId('other-user');
		$existingLock->setDisplayName('Other User');
		$existingLock->setCreatedAt('2026-05-28 10:00:00');
		$existingLock->setUpdatedAt('2026-05-28 10:00:00');

		$this->lockService
			->method('acquireLock')
			->willThrowException(new LockConflictException('Lock held by another user', $existingLock));

		$controller = $this->makeController(userId: 'user1');
		$response = $controller->acquire('some-uuid');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());

		$data = $response->getData();
		$lock = $data['lock'] ?? [];

		$this->assertArrayNotHasKey(
			'userId',
			$lock,
			'Conflict 409 response MUST NOT expose the lock holder userId'
		);
		$this->assertArrayHasKey('displayName', $lock);
	}

	/**
	 * A non-owner's DELETE of another user's lock answers 403 with the
	 * service's refusal message.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-locking/spec.md#scenario-non-owner-cannot-release-another-user-s-lock
	 */
	public function testReleaseByNonOwnerAnswers403WithTheRefusal(): void {
		$this->lockService
			->expects($this->once())
			->method('releaseLock')
			->with('d1', 'bob', true)
			->willThrowException(new LockForbiddenException(message: 'Only the lock owner or an admin can release this lock'));

		$response = $this->makeController(userId: 'bob')->release(uuid: 'd1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: 'Only the lock owner or an admin can release this lock', actual: $response->getData()['error']);
		$this->assertSame(expected: LockForbiddenException::ERROR_CODE, actual: $response->getData()['code']);
	}
}
