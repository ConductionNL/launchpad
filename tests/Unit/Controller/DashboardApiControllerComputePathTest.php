<?php

/**
 * DashboardApiController ComputePath Test.
 *
 * Covers the `GET /api/dashboards/{uuid}/path` endpoint that powers the
 * frontend's outbound URL sync: every sidebar switch fetches the active
 * dashboard's canonical slug-chain so the address bar mirrors the state.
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

use OCA\LaunchPad\Controller\DashboardApiServices;
use OCA\LaunchPad\Controller\DashboardApiHistory;
use OCA\LaunchPad\Controller\RequestActor;
use OCA\LaunchPad\Controller\DashboardApiController;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\AnalyticsService;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Db\Dashboard;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\LaunchPad\Controller\ResponseHelper;
use Psr\Log\NullLogger;
use OCA\LaunchPad\Controller\ActorResponses;
use OCA\LaunchPad\Controller\DashboardApiAccess;
use OCA\LaunchPad\Controller\UserResponses;

/**
 * Unit tests for the canonical-path lookup endpoint.
 */
class DashboardApiControllerComputePathTest extends TestCase {

	/**
	 * @var IRequest&MockObject
	 */
	private $request;

	/**
	 * @var DashboardTreeService&MockObject
	 */
	private $treeService;

	/** @var IUserSession&MockObject */
	private $userSession;

	/** @var DashboardService&MockObject */
	private $dashboardService;

	/** @var PermissionService&MockObject */
	private $permissionService;

	protected function setUp(): void {
		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->treeService = $this->createMock(originalClassName: DashboardTreeService::class);
		$this->userSession = $this->createMock(originalClassName: IUserSession::class);
		$this->dashboardService = $this->createMock(originalClassName: DashboardService::class);
		$this->permissionService = $this->createMock(originalClassName: PermissionService::class);
	}//end setUp()

	/**
	 * Let the uuid resolve to a dashboard with id 7 that the caller may or may not view.
	 *
	 * @param bool $visible Whether the caller may view it.
	 *
	 * @return void
	 */
	private function dashboardResolves(bool $visible): void {
		$dashboard = new Dashboard();
		$dashboard->setId(7);
		$this->dashboardService->method('findByUuid')->willReturn($dashboard);
		$this->permissionService->method('canViewDashboard')
			->with('alice', 7)
			->willReturn($visible);
	}//end dashboardResolves()

	/**
	 * Build the controller with the given user ID (or null for anonymous).
	 */
	private function makeController(?string $userId): DashboardApiController {
		$user = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}

		$this->userSession->method('getUser')->willReturn($user);

		return new DashboardApiController(
			request: $this->request,
			services: new DashboardApiServices(
				dashboardService: $this->dashboardService
			),
			access: new DashboardApiAccess(permissionService: $this->permissionService, history: new DashboardApiHistory(
				treeService: $this->treeService,
				versionService: $this->createMock(originalClassName: DashboardVersionService::class),
				analyticsService: $this->createMock(originalClassName: AnalyticsService::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class)
			)),
			context: new ActorResponses(actor: new RequestActor(
				userSession: $this->userSession,
				actionAuth: $this->createMock(originalClassName: ActionAuthService::class)
			), responses: new UserResponses(userId: $userId, responseHelper: new ResponseHelper(logger: new NullLogger())))
		);
	}//end makeController()

	/**
	 * Anonymous calls MUST return 401 — the endpoint is `NoAdminRequired`
	 * but still requires a session.
	 *
	 * @return void
	 */
	public function testReturnsUnauthorizedForAnonymousCaller(): void {
		$controller = $this->makeController(userId: null);

		$this->treeService->expects(matcher: $this->never())
			->method(constraint: 'computePath');

		$response = $controller->computePath(uuid: 'abc');

		$this->assertSame(
			expected: Http::STATUS_UNAUTHORIZED,
			actual: $response->getStatus()
		);
	}//end testReturnsUnauthorizedForAnonymousCaller()

	/**
	 * Empty uuid path argument MUST return 400 with the
	 * `missing_uuid` error code.
	 *
	 * @return void
	 */
	public function testReturnsBadRequestWhenUuidIsEmpty(): void {
		$controller = $this->makeController(userId: 'alice');

		$this->treeService->expects(matcher: $this->never())
			->method(constraint: 'computePath');

		$response = $controller->computePath(uuid: '');
		$data = $response->getData();

		$this->assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $response->getStatus()
		);
		$this->assertSame(expected: 'missing_uuid', actual: $data['error']);
	}//end testReturnsBadRequestWhenUuidIsEmpty()

	/**
	 * Happy path — tree service returns a path, controller surfaces it
	 * inside the standard `{path: ...}` envelope.
	 *
	 * @return void
	 */
	public function testReturnsPathFromTreeService(): void {
		$controller = $this->makeController(userId: 'alice');
		$this->dashboardResolves(visible: true);

		$this->treeService->expects(matcher: $this->once())
			->method(constraint: 'computePath')
			->with('abc-123')
			->willReturn(value: '/finance/q1');

		$response = $controller->computePath(uuid: 'abc-123');
		$data = $response->getData();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: '/finance/q1', actual: $data['path']);
	}//end testReturnsPathFromTreeService()

	/**
	 * Empty path from the tree service is a valid response — dashboards
	 * with NULL slugs are unaddressable but legal. The endpoint MUST
	 * return 200 with an empty path so the frontend can distinguish
	 * "no URL update needed" from "lookup failed".
	 *
	 * @return void
	 */
	public function testReturnsEmptyPathAsValidResponse(): void {
		$controller = $this->makeController(userId: 'alice');
		$this->dashboardResolves(visible: true);

		$this->treeService->expects(matcher: $this->once())
			->method(constraint: 'computePath')
			->with('no-slug-uuid')
			->willReturn(value: '');

		$response = $controller->computePath(uuid: 'no-slug-uuid');
		$data = $response->getData();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: '', actual: $data['path']);
	}//end testReturnsEmptyPathAsValidResponse()

	/**
	 * A dashboard the caller may not view answers an empty path, so its
	 * slug chain does not leak; the tree service is never asked.
	 *
	 * @return void
	 */
	public function testReturnsEmptyPathForADashboardTheCallerMayNotView(): void {
		$controller = $this->makeController(userId: 'alice');
		$this->dashboardResolves(visible: false);

		$this->treeService->expects(matcher: $this->never())
			->method(constraint: 'computePath');

		$response = $controller->computePath(uuid: 'someone-elses');
		$data = $response->getData();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: '', actual: $data['path']);
	}//end testReturnsEmptyPathForADashboardTheCallerMayNotView()

	/**
	 * A uuid that resolves to nothing answers an empty path, as before.
	 *
	 * @return void
	 */
	public function testReturnsEmptyPathForAnUnknownUuid(): void {
		$controller = $this->makeController(userId: 'alice');
		$this->dashboardService->method('findByUuid')
			->willThrowException(new DoesNotExistException('none'));

		$this->treeService->expects(matcher: $this->never())
			->method(constraint: 'computePath');

		$response = $controller->computePath(uuid: 'missing');
		$data = $response->getData();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: '', actual: $data['path']);
	}//end testReturnsEmptyPathForAnUnknownUuid()
}//end class
