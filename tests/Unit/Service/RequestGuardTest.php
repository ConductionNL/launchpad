<?php

/**
 * RequestGuardTest
 *
 * @category  Test
 * @package   Unit\Service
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

namespace Unit\Service;

use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\RequestGuard;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The 401 and 403 answers of the administrator and action checks.
 *
 * @spec openspec/specs/admin-roles/spec.md
 */
#[CoversClass(RequestGuard::class)]
class RequestGuardTest extends TestCase {

	private IUserSession&MockObject $session;

	private IGroupManager&MockObject $groups;

	private ActionAuthService&MockObject $actions;

	private RequestGuard $guard;

	/**
	 * Builds the guard over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->session = $this->createMock(IUserSession::class);
		$this->groups  = $this->createMock(IGroupManager::class);
		$this->actions = $this->createMock(ActionAuthService::class);
		$this->guard   = new RequestGuard($this->session, $this->groups, $this->actions);
	}//end setUp()

	/**
	 * Signs a user in on the mocked session.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser The signed-in user.
	 */
	private function signIn(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
		return $user;
	}//end signIn()

	/**
	 * Without a session user the answer is 401.
	 *
	 * @return void
	 */
	public function testNoSessionUserIsNotAuthenticated(): void {
		$this->session->method('getUser')->willReturn(null);

		$response = $this->guard->sessionUser();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testNoSessionUserIsNotAuthenticated()

	/**
	 * A signed-in user is returned as is.
	 *
	 * @return void
	 */
	public function testSessionUserIsReturned(): void {
		$user = $this->signIn('alice');

		$this->assertSame($user, $this->guard->sessionUser());
	}//end testSessionUserIsReturned()

	/**
	 * A user outside the admin group gets 403 Admin required.
	 *
	 * @return void
	 */
	public function testNonAdminIsRefused(): void {
		$this->signIn('bob');
		$this->groups->method('isAdmin')->with('bob')->willReturn(false);

		$response = $this->guard->refusal();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'Admin required'], $response->getData());
	}//end testNonAdminIsRefused()

	/**
	 * An administrator has no refusal and adminId is the user id.
	 *
	 * @return void
	 */
	public function testAdministratorPasses(): void {
		$this->signIn('root');
		$this->groups->method('isAdmin')->with('root')->willReturn(true);

		$this->assertNull($this->guard->refusal());
		$this->assertSame('root', $this->guard->adminId());
	}//end testAdministratorPasses()

	/**
	 * Without a session the admin refusal is the 401.
	 *
	 * @return void
	 */
	public function testAdminRefusalWithoutSessionIs401(): void {
		$this->session->method('getUser')->willReturn(null);

		$response = $this->guard->refusal();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testAdminRefusalWithoutSessionIs401()

	/**
	 * An action the user is not granted answers 403 Forbidden.
	 *
	 * @return void
	 */
	public function testUngrantedActionIsForbidden(): void {
		$this->signIn('bob');
		$this->actions->method('requireAction')->willThrowException(new OCSForbiddenException());

		$response = $this->guard->actionRefusal('dashboard-lock.acquire');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'Forbidden'], $response->getData());
	}//end testUngrantedActionIsForbidden()

	/**
	 * A granted action has no refusal, and the action key reaches the check.
	 *
	 * @return void
	 */
	public function testGrantedActionHasNoRefusal(): void {
		$user = $this->signIn('alice');
		$this->actions->expects($this->once())->method('requireAction')->with($user, 'dashboard-lock.acquire');

		$this->assertNull($this->guard->actionRefusal('dashboard-lock.acquire'));
	}//end testGrantedActionHasNoRefusal()

	/**
	 * An action check without a session answers 401 and never asks the action policy.
	 *
	 * @return void
	 */
	public function testActionRefusalWithoutSessionIs401(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->actions->expects($this->never())->method('requireAction');

		$response = $this->guard->actionRefusal('x');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testActionRefusalWithoutSessionIs401()
}//end class
