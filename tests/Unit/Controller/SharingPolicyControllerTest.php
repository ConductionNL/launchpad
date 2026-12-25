<?php

/**
 * SharingPolicyControllerTest
 *
 * Unit tests for SharingPolicyController: an unexpected failure while
 * storing the sharing policy or the leaver handover answers the generic
 * error envelope, and the handover is passed on in its stored shape.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ResponseHelper;
use OCA\LaunchPad\Controller\SharingPolicyController;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\LaunchPad\Controller\SharingPolicyController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ResponseHelper::class)]
class SharingPolicyControllerTest extends TestCase {

	/** @var AdminSettingsService&MockObject */
	private $settings;

	private SharingPolicyController $controller;

	/**
	 * Build the controller over a settings double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings   = $this->createMock(AdminSettingsService::class);
		$this->controller = new SharingPolicyController(
			request: $this->createMock(IRequest::class),
			settings: $this->settings,
			responseHelper: new ResponseHelper(logger: new NullLogger())
		);
	}//end setUp()

	/**
	 * An unexpected failure storing the policy answers the generic error.
	 *
	 * @return void
	 */
	public function testAPolicyStoreFailureIsTheGenericError(): void {
		$this->settings->method('updateSettings')->willThrowException(new RuntimeException('db down'));

		$response = $this->controller->update(sharingAllowed: 'none');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Operation failed'], actual: $response->getData());
	}//end testAPolicyStoreFailureIsTheGenericError()

	/**
	 * The handover is stored as manager flag and fallback person.
	 *
	 * @return void
	 */
	public function testTheLeaverHandoverIsStored(): void {
		$this->settings->expects($this->once())
			->method('updateSettings')
			->with(['leaverHandover' => ['manager' => false, 'fallbackUid' => 'hr-desk']]);

		$response = $this->controller->updateLeaverHandover(manager: null, fallbackUid: 'hr-desk');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['status' => 'ok'], actual: $response->getData());
	}//end testTheLeaverHandoverIsStored()

	/**
	 * An unexpected failure storing the handover answers the generic error.
	 *
	 * @return void
	 */
	public function testAHandoverStoreFailureIsTheGenericError(): void {
		$this->settings->method('updateSettings')->willThrowException(new RuntimeException('db down'));

		$response = $this->controller->updateLeaverHandover(manager: true, fallbackUid: '');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Operation failed'], actual: $response->getData());
	}//end testAHandoverStoreFailureIsTheGenericError()
}//end class
