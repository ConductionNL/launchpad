<?php

/**
 * SessionLogTest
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

namespace Unit\Controller;

use Exception;
use OCA\LaunchPad\Controller\SessionLog;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Http;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The session and response helpers of the placement controllers: who is
 * signed in, the refusals, the logged failure and the reading and validation
 * answers.
 *
 * @spec openspec/specs/dashboards/spec.md
 */
#[CoversClass(SessionLog::class)]
class SessionLogTest extends TestCase {

	/**
	 * The user session.
	 *
	 * @var IUserSession&Stub
	 */
	private IUserSession $session;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&Stub
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->session = $this->createStub(IUserSession::class);
		$this->logger  = $this->createStub(LoggerInterface::class);
	}//end setUp()

	/**
	 * Signed in as a user (or nobody).
	 *
	 * @param string|null          $uid    The user id, or null for nobody.
	 * @param LoggerInterface|null $logger The logger, a stub by default.
	 *
	 * @return SessionLog
	 */
	private function log(?string $uid, ?LoggerInterface $logger=null): SessionLog {
		$user = null;
		if ($uid !== null) {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$this->session->method('getUser')->willReturn($user);
		return new SessionLog(userSession: $this->session, logger: ($logger ?? $this->logger));
	}//end log()

	/**
	 * The user id is the signed-in user's, or null for nobody.
	 *
	 * @return void
	 */
	public function testUserId(): void {
		$this->assertSame(expected: 'ann', actual: $this->log(uid: 'ann')->userId());
	}//end testUserId()

	/**
	 * Nobody signed in has no user id.
	 *
	 * @return void
	 */
	public function testNobodyHasNoUserId(): void {
		$this->assertNull(actual: $this->log(uid: null)->userId());
	}//end testNobodyHasNoUserId()

	/**
	 * Unauthorized answers 401 with the error.
	 *
	 * @return void
	 */
	public function testUnauthorized(): void {
		$response = $this->log(uid: null)->unauthorized();

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['status' => 'error', 'error' => 'unauthorized'], actual: $response->getData());
	}//end testUnauthorized()

	/**
	 * A viewer of the placement is returned as their user id.
	 *
	 * @return void
	 */
	public function testAViewerGetsTheirUserId(): void {
		$permissions = $this->createMock(PermissionService::class);
		$permissions->expects($this->once())->method('canViewPlacement')->with('ann', 7)->willReturn(true);

		$this->assertSame(expected: 'ann', actual: $this->log(uid: 'ann')->placementViewer(permissions: $permissions, placementId: 7));
	}//end testAViewerGetsTheirUserId()

	/**
	 * Nobody signed in is unauthorized and the permission is never asked.
	 *
	 * @return void
	 */
	public function testNobodyIsUnauthorizedBeforeThePermissionIsAsked(): void {
		$permissions = $this->createMock(PermissionService::class);
		$permissions->expects($this->never())->method('canViewPlacement');

		$response = $this->log(uid: null)->placementViewer(permissions: $permissions, placementId: 7);

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testNobodyIsUnauthorizedBeforeThePermissionIsAsked()

	/**
	 * A user who may not view the placement gets 403 forbidden.
	 *
	 * @return void
	 */
	public function testAUserWhoMayNotViewIsForbidden(): void {
		$permissions = $this->createStub(PermissionService::class);
		$permissions->method('canViewPlacement')->willReturn(false);

		$response = $this->log(uid: 'ann')->placementViewer(permissions: $permissions, placementId: 7);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['status' => 'error', 'error' => 'forbidden'], actual: $response->getData());
	}//end testAUserWhoMayNotViewIsForbidden()

	/**
	 * A failure is logged with the app and the exception message, and the
	 * caller gets a 500 that does not leak the message.
	 *
	 * @return void
	 */
	public function testAResolutionFailureIsLoggedAndAnswers500(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Could not resolve the placement',
			['app' => 'launchpad', 'exception' => 'database down']
		);

		$response = $this->log(uid: 'ann', logger: $logger)->resolutionFailure(message: 'Could not resolve the placement', exception: new Exception('database down'));

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['status' => 'error', 'error' => 'unknown_error'], actual: $response->getData());
	}//end testAResolutionFailureIsLoggedAndAnswers500()

	/**
	 * A reading with an error answers that error under the given status.
	 *
	 * @return void
	 */
	public function testAReadingWithAnErrorAnswersItsStatus(): void {
		$response = $this->log(uid: 'ann')->readingResponse(reading: ['error' => 'not_found'], errorStatus: Http::STATUS_NOT_FOUND);

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['status' => 'error', 'error' => 'not_found'], actual: $response->getData());
	}//end testAReadingWithAnErrorAnswersItsStatus()

	/**
	 * A reading without an error is answered as it is with 200.
	 *
	 * @return void
	 */
	public function testAReadingWithoutAnErrorIsAnswered(): void {
		$reading  = ['status' => 'ok', 'value' => 3];
		$response = $this->log(uid: 'ann')->readingResponse(reading: $reading, errorStatus: Http::STATUS_NOT_FOUND);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $reading, actual: $response->getData());
	}//end testAReadingWithoutAnErrorIsAnswered()

	/**
	 * A validation answer is valid when there are no errors, and carries a
	 * reason only when one is given.
	 *
	 * @return void
	 */
	public function testValidationResponse(): void {
		$log = $this->log(uid: 'ann');

		$this->assertSame(expected: ['valid' => true, 'errors' => []], actual: $log->validationResponse(errors: [])->getData());
		$this->assertSame(
			expected: ['valid' => false, 'errors' => ['name' => 'required'], 'reason' => 'draft'],
			actual: $log->validationResponse(errors: ['name' => 'required'], reason: 'draft')->getData()
		);
		$this->assertSame(expected: Http::STATUS_OK, actual: $log->validationResponse(errors: ['x' => 'y'])->getStatus());
	}//end testValidationResponse()
}//end class
