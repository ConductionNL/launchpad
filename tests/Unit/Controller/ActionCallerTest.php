<?php

/**
 * ActionCallerTest
 *
 * The caller check answers 401 without a session user, 403 when the action is
 * denied, and lets a permitted caller through.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ActionCaller;
use OCA\LaunchPad\Service\ActionAuthService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The caller check refuses a missing user and a denied action, and otherwise proceeds.
 */
#[CoversClass(ActionCaller::class)]
class ActionCallerTest extends TestCase {

	/**
	 * @var ActionAuthService&MockObject
	 */
	private ActionAuthService $actionAuth;

	/**
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->actionAuth  = $this->createMock(type: ActionAuthService::class);
		$this->userSession = $this->createMock(type: IUserSession::class);
	}//end setUp()

	/**
	 * The caller over the doubles.
	 *
	 * @return ActionCaller
	 */
	private function caller(): ActionCaller {
		return new ActionCaller(actionAuth: $this->actionAuth, userSession: $this->userSession);
	}//end caller()

	/**
	 * A controller without a user id is not authenticated, and nothing else is asked.
	 *
	 * @return void
	 */
	public function testNoUserIdIsUnauthenticated(): void {
		$this->userSession->expects($this->never())->method('getUser');
		$this->actionAuth->expects($this->never())->method('requireAction');

		$response = $this->caller()->refusal(userId: null, action: 'dashboard-reaction.add-reaction');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testNoUserIdIsUnauthenticated()

	/**
	 * A user id without a session user is not authenticated either, and the action is not checked.
	 *
	 * @return void
	 */
	public function testNoSessionUserIsUnauthenticated(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->actionAuth->expects($this->never())->method('requireAction');

		$response = $this->caller()->refusal(userId: 'alice', action: 'dashboard-reaction.add-reaction');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testNoSessionUserIsUnauthenticated()

	/**
	 * A denied action is a 403.
	 *
	 * @return void
	 */
	public function testADeniedActionIsForbidden(): void {
		$user = $this->createMock(type: IUser::class);
		$this->userSession->method('getUser')->willReturn($user);
		$this->actionAuth->expects($this->once())->method('requireAction')->with($user, 'dashboard-reaction.add-reaction')
			->willThrowException(new OCSForbiddenException('no'));

		$response = $this->caller()->refusal(userId: 'alice', action: 'dashboard-reaction.add-reaction');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Forbidden'], actual: $response->getData());
	}//end testADeniedActionIsForbidden()

	/**
	 * A permitted caller gets no refusal, and the action is checked for the session user.
	 *
	 * @return void
	 */
	public function testAPermittedCallerProceeds(): void {
		$user = $this->createMock(type: IUser::class);
		$this->userSession->method('getUser')->willReturn($user);
		$this->actionAuth->expects($this->once())->method('requireAction')->with($user, 'dashboard-reaction.get-reactions');

		$this->assertNull(actual: $this->caller()->refusal(userId: 'alice', action: 'dashboard-reaction.get-reactions'));
	}//end testAPermittedCallerProceeds()
}//end class
