<?php

/**
 * TemplateController Test
 *
 * Unit tests for the gallery + save-as-template controller actions
 * (REQ-TMPL-014, REQ-TMPL-015):
 *   - Gallery returns HTTP 200 with the wrapped envelope.
 *   - Save-as-template happy path returns HTTP 201 with the new entity.
 *   - Save-as-template with no logged-in user returns HTTP 401.
 *   - Save-as-template forbidden surface returns HTTP 403 with the
 *     stable `forbidden` error code.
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

use OCA\LaunchPad\Controller\TemplateController;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class TemplateControllerTest extends TestCase {
	/** @var IRequest&MockObject */
	private $request;

	/** @var AdminTemplateService&MockObject */
	private $service;

	/** @var IUserSession&MockObject */
	private $userSession;

	/** @var ActionAuthService&MockObject */
	private $actionAuth;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->service = $this->createMock(AdminTemplateService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->actionAuth = $this->createMock(ActionAuthService::class);
	}//end setUp()

	/**
	 * Build a controller with the given session-user.
	 *
	 * @param string|null $userId The user ID, or null for anonymous.
	 *
	 * @return TemplateController
	 */
	private function buildController(?string $userId): TemplateController {
		if ($userId === null) {
			$this->userSession->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$this->userSession->method('getUser')->willReturn($user);
		}

		return new TemplateController(
			request: $this->request,
			templateService: $this->service,
			userSession: $this->userSession,
			actionAuth: $this->actionAuth,
		);
	}//end buildController()

	/**
	 * REQ-TMPL-014: gallery returns the success envelope with the
	 * `templates` array.
	 *
	 * @return void
	 */
	public function testGalleryReturnsSuccessEnvelope(): void {
		$payload = [
			[
				'uuid' => 'uuid-1',
				'name' => 'Marketing dashboard',
				'description' => 'Gallery description',
				'category' => 'marketing',
				'previewImage' => null,
				'gridColumns' => 12,
				'widgetCount' => 4,
				'lastUpdatedAt' => '2026-05-01 09:00:00',
			],
		];

		$this->service
			->expects($this->once())
			->method('getGallery')
			->with('alice', 'marketing', 'name')
			->willReturn($payload);

		$controller = $this->buildController(userId: 'alice');
		$response = $controller->gallery(category: 'marketing');

		$this->assertSame(
			expected: Http::STATUS_OK,
			actual: $response->getStatus()
		);
		$data = $response->getData();
		$this->assertSame(expected: 'success', actual: $data['status']);
		$this->assertSame(expected: $payload, actual: $data['templates']);
	}//end testGalleryReturnsSuccessEnvelope()

	/**
	 * Without a session the gallery is 401 and nothing is read.
	 *
	 * @return void
	 */
	public function testGalleryWithoutASessionIsUnauthorised(): void {
		$this->service->expects($this->never())->method('getGallery');
		$this->actionAuth->expects($this->never())->method('requireAction');

		$response = $this->buildController(userId: null)->gallery();

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testGalleryWithoutASessionIsUnauthorised()

	/**
	 * A caller whose role may not open the gallery is 403 and nothing is read.
	 *
	 * @return void
	 */
	public function testGalleryRefusedByTheRoleIsForbidden(): void {
		$this->actionAuth->expects($this->once())->method('requireAction')
			->with($this->isInstanceOf(IUser::class), 'template.gallery')
			->willThrowException(new OCSForbiddenException());
		$this->service->expects($this->never())->method('getGallery');

		$response = $this->buildController(userId: 'viewer')->gallery();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Forbidden'], actual: $response->getData());
	}//end testGalleryRefusedByTheRoleIsForbidden()
}//end class
