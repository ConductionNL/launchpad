<?php

/**
 * EmbedTelemetryApiControllerTest
 *
 * @category  Test
 * @package   Unit\Controller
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

use OCA\LaunchPad\Controller\EmbedTelemetryApiController;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\Embed\UsageTelemetryService;
use OCA\LaunchPad\Service\RequestGuard;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The embed telemetry switch answers an admin and refuses everyone else.
 */
#[CoversClass(EmbedTelemetryApiController::class)]
#[UsesClass(RequestGuard::class)]
class EmbedTelemetryApiControllerTest extends TestCase {

	private UsageTelemetryService&MockObject $telemetry;

	/**
	 * A controller for a signed-in user, admin or not.
	 *
	 * @param bool $admin Whether the user is an admin.
	 *
	 * @return EmbedTelemetryApiController
	 */
	private function controller(bool $admin=true): EmbedTelemetryApiController {
		$this->telemetry = $this->createMock(UsageTelemetryService::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return new EmbedTelemetryApiController(
			$this->createMock(IRequest::class),
			$this->telemetry,
			new RequestGuard(userSession: $session, groupManager: $groups, actionAuth: $this->createMock(ActionAuthService::class))
		);
	}//end controller()

	/**
	 * The switch is read, and set as the admin.
	 *
	 * @return void
	 */
	public function testTheSwitchIsReadAndSetAsTheAdmin(): void {
		$controller = $this->controller();
		$this->telemetry->expects($this->once())->method('setEnabled')->with(false, 'admin');
		$this->telemetry->method('isEnabled')->willReturn(false);

		$this->assertSame(['enabled' => false], $controller->update(enabled: false)->getData());
		$this->assertSame(['enabled' => false], $controller->show()->getData());
	}//end testTheSwitchIsReadAndSetAsTheAdmin()

	/**
	 * A non-admin is refused and nothing is changed.
	 *
	 * @return void
	 */
	public function testANonAdminIsRefused(): void {
		$controller = $this->controller(admin: false);
		$this->telemetry->expects($this->never())->method('setEnabled');

		$this->assertSame(403, $controller->update(enabled: true)->getStatus());
		$this->assertSame(403, $controller->show()->getStatus());
	}//end testANonAdminIsRefused()

	/**
	 * Without OpenRegister the switch answers 503 with the reason.
	 *
	 * @return void
	 */
	public function testAMissingStoreIs503(): void {
		$controller = $this->controller();
		$this->telemetry->method('isEnabled')->willThrowException(new RuntimeException('Embeds need OpenRegister, which is not available.'));

		$response = $controller->show();
		$this->assertSame([503, ['error' => 'unavailable', 'message' => 'Embeds need OpenRegister, which is not available.']], [$response->getStatus(), $response->getData()]);
	}//end testAMissingStoreIs503()
}//end class
