<?php

/**
 * RuleApiController Security Test
 *
 * Covers the C4 ownership checks on updateRule and deleteRule: any
 * caller without ownership of the associated placement MUST be rejected
 * with a 403 (REQ-PERM-001).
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

use Exception;
use OCA\LaunchPad\Controller\RuleApiController;
use OCA\LaunchPad\Db\ConditionalRule;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\ConditionalService;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\LaunchPad\Controller\ResponseHelper;
use OCA\LaunchPad\Controller\ActionCaller;
use Psr\Log\NullLogger;
use OCA\LaunchPad\Controller\CallerResponses;
use OCA\LaunchPad\Controller\UserResponses;

/**
 * Security tests for RuleApiController::updateRule and ::deleteRule (C4).
 */
class RuleApiControllerSecurityTest extends TestCase {

	/** @var IRequest&MockObject */
	private $request;

	/** @var ConditionalService&MockObject */
	private $conditionalService;

	/** @var PermissionService&MockObject */
	private $permissionService;

	/** @var ActionAuthService&MockObject */
	private $actionAuth;

	/** @var IUserSession&MockObject */
	private $userSession;

	/**
	 * Set up shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->conditionalService = $this->createMock(ConditionalService::class);
		$this->permissionService = $this->createMock(PermissionService::class);
		$this->actionAuth = $this->createMock(ActionAuthService::class);
		$this->userSession = $this->createMock(IUserSession::class);
	}//end setUp()

	/**
	 * Build a controller for the given user.
	 *
	 * @param string|null $userId The acting user ID.
	 *
	 * @return RuleApiController
	 */
	private function makeController(?string $userId): RuleApiController {
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$this->userSession->method('getUser')->willReturn($user);
		} else {
			$this->userSession->method('getUser')->willReturn(null);
		}

