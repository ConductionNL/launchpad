<?php

/**
 * PeopleWidgetControllerTest
 *
 * Verifies REQ-PPL-003 controller behaviour:
 *  - HTTP 200 on a successful service call (success envelope passes through).
 *  - HTTP 400 on malformed `filters` JSON.
 *  - HTTP 400 on out-of-range `limit` propagated from the service.
 *  - HTTP 401 when the user is unauthenticated.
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

use InvalidArgumentException;
use OCA\LaunchPad\Controller\PeopleWidgetController;
use OCA\LaunchPad\Exception\InvalidPeopleRequestException;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\PeopleQuery;
use OCA\LaunchPad\Service\UserEnumerationScope;
use OCA\LaunchPad\Service\PeopleWidgetService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Unit\Support\OpenEnumeration;
use Psr\Log\LoggerInterface;
use OCA\LaunchPad\Controller\ResponseHelper;
use Psr\Log\NullLogger;
use OCA\LaunchPad\Controller\ActorResponses;
use OCA\LaunchPad\Controller\RequestActor;
use OCA\LaunchPad\Controller\UserResponses;

class PeopleWidgetControllerTest extends TestCase {
	use OpenEnumeration;


	/**
	 * @var IRequest&MockObject
	 */
	private $request;

	/**
	 * @var PeopleWidgetService&MockObject
	 */
	private $service;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * @var ActionAuthService&MockObject
	 */
	private $actionAuth;

	/**
	 * @var IUserSession&MockObject
	 */
	private $userSession;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->service = $this->createMock(originalClassName: PeopleWidgetService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->actionAuth = $this->createMock(originalClassName: ActionAuthService::class);
		$this->userSession = $this->createMock(originalClassName: IUserSession::class);
	}//end setUp()

	/**
	 * @return void
	 */
	public function testReturns200OnHappyPath(): void {
		$this->service->expects($this->once())
			->method('listUsers')
			->with(
				new PeopleQuery(
					filters: [],
					sortBy: 'displayName',
					search: null,
					page: PeopleQuery::window(excludeDisabled: true, showBirthdays: true, limit: 50, offset: 0)
				),
			)
			->willReturn(
				[
					'users' => [['uid' => 'alice', 'displayName' => 'Alice']],
					'total' => 1,
					'hasMore' => false,
				]
			);

		$controller = $this->buildController(userId: 'alice');
		$response = $controller->getUsers();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$data = $response->getData();
		$this->assertSame(expected: 1, actual: $data['total']);
		$this->assertFalse(condition: $data['hasMore']);
	}//end testReturns200OnHappyPath()

	/**
	 * @return void
	 */
	public function testReturns401WhenAnonymous(): void {
		$controller = $this->buildController(userId: null);
		$response = $controller->getUsers();

		$this->assertSame(
			expected: Http::STATUS_UNAUTHORIZED,
			actual: $response->getStatus()
		);
	}//end testReturns401WhenAnonymous()

	/**
	 * @return void
	 */
	public function testReturns400OnMalformedFiltersJson(): void {
		$controller = $this->buildController(userId: 'alice');
		$response = $controller->getUsers(filters: 'not-json');

		$this->assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $response->getStatus()
		);
		$this->assertSame(
			expected: 'Invalid filters parameter',
			actual: $response->getData()['error']
		);
	}//end testReturns400OnMalformedFiltersJson()

	/**
	 * @return void
	 */
	public function testReturns400OnFiltersNotArray(): void {
		$controller = $this->buildController(userId: 'alice');
		$response = $controller->getUsers(filters: '"a-string"');

		$this->assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $response->getStatus()
		);
	}//end testReturns400OnFiltersNotArray()

	/**
	 * @return void
	 */
	public function testReturns400WhenServiceRejectsArguments(): void {
		$this->service->method('listUsers')
			->willThrowException(
				exception: new InvalidArgumentException(message: 'limit too large')
			);

		$controller = $this->buildController(userId: 'alice');
		$response = $controller->getUsers(limit: 999);

		$this->assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $response->getStatus()
		);
		$this->assertSame(
			expected: 'Invalid request parameters',
			actual: $response->getData()['error']
		);
	}//end testReturns400WhenServiceRejectsArguments()

	/**
	 * A refused window answers with the message that names the parameter.
	 *
	 * @return void
	 */
	public function testReturns400WithTheMessageOfARefusedWindow(): void {
		$this->service->method('listUsers')
			->willThrowException(
				exception: new InvalidPeopleRequestException(message: 'limit must be between 1 and 100')
			);

		$controller = $this->buildController(userId: 'alice');
		$response = $controller->getUsers(limit: 200);

		$this->assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $response->getStatus()
		);
		$this->assertSame(
			expected: 'limit must be between 1 and 100',
			actual: $response->getData()['error']
		);
	}//end testReturns400WithTheMessageOfARefusedWindow()

	/**
	 * @return void
	 */
	public function testParsesValidFilterJson(): void {
		$this->service->expects($this->once())
			->method('listUsers')
			->with(
				new PeopleQuery(
					filters: [
						[
							'fieldName' => 'group',
							'operator' => 'in',
							'values' => ['management'],
						],
					],
					sortBy: 'displayName',
					search: null,
					page: PeopleQuery::window(excludeDisabled: true, showBirthdays: true, limit: 50, offset: 0)
				),
			)
			->willReturn(['users' => [], 'total' => 0, 'hasMore' => false]);

		$controller = $this->buildController(userId: 'alice');
		$controller->getUsers(
			filters: '[{"fieldName":"group","operator":"in","values":["management"]}]'
		);
	}//end testParsesValidFilterJson()

	/**
	 * A limit that is not a whole number is refused with a message naming
	 * it, and the directory is not read.
	 *
	 * @return void
	 */
	public function testReturns400ForANonIntegerLimit(): void {
		$this->service->expects($this->never())->method('listUsers');

		$controller = $this->buildController(userId: 'alice');
		$response = $controller->getUsers(limit: 'abc');

		$this->assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $response->getStatus()
		);
		$this->assertSame(
			expected: 'limit must be an integer',
			actual: $response->getData()['error']
		);
	}//end testReturns400ForANonIntegerLimit()

	/**
	 * A limit sent as a numeric string reaches the service as an integer.
	 *
	 * @return void
	 */
	public function testReadsANumericLimitString(): void {
		$this->service->expects($this->once())
			->method('listUsers')
			->with(
				new PeopleQuery(
					filters: [],
					sortBy: 'displayName',
					search: null,
					page: PeopleQuery::window(excludeDisabled: true, showBirthdays: true, limit: 20, offset: 0)
				),
			)
			->willReturn(['users' => [], 'total' => 0, 'hasMore' => false]);

		$controller = $this->buildController(userId: 'alice');
		$controller->getUsers(limit: '20');
	}//end testReadsANumericLimitString()

	/**
	 * The widget's filters reach the service narrowed by the enumeration
	 * scope, for the caller (REQ-PPL-015).
	 *
	 * @spec openspec/specs/people-widget/spec.md#requirement-people-listings-honour-the-user-enumeration-settings-req-ppl-015
	 *
	 * @return void
	 */
	public function testNarrowsTheFiltersToWhomTheCallerMaySee(): void {
		$narrowed = [['fieldName' => 'group', 'operator' => 'in', 'values' => ['wonen']]];
		$scope = $this->createMock(originalClassName: UserEnumerationScope::class);
		$scope->expects($this->once())->method('narrowFilters')
			->with([['fieldName' => 'group', 'operator' => 'in', 'values' => ['wonen', 'zorg']]], 'alice')
			->willReturn($narrowed);
		$this->service->expects($this->once())
			->method('listUsers')
			->with($this->callback(callback: static fn (PeopleQuery $query): bool => $query->filters === $narrowed))
			->willReturn(['users' => [], 'total' => 0, 'hasMore' => false]);

		$this->buildController(userId: 'alice', enumeration: $scope)
			->getUsers(filters: '[{"fieldName":"group","operator":"in","values":["wonen","zorg"]}]');
	}//end testNarrowsTheFiltersToWhomTheCallerMaySee()

	/**
	 * A caller the action matrix refuses `people-widget.get-users` gets 403 and no listing.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 *
	 * @return void
	 */
	public function testReturns403WhenTheActionIsRefused(): void {
		$this->actionAuth->method('requireAction')->willThrowException(new OCSForbiddenException('no'));
		$this->service->expects($this->never())->method('listUsers');

		$response = $this->buildController(userId: 'alice')->getUsers();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Forbidden'], actual: $response->getData());
	}//end testReturns403WhenTheActionIsRefused()

	/**
	 * Every request parameter reaches the query: the switches off, the sort, the search text and the window.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 *
	 * @return void
	 */
	public function testEveryParameterReachesTheQuery(): void {
		$this->service->expects($this->once())
			->method('listUsers')
			->with(
				new PeopleQuery(
					filters: [],
					sortBy: 'birthday',
					search: 'ella',
					page: PeopleQuery::window(excludeDisabled: false, showBirthdays: false, limit: 20, offset: 40)
				),
				'alice'
			)
			->willReturn(['users' => [], 'total' => 0, 'hasMore' => false]);

		$response = $this->buildController(userId: 'alice')->getUsers(
			excludeDisabled: 0,
			showBirthdays: 0,
			sortBy: 'birthday',
			limit: 20,
			offset: 40,
			q: 'ella'
		);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
	}//end testEveryParameterReachesTheQuery()

	/**
	 * @param string|null               $userId      The user id (null for anonymous).
	 * @param UserEnumerationScope|null $enumeration The enumeration scope; open when none.
	 *
	 * @return PeopleWidgetController
	 */
	private function buildController(?string $userId, ?UserEnumerationScope $enumeration=null): PeopleWidgetController {
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$this->userSession->method('getUser')->willReturn($user);
		} else {
			$this->userSession->method('getUser')->willReturn(null);
		}

		return new PeopleWidgetController(
			request: $this->request,
			service: $this->service,
			context: new ActorResponses(actor: new RequestActor(
				userSession: $this->userSession,
				actionAuth: $this->actionAuth
			), responses: new UserResponses(userId: $userId, responseHelper: new ResponseHelper(
				logger: new NullLogger()
			))),
			enumeration: ($enumeration ?? $this->openEnumeration())
		);
	}//end buildController()
}//end class
