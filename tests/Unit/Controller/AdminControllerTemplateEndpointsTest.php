<?php

/**
 * AdminControllerTemplateEndpointsTest
 *
 * Unit tests for the AdminController endpoints around templates and
 * settings: the failure envelope of createTemplate and resyncTemplate,
 * the settings read, and every outcome of the template preview upload.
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

use OCA\LaunchPad\Controller\AdminCallerAndRoles;
use OCA\LaunchPad\Controller\AdminContext;
use OCA\LaunchPad\Controller\AdminController;
use OCA\LaunchPad\Controller\AdminSettingsTools;
use OCA\LaunchPad\Controller\AdminTemplateTools;
use OCA\LaunchPad\Controller\ResponseHelper;
use OCA\LaunchPad\Exception\InvalidDataUrlException;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\ExportService;
use OCA\LaunchPad\Service\FeedRefreshService;
use OCA\LaunchPad\Service\FooterService;
use OCA\LaunchPad\Service\ImportService;
use OCA\LaunchPad\Service\RoleService;
use OCA\LaunchPad\Service\SetupWizardService;
use OCA\LaunchPad\Service\TemplateResyncService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Template and settings endpoints of AdminController.
 */
class AdminControllerTemplateEndpointsTest extends TestCase {

	/** @var AdminTemplateService&MockObject */
	private $templateService;

	/** @var AdminSettingsService&MockObject */
	private $settingsService;

	/** @var TemplateResyncService&MockObject */
	private $resyncService;

	private AdminController $controller;

	/**
	 * Build the controller with an admin signed in.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->templateService = $this->createMock(AdminTemplateService::class);
		$this->settingsService = $this->createMock(AdminSettingsService::class);
		$this->resyncService   = $this->createMock(TemplateResyncService::class);
		$groupManager          = $this->createMock(IGroupManager::class);
		$userSession           = $this->createMock(IUserSession::class);
		$user                  = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin1');
		$userSession->method('getUser')->willReturn($user);
		$groupManager->method('isAdmin')->willReturn(true);

		$this->controller = new AdminController(
			request: $this->createMock(IRequest::class),
			templates: new AdminTemplateTools(
				templateService: $this->templateService,
				exportService: $this->createMock(ExportService::class),
				importService: $this->createMock(ImportService::class),
				resyncService: $this->resyncService
			),
			settings: new AdminSettingsTools(
				settingsService: $this->settingsService,
				groupManager: $groupManager,
				footerService: $this->createMock(FooterService::class),
				setupWizardService: $this->createMock(SetupWizardService::class)
			),
			context: new AdminContext(
				caller: new AdminCallerAndRoles(
					roleService: $this->createMock(RoleService::class),
					feedRefresh: $this->createMock(FeedRefreshService::class),
					userSession: $userSession,
					actionAuth: $this->createMock(ActionAuthService::class)
				),
				responseHelper: new ResponseHelper(logger: new NullLogger())
			)
		);
	}//end setUp()

	/**
	 * A failing template create answers the generic 400 envelope.
	 *
	 * @return void
	 */
	public function testCreateTemplateFailureIsABadRequest(): void {
		$this->templateService->method('createTemplate')->willThrowException(new RuntimeException('db down'));

		$response = $this->controller->createTemplate(name: 'Intranet');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Operation failed'], actual: $response->getData());
	}//end testCreateTemplateFailureIsABadRequest()

	/**
	 * An unexpected resync failure answers the generic 400 envelope, not the service message.
	 *
	 * @return void
	 */
	public function testResyncUnexpectedFailureHidesTheMessage(): void {
		$this->resyncService->method('resync')->willThrowException(new RuntimeException('secret detail'));

		$response = $this->controller->resyncTemplate(id: 3, strategy: 'merge', dryRun: false);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Operation failed'], actual: $response->getData());
	}//end testResyncUnexpectedFailureHidesTheMessage()

	/**
	 * The settings read returns the service's settings.
	 *
	 * @return void
	 */
	public function testGetSettingsReturnsTheServiceSettings(): void {
		$this->settingsService->expects($this->once())->method('getSettings')->willReturn(['allowUserDashboards' => true]);

		$response = $this->controller->getSettings();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['allowUserDashboards' => true], actual: $response->getData());
	}//end testGetSettingsReturnsTheServiceSettings()

	/**
	 * A preview upload without data is refused before the service is asked.
	 *
	 * @return void
	 */
	public function testPreviewUploadWithoutDataIsRefused(): void {
		$this->templateService->expects($this->never())->method('uploadPreviewImage');

		$response = $this->controller->uploadTemplatePreviewImage(uuid: 't-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(
			expected: ['status' => 'error', 'error' => 'invalid_payload', 'message' => 'Field "base64" is required'],
			actual: $response->getData()
		);
	}//end testPreviewUploadWithoutDataIsRefused()

	/**
	 * A stored preview answers its URL.
	 *
	 * @return void
	 */
	public function testPreviewUploadAnswersTheUrl(): void {
		$this->templateService->expects($this->once())
			->method('uploadPreviewImage')
			->with('t-1', 'data:image/png;base64,AAAA')
			->willReturn('/resources/t-1.png');

		$response = $this->controller->uploadTemplatePreviewImage(uuid: 't-1', base64: 'data:image/png;base64,AAAA');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['status' => 'success', 'previewImage' => '/resources/t-1.png'], actual: $response->getData());
	}//end testPreviewUploadAnswersTheUrl()

	/**
	 * An unknown template answers 404 not_found.
	 *
	 * @return void
	 */
	public function testPreviewUploadForAnUnknownTemplateIsNotFound(): void {
		$this->templateService->method('uploadPreviewImage')->willThrowException(new DoesNotExistException('none'));

		$response = $this->controller->uploadTemplatePreviewImage(uuid: 'nope', base64: 'data:x');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(
			expected: ['status' => 'error', 'error' => 'not_found', 'message' => 'Template not found'],
			actual: $response->getData()
		);
	}//end testPreviewUploadForAnUnknownTemplateIsNotFound()

	/**
	 * A rejected image answers 400 invalid_image with the exception's message.
	 *
	 * @return void
	 */
	public function testPreviewUploadOfABadImageIsInvalidImage(): void {
		$this->templateService->method('uploadPreviewImage')->willThrowException(new InvalidDataUrlException());

		$response = $this->controller->uploadTemplatePreviewImage(uuid: 't-1', base64: 'garbage');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(
			expected: ['status' => 'error', 'error' => 'invalid_image', 'message' => 'Body must contain a base64 data URL'],
			actual: $response->getData()
		);
	}//end testPreviewUploadOfABadImageIsInvalidImage()
}//end class