		return new RuleApiController(
			request: $this->request,
			conditionalService: $this->conditionalService,
			permissionService: $this->permissionService,
			context: new CallerResponses(caller: new ActionCaller(
				actionAuth: $this->actionAuth,
				userSession: $this->userSession
			), responses: new UserResponses(userId: $userId, responseHelper: new ResponseHelper(
				logger: new NullLogger()
			)))
		);
	}//end makeController()

	/**
	 * Build a ConditionalRule fixture with the given placement ID.
	 *
	 * @param int $placementId The owning placement ID.
	 *
	 * @return ConditionalRule
	 */
	private function makeRule(int $placementId = 99): ConditionalRule {
		$rule = new ConditionalRule();
		$rule->setWidgetPlacementId($placementId);
		$rule->setRuleType('group');
		$rule->setRuleConfigArray(['key' => 'value']);
		$rule->setIsInclude(true);

		return $rule;
	}//end makeRule()

	// -----------------------------------------------------------------------
	// C4: updateRule — ownership check
	// -----------------------------------------------------------------------

	/**
	 * C4: updateRule by the placement owner MUST succeed (call service).
	 *
	 * @return void
	 */
	public function testUpdateRuleByOwnerCallsService(): void {
		$rule = $this->makeRule(placementId: 7);

		$this->conditionalService
			->expects($this->once())
			->method('findRule')
			->with(ruleId: 42)
			->willReturn($rule);

		$this->permissionService
			->expects($this->once())
			->method('verifyPlacementOwnership')
			->with(userId: 'alice', placementId: 7)
			->willReturn($this->createMock(\OCA\LaunchPad\Db\WidgetPlacement::class));

		$updatedRule = $this->makeRule(placementId: 7);
		$this->conditionalService
			->expects($this->once())
			->method('updateRule')
			->with(ruleId: 42)
			->willReturn($updatedRule);

		$controller = $this->makeController('alice');
		$response = $controller->updateRule(ruleId: 42, ruleType: 'time');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testUpdateRuleByOwnerCallsService()

	/**
	 * C4: updateRule by a non-owner MUST be rejected (verifyPlacementOwnership
	 * throws Exception → 403 envelope).
	 *
	 * @return void
	 */
	public function testUpdateRuleByNonOwnerIsRejected(): void {
		$rule = $this->makeRule(placementId: 7);

		$this->conditionalService
			->method('findRule')
			->willReturn($rule);

		$this->permissionService
			->method('verifyPlacementOwnership')
			->willThrowException(new Exception('Access denied'));

		// The service must NOT be called to perform the actual update.
		$this->conditionalService
			->expects($this->never())
			->method('updateRule');

		$controller = $this->makeController('attacker');
		$response = $controller->updateRule(ruleId: 42, ruleType: 'time');

		// ResponseHelper::error maps generic Exception to 500; the
		// assertion is that updateRule was NOT called — not just the status.
		$this->assertNotSame(Http::STATUS_OK, $response->getStatus());
	}//end testUpdateRuleByNonOwnerIsRejected()

	/**
	 * C4: updateRule MUST return 401 when the caller is anonymous.
	 *
	 * @return void
	 */
	public function testUpdateRuleReturns401ForAnonymousCaller(): void {
		$this->conditionalService->expects($this->never())->method('findRule');
		$this->conditionalService->expects($this->never())->method('updateRule');

		$controller = $this->makeController(null);
		$response = $controller->updateRule(ruleId: 42);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testUpdateRuleReturns401ForAnonymousCaller()

	// -----------------------------------------------------------------------
	// C4: deleteRule — ownership check
	// -----------------------------------------------------------------------

	/**
	 * C4: deleteRule by the placement owner MUST succeed.
	 *
	 * @return void
	 */
	public function testDeleteRuleByOwnerCallsService(): void {
		$rule = $this->makeRule(placementId: 7);

		$this->conditionalService
			->expects($this->once())
			->method('findRule')
			->with(ruleId: 55)
			->willReturn($rule);

		$this->permissionService
			->expects($this->once())
			->method('verifyPlacementOwnership')
			->with(userId: 'alice', placementId: 7)
			->willReturn($this->createMock(\OCA\LaunchPad\Db\WidgetPlacement::class));

		$this->conditionalService
			->expects($this->once())
			->method('deleteRule')
			->with(ruleId: 55);

		$controller = $this->makeController('alice');
		$response = $controller->deleteRule(ruleId: 55);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testDeleteRuleByOwnerCallsService()

	/**
	 * C4: deleteRule by a non-owner MUST be rejected and MUST NOT delete.
	 *
	 * @return void
	 */
	public function testDeleteRuleByNonOwnerIsRejected(): void {
		$rule = $this->makeRule(placementId: 7);

		$this->conditionalService
			->method('findRule')
			->willReturn($rule);

		$this->permissionService
			->method('verifyPlacementOwnership')
			->willThrowException(new Exception('Access denied'));

		$this->conditionalService
			->expects($this->never())
			->method('deleteRule');

		$controller = $this->makeController('attacker');
		$response = $controller->deleteRule(ruleId: 55);

		$this->assertNotSame(Http::STATUS_OK, $response->getStatus());
	}//end testDeleteRuleByNonOwnerIsRejected()

	/**
	 * C4: deleteRule MUST return 401 when the caller is anonymous.
	 *
	 * @return void
	 */
	public function testDeleteRuleReturns401ForAnonymousCaller(): void {
		$this->conditionalService->expects($this->never())->method('findRule');
		$this->conditionalService->expects($this->never())->method('deleteRule');

		$controller = $this->makeController(null);
		$response = $controller->deleteRule(ruleId: 55);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testDeleteRuleReturns401ForAnonymousCaller()

	/**
	 * An update with only a config and an include flag passes exactly those to the service.
	 *
	 * @return void
	 */
	public function testUpdateRulePassesConfigAndIncludeFlag(): void {
		$this->conditionalService->method('findRule')->willReturn($this->makeRule(placementId: 7));
		$this->conditionalService
			->expects($this->once())
			->method('updateRule')
			->with(ruleId: 42, data: ['ruleConfig' => ['groups' => ['hr']], 'isInclude' => false])
			->willReturn($this->makeRule(placementId: 7));

		$response = $this->makeController('alice')->updateRule(ruleId: 42, ruleConfig: ['groups' => ['hr']], isInclude: false);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testUpdateRulePassesConfigAndIncludeFlag()

	/**
	 * A service failure on add, update or delete is a generic 400, not a 403.
	 *
	 * @return void
	 */
	public function testServiceFailuresAreGenericErrors(): void {
		$this->conditionalService->method('addRule')->willThrowException(new Exception('db down'));
		$this->conditionalService->method('findRule')->willThrowException(new Exception('db down'));
		$controller = $this->makeController('alice');

		$responses = [
			$controller->addRule(placementId: 7, ruleType: 'group', ruleConfig: ['groups' => ['hr']]),
			$controller->updateRule(ruleId: 42, ruleType: 'group'),
			$controller->deleteRule(ruleId: 42),
		];

		foreach ($responses as $response) {
			$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
			$this->assertSame(['error' => 'Operation failed'], $response->getData());
		}
	}//end testServiceFailuresAreGenericErrors()

	/**
	 * A non-owner refused by the permission service gets a 403 on add, update and delete, and nothing is written.
	 *
	 * @return void
	 */
	public function testANonOwnerIsForbiddenOnEveryWrite(): void {
		$this->conditionalService->method('findRule')->willReturn($this->makeRule(placementId: 7));
		$this->permissionService->method('verifyPlacementOwnership')->willThrowException(new ForbiddenException('Access denied'));
		foreach (['addRule', 'updateRule', 'deleteRule'] as $write) {
			$this->conditionalService->expects($this->never())->method($write);
		}

		$controller = $this->makeController('mallory');
		$responses  = [
			$controller->addRule(placementId: 7, ruleType: 'group', ruleConfig: ['groups' => ['hr']]),
			$controller->updateRule(ruleId: 42, ruleType: 'group'),
			$controller->deleteRule(ruleId: 42),
		];

		foreach ($responses as $response) {
			$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
			$this->assertSame(['error' => 'Access denied'], $response->getData());
		}
	}//end testANonOwnerIsForbiddenOnEveryWrite()
	/**
	 * A rule body without a type, with an empty type, without a configuration or with an unknown type is a 400, and nothing is written.
	 *
	 * @return void
	 */
	public function testAnIncompleteRuleBodyIsABadRequest(): void {
		$this->conditionalService->expects($this->never())->method('addRule');
		$this->permissionService->expects($this->never())->method('verifyPlacementOwnership');
		$controller = $this->makeController('alice');

		$responses = [
			'no type' => $controller->addRule(placementId: 7, ruleConfig: ['groups' => ['hr']]),
			'empty type' => $controller->addRule(placementId: 7, ruleType: '', ruleConfig: ['groups' => ['hr']]),
			'no config' => $controller->addRule(placementId: 7, ruleType: 'group'),
			'unknown type' => $controller->addRule(placementId: 7, ruleType: 'weather', ruleConfig: []),
		];

		foreach ($responses as $case => $response) {
			$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus(), message: $case);
		}

		$this->assertSame(expected: $responses['no type']->getData(), actual: $responses['empty type']->getData());
	}//end testAnIncompleteRuleBodyIsABadRequest()
}//end class
