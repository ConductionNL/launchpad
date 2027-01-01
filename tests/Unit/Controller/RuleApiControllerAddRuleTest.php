<?php

/**
 * Unit tests for RuleApiController::addRule: auth, body validation, ownership and creation.
 *
 * @category Test
 * @package  Unit\Controller
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ActionCaller;
use OCA\LaunchPad\Controller\CallerResponses;
use OCA\LaunchPad\Controller\ResponseHelper;
use OCA\LaunchPad\Controller\RuleApiController;
use OCA\LaunchPad\Controller\UserResponses;
use OCA\LaunchPad\Db\ConditionalRule;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\ConditionalService;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\LaunchPad\Controller\RuleApiController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ActionCaller::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ResponseHelper::class)]
#[UsesClass(\OCA\LaunchPad\Db\ConditionalRule::class)]
#[UsesClass(\OCA\LaunchPad\Db\RuleEffect::class)]
#[UsesClass(\OCA\LaunchPad\Controller\CallerResponses::class)]
#[UsesClass(\OCA\LaunchPad\Controller\UserResponses::class)]
class RuleApiControllerAddRuleTest extends TestCase {
	private ConditionalService&MockObject $rules;
	private PermissionService&MockObject $permissions;
	private ActionAuthService&MockObject $actionAuth;
	private IUserSession&MockObject $session;

	protected function setUp(): void {
		$this->rules = $this->createMock(ConditionalService::class);
		$this->permissions = $this->createMock(PermissionService::class);
		$this->actionAuth = $this->createMock(ActionAuthService::class);
		$this->session = $this->createMock(IUserSession::class);
	}

	private function controller(?string $userId = 'alice'): RuleApiController {
		$user = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}
		$this->session->method('getUser')->willReturn($user);

		return new RuleApiController(
			request: $this->createMock(IRequest::class),
			conditionalService: $this->rules,
			permissionService: $this->permissions,
			context: new CallerResponses(caller: new ActionCaller(
				actionAuth: $this->actionAuth,
				userSession: $this->session
			), responses: new UserResponses(userId: $userId, responseHelper: new ResponseHelper(
				logger: new NullLogger()
			)))
		);
	}

	public function testAnonymousCallerIsRefusedBeforeAnyWork(): void {
		$this->permissions->expects($this->never())->method('verifyPlacementOwnership');
		$this->rules->expects($this->never())->method('addRule');

		$response = $this->controller(null)->addRule(placementId: 4, ruleType: 'group', ruleConfig: []);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testDeniedActionIsForbidden(): void {
		$this->actionAuth->expects($this->once())
			->method('requireAction')
			->with($this->anything(), 'rule.add-rule')
			->willThrowException(new OCSForbiddenException());
		$this->rules->expects($this->never())->method('addRule');

		$response = $this->controller()->addRule(placementId: 4, ruleType: 'group', ruleConfig: []);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testMissingRuleTypeIsABadRequest(): void {
		$this->rules->expects($this->never())->method('addRule');

		$response = $this->controller()->addRule(placementId: 4, ruleType: '', ruleConfig: []);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Operation failed'], $response->getData());
	}

	public function testMissingRuleConfigIsABadRequest(): void {
		$this->permissions->expects($this->never())->method('verifyPlacementOwnership');

		$response = $this->controller()->addRule(placementId: 4, ruleType: 'group');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	/**
	 * A rule type outside group, time, date and attribute is refused before ownership is checked.
	 *
	 * @return void
	 */
	public function testUnknownRuleTypeIsABadRequestNamingTheRuleType(): void {
		$this->permissions->expects($this->never())->method('verifyPlacementOwnership');
		$this->rules->expects($this->never())->method('addRule');

		$response = $this->controller()->addRule(placementId: 4, ruleType: 'weather', ruleConfig: []);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertStringContainsString(needle: 'ruleType', haystack: (string)$response->getData()['message']);
	}

	/**
	 * An update to an unknown rule type is refused before the rule is loaded.
	 *
	 * @return void
	 */
	public function testUnknownRuleTypeOnUpdateIsABadRequest(): void {
		$this->rules->expects($this->never())->method('findRule');
		$this->rules->expects($this->never())->method('updateRule');

		$response = $this->controller()->updateRule(ruleId: 7, ruleType: 'weather');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertStringContainsString(needle: 'ruleType', haystack: (string)$response->getData()['message']);
	}

	public function testOwnershipFailureStopsTheCreate(): void {
		$this->permissions->expects($this->once())
			->method('verifyPlacementOwnership')
			->with('alice', 4)
			->willThrowException(new RuntimeException('not yours'));
		$this->rules->expects($this->never())->method('addRule');

		$response = $this->controller()->addRule(placementId: 4, ruleType: 'group', ruleConfig: ['groups' => ['a']]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Operation failed'], $response->getData());
	}

	public function testOwnedPlacementGetsTheRuleCreated(): void {
		$rule = new ConditionalRule();
		$rule->setId(9);
		$rule->setRuleType('group');
		$this->permissions->expects($this->once())->method('verifyPlacementOwnership')->with('alice', 4);
		$this->rules->expects($this->once())
			->method('addRule')
			->with(4, 'group', ['groups' => ['a']], \OCA\LaunchPad\Db\RuleEffect::Exclude)
			->willReturn($rule);

		$response = $this->controller()->addRule(placementId: 4, ruleType: 'group', ruleConfig: ['groups' => ['a']], isInclude: false);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame($rule->jsonSerialize(), $response->getData());
	}

	public function testAnOmittedIsIncludeCreatesAnIncludeRule(): void {
		$rule = new ConditionalRule();
		$rule->setId(10);
		$rule->setRuleType('group');
		$this->rules->expects($this->once())
			->method('addRule')
			->with(4, 'group', ['groups' => ['a']], \OCA\LaunchPad\Db\RuleEffect::Include)
			->willReturn($rule);

		$response = $this->controller()->addRule(placementId: 4, ruleType: 'group', ruleConfig: ['groups' => ['a']]);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}
}
