<?php

/**
 * WeatherController Test
 *
 * Unit tests for the weather-widget endpoint's authorization and
 * response contract (REQ-WEATHER-001).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\SessionLog;
use OCA\LaunchPad\Controller\WeatherController;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\WeatherService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class WeatherControllerTest extends TestCase {
	private IRequest $request;
	private WeatherService $weatherService;
	private PermissionService $permissionService;
	private IUserSession $userSession;
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->weatherService = $this->createMock(originalClassName: WeatherService::class);
		$this->permissionService = $this->createMock(originalClassName: PermissionService::class);
		$this->userSession = $this->createMock(originalClassName: IUserSession::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the controller under test.
	 *
	 * @return WeatherController
	 */
	private function controller(): WeatherController {
		return new WeatherController(
			$this->request,
			$this->weatherService,
			$this->permissionService,
			new SessionLog($this->userSession, $this->logger),
		);
	}//end controller()

	/**
	 * Put a logged-in user on the session mock.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function loginAs(string $uid): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}//end loginAs()

	/**
	 * An anonymous caller MUST get 401 and MUST NOT trigger a resolution.
	 *
	 * @return void
	 */
	public function testAnonymousCallerGets401AndNoFetch(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->weatherService->expects($this->never())->method('resolveForPlacement');

		$response = $this->controller()->show(placementId: 1);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testAnonymousCallerGets401AndNoFetch()

	/**
	 * A caller who may not view the placement MUST get 403 and the fetch
	 * MUST NOT be performed (REQ-WEATHER-001 "Caller authorization").
	 *
	 * @return void
	 */
	public function testUnauthorizedPlacementGets403AndNoFetch(): void {
		$this->loginAs('mallory');
		$this->permissionService->method('canViewPlacement')->willReturn(false);
		$this->weatherService->expects($this->never())->method('resolveForPlacement');

		$response = $this->controller()->show(placementId: 42);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testUnauthorizedPlacementGets403AndNoFetch()

	/**
	 * An authorized caller gets 200 and exactly the public reading shape —
	 * no credentials, no provider URL.
	 *
	 * @return void
	 */
	public function testAuthorizedCallerGetsReadingWithoutCredentials(): void {
		$this->loginAs('alice');
		$this->permissionService->method('canViewPlacement')->willReturn(true);
		$this->weatherService->method('resolveForPlacement')->willReturn(
			[
				'location' => 'Utrecht',
				'tempValue' => 12.5,
				'units' => 'metric',
				'condition' => 'cloudy',
				'conditionText' => 'Cloudy',
				'language' => 'nl',
				'fetchedAt' => '2026-07-23T12:00:00+00:00',
				'stale' => false,
			]
		);

		$response = $this->controller()->show(placementId: 7);
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('Utrecht', $data['location']);
		$this->assertArrayNotHasKey('apiKey', $data);
		$this->assertArrayNotHasKey('providerUrl', $data);
		$this->assertStringNotContainsString('http', json_encode($data) ?: '');
	}//end testAuthorizedCallerGetsReadingWithoutCredentials()

	/**
	 * No reading available (nothing set up, or the upstream failed with no
	 * cache) answers 200 with the error shape the widget draws as its error
	 * state: an expected state, not a failed request (review item 30).
	 *
	 * @return void
	 */
	public function testNoReadingAnswersTheErrorShapeWith200(): void {
		$this->loginAs('alice');
		$this->permissionService->method('canViewPlacement')->willReturn(true);
		$this->weatherService->method('resolveForPlacement')->willReturn(
			['error' => 'weather_unavailable']
		);

		$response = $this->controller()->show(placementId: 7);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['status' => 'error', 'error' => 'weather_unavailable'], actual: $response->getData());
	}//end testNoReadingAnswersTheErrorShapeWith200()

	/**
	 * Any other resolution error still surfaces as 502.
	 *
	 * @return void
	 */
	public function testOtherResolutionErrorSurfacesAs502(): void {
		$this->loginAs(uid: 'alice');
		$this->permissionService->method('canViewPlacement')->willReturn(true);
		$this->weatherService->method('resolveForPlacement')->willReturn(
			['error' => 'placement_not_found']
		);

		$response = $this->controller()->show(placementId: 7);

		$this->assertSame(expected: Http::STATUS_BAD_GATEWAY, actual: $response->getStatus());
		$this->assertSame(expected: 'placement_not_found', actual: $response->getData()['error']);
	}//end testOtherResolutionErrorSurfacesAs502()

	/**
	 * No weather source set up is a known state: 200 with
	 * `{configured: false}`, not an upstream failure.
	 *
	 * @return void
	 */
	public function testNotConfiguredIs200WithConfiguredFalse(): void {
		$this->loginAs('alice');
		$this->permissionService->method('canViewPlacement')->willReturn(true);
		$this->weatherService->method('resolveForPlacement')->willReturn(['configured' => false]);

		$response = $this->controller()->show(placementId: 7);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['configured' => false], $response->getData());
	}//end testNotConfiguredIs200WithConfiguredFalse()

	/**
	 * An unexpected throwable is caught and reported as 500 — the
	 * endpoint never leaks a stack trace to the caller.
	 *
	 * @return void
	 */
	public function testUnexpectedFailureIsCaughtAs500(): void {
		$this->loginAs('alice');
		$this->permissionService->method('canViewPlacement')->willReturn(true);
		$this->weatherService->method('resolveForPlacement')
			->willThrowException(new \RuntimeException('boom'));

		$response = $this->controller()->show(placementId: 7);

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertStringNotContainsString('boom', json_encode($response->getData()) ?: '');
	}//end testUnexpectedFailureIsCaughtAs500()
}//end class
