<?php

/**
 * DashboardMetadataControllerTest
 *
 * Covers REQ-MDFL-004 / REQ-MDFL-005 / REQ-MDFL-006 / REQ-MDFL-008 —
 * the per-dashboard metadata read/write endpoints, ownership gating,
 * and validation-error response shape.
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

use OCA\LaunchPad\Controller\MetadataApiCaller;
use OCA\LaunchPad\Controller\MetadataSources;
use OCA\LaunchPad\Controller\DashboardMetadataController;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\MetadataField;
use OCA\LaunchPad\Exception\InvalidMetadataFieldException;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\MetadataService;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\LaunchPad\Controller\ResponseHelper;
use Psr\Log\NullLogger;
use OCA\LaunchPad\Controller\UserResponses;

class DashboardMetadataControllerTest extends TestCase {
	/** @var MetadataService&MockObject */
	private MetadataService $metadataService;
	/** @var DashboardMapper&MockObject */
	private DashboardMapper $dashboardMapper;
	/** @var PermissionService&MockObject */
	private PermissionService $permissionService;
	/** @var IRequest&MockObject */
	private IRequest $request;
	/** @var ActionAuthService&MockObject */
	private ActionAuthService $actionAuth;
	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	protected function setUp(): void {
		$this->metadataService = $this->createMock(MetadataService::class);
		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->permissionService = $this->createMock(PermissionService::class);
		$this->request = $this->createMock(IRequest::class);
		$this->actionAuth = $this->createMock(ActionAuthService::class);
		$this->userSession = $this->createMock(IUserSession::class);

		// Default: permission checks allow access (overridden per test where needed).
	}

	private function controller(?string $userId): DashboardMetadataController {
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$this->userSession->method('getUser')->willReturn($user);
		} else {
			$this->userSession->method('getUser')->willReturn(null);
		}

		return new DashboardMetadataController(
			request: $this->request,
			caller: new MetadataApiCaller(
				sources: new MetadataSources(
					metadataService: $this->metadataService,
					dashboardMapper: $this->dashboardMapper
				),
				actionAuth: $this->actionAuth,
				userSession: $this->userSession
			),
			permissionService: $this->permissionService,
			context: new UserResponses(userId: $userId, responseHelper: new ResponseHelper(logger: new NullLogger()))
		);
	}

	private function makeDashboard(
		string $uuid,
		?string $userId = null,
		?string $groupId = null,
		string $type = Dashboard::TYPE_USER,
	): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId(1);
		$dashboard->setUuid($uuid);
		if ($userId !== null) {
			$dashboard->setUserId($userId);
		}
		if ($groupId !== null) {
			$dashboard->setGroupId($groupId);
		}
		$dashboard->setType($type);
		return $dashboard;
	}

	public function testGetMetadataUnauthorisedWithoutUser(): void {
		$controller = $this->controller(null);
		$response = $controller->getMetadata('abc');
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testGetMetadata404WhenDashboardMissing(): void {
		$this->dashboardMapper->method('findByUuid')
			->willThrowException(new DoesNotExistException(''));

		$controller = $this->controller('alice');
		$response = $controller->getMetadata('abc');
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testGetMetadataForbiddenForNonOwner(): void {
		$dashboard = $this->makeDashboard('abc', userId: 'bob');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->permissionService->method('canViewDashboard')->willReturn(false);

		$controller = $this->controller('alice');
		$response = $controller->getMetadata('abc');
		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testGetMetadataReturnsMapForOwner(): void {
		$dashboard = $this->makeDashboard('abc', userId: 'alice');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->permissionService->method('canViewDashboard')->willReturn(true);
		$this->metadataService->method('getMetadataForDashboard')
			->with('abc')
			->willReturn(['department' => 'marketing']);

		$controller = $this->controller('alice');
		$response = $controller->getMetadata('abc');
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(expected: '{"department":"marketing"}', actual: $response->render());
	}

	/**
	 * No values is the empty object `{}`, not the empty list `[]` an empty
	 * PHP array encodes to.
	 *
	 * @return void
	 */
	public function testGetMetadataWithoutValuesIsAnEmptyObject(): void {
		$dashboard = $this->makeDashboard(uuid: 'abc', userId: 'alice');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->permissionService->method('canViewDashboard')->willReturn(true);
		$this->metadataService->method('getMetadataForDashboard')->willReturn([]);

		$response = $this->controller(userId: 'alice')->getMetadata(uuid: 'abc');
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: '{}', actual: $response->render());
	}

	/**
	 * Keys may be all digits; they stay object keys rather than turning the
	 * answer into a list.
	 *
	 * @return void
	 */
	public function testSetMetadataWithDigitKeysAnswersAnObject(): void {
		$dashboard = $this->makeDashboard(uuid: 'abc', userId: 'alice');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->permissionService->method('canEditDashboardMetadata')->willReturn(true);
		$this->metadataService->method('setMetadataForDashboard')->willReturn(['0' => 'a', '1' => 'b']);

		$response = $this->controller(userId: 'alice')->setMetadata(uuid: 'abc', metadata: ['0' => 'a', '1' => 'b']);
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: '{"0":"a","1":"b"}', actual: $response->render());
	}

	public function testGetMetadataAllowsGroupMember(): void {
		$dashboard = $this->makeDashboard('abc', groupId: 'team', type: Dashboard::TYPE_GROUP_SHARED);
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->permissionService->method('canViewDashboard')->willReturn(true);
		$this->metadataService->method('getMetadataForDashboard')->willReturn([]);

		$controller = $this->controller('alice');
		$response = $controller->getMetadata('abc');
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testSetMetadataValidationErrorReturns400(): void {
		$dashboard = $this->makeDashboard('abc', userId: 'alice');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->permissionService->method('canEditDashboardMetadata')->willReturn(true);
		$this->metadataService->method('setMetadataForDashboard')
			->willThrowException(new InvalidMetadataFieldException("Field 'Priority' must be a valid number"));

		$controller = $this->controller('alice');
		$response = $controller->setMetadata('abc', ['priority' => 'banana']);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(InvalidMetadataFieldException::ERROR_CODE, $response->getData()['error']);
	}

	public function testSetMetadata404WhenDashboardMissing(): void {
		$this->dashboardMapper->method('findByUuid')->willThrowException(new DoesNotExistException(''));
		$this->metadataService->expects($this->never())->method('setMetadataForDashboard');

		$response = $this->controller('alice')->setMetadata('abc', ['department' => 'marketing']);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testSetMetadataForbiddenWithoutTheEditRight(): void {
		$this->dashboardMapper->method('findByUuid')->willReturn($this->makeDashboard('abc', userId: 'bob'));
		$this->permissionService->expects($this->once())->method('canEditDashboardMetadata')->with('alice', 1)->willReturn(false);
		$this->metadataService->expects($this->never())->method('setMetadataForDashboard');

		$response = $this->controller('alice')->setMetadata('abc', ['department' => 'marketing']);
		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testSetMetadataSuccessReturnsUpdated(): void {
		$dashboard = $this->makeDashboard('abc', userId: 'alice');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->permissionService->method('canEditDashboardMetadata')->willReturn(true);
		$this->metadataService
			->expects($this->once())
			->method('setMetadataForDashboard')
			->with('abc', ['department' => 'marketing'])
			->willReturn(['department' => 'marketing']);

		$controller = $this->controller('alice');
		$response = $controller->setMetadata('abc', ['department' => 'marketing']);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(expected: '{"department":"marketing"}', actual: $response->render());
	}

	/**
	 * A dashboard owner who is not an administrator can read the field
	 * definitions, so the Details tab can render one control per field
	 * (dashboard-language-and-details-tabs REQ-MDUI-002).
	 */
	public function testAnyLoggedInUserCanReadTheFieldDefinitions(): void {
		$field = new MetadataField();
		$field->setFieldKey('department');
		$field->setLabel('Department');
		$field->setType('select');
		$field->setOptions('["HR","Finance"]');
		$this->metadataService->method('listFields')->willReturn([$field]);

		$response = $this->controller('sanne')->fields();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('department', $response->getData()['fields'][0]['key']);
		$this->assertSame(['HR', 'Finance'], $response->getData()['fields'][0]['options']);
	}

	public function testFieldDefinitionsNeedALogin(): void {
		$response = $this->controller(null)->fields();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}
}
