<?php

/**
 * ControllerIoFailureArmsTest
 *
 * The file-system and request-body arms of five controllers that a plain
 * unit run cannot reach: a shipped seed or bundle that cannot be read, a
 * memory stream that cannot be opened, a genuine PHP upload, and a JSON
 * request body. They are driven through the pass-through shadows for
 * OCA\LaunchPad\Controller (tests/Support/function-shadows).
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

use OCA\LaunchPad\Controller\ActionMatrixController;
use OCA\LaunchPad\Controller\EmbedSdkController;
use OCA\LaunchPad\Controller\ResourceController;
use OCA\LaunchPad\Controller\ResourceServeController;
use OCA\LaunchPad\Controller\ResourceTools;
use OCA\LaunchPad\Controller\ResourceUploadRequestParser;
use OCA\LaunchPad\Controller\ResponseHelper;
use OCA\LaunchPad\Controller\RoleFeaturePermissionApiController;
use OCA\LaunchPad\Controller\ServeTools;
use OCA\LaunchPad\Db\RoleFeaturePermission;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\ResourceServeService;
use OCA\LaunchPad\Service\ResourceService;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCA\LaunchPad\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\LaunchPad\Controller\ActionMatrixController::class)]
#[CoversClass(\OCA\LaunchPad\Controller\EmbedSdkController::class)]
#[CoversClass(\OCA\LaunchPad\Controller\ResourceController::class)]
#[CoversClass(\OCA\LaunchPad\Controller\ResourceServeController::class)]
#[CoversClass(\OCA\LaunchPad\Controller\RoleFeaturePermissionApiController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ResourceTools::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ServeTools::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ResponseHelper::class)]
#[UsesClass(\OCA\LaunchPad\Db\RoleFeaturePermission::class)]
class ControllerIoFailureArmsTest extends TestCase {

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Every way the seed can be unusable leaves the action list to the stored matrix alone.
	 *
	 * @return void
	 */
	public function testAnUnusableSeedListsOnlyTheStoredActions(): void {
		$cases = [
			'missing' => ['file_exists', false],
			'unreadable' => ['file_get_contents', false],
			'malformed' => ['file_get_contents', '{"actions": ['],
			'no actions object' => ['file_get_contents', '{"actions": 3}'],
			'only numeric keys' => ['file_get_contents', '{"actions": {"0": ["@all"], "1": ["admin"]}}'],
		];
		foreach ($cases as $name => [$function, $result]) {
			FunctionShadow::reset();
			FunctionShadow::override($function, static fn (array $args, callable $real): string|bool => $result);

			$auth = $this->createMock(ActionAuthService::class);
			$auth->method('getMatrix')->willReturn(['zz.custom' => ['admin'], 'aa.custom' => ['@all']]);
			$groups = $this->createMock(IGroupManager::class);
			$groups->method('search')->willReturn([]);

			$data = (new ActionMatrixController(request: $this->createMock(IRequest::class), actionAuth: $auth, groupManager: $groups))
				->getMatrix()->getData();

			$this->assertSame(['aa.custom', 'zz.custom'], $data['actions'], $name);
		}
	}//end testAnUnusableSeedListsOnlyTheStoredActions()

	/**
	 * A seed mixing numeric and named keys lists only the named ones.
	 *
	 * @return void
	 */
	public function testNumericSeedKeysAreSkipped(): void {
		FunctionShadow::override('file_get_contents', static fn (array $args, callable $real): string => '{"actions": {"0": ["@all"], "tile.list": ["@all"]}}');
		$auth = $this->createMock(ActionAuthService::class);
		$auth->method('getMatrix')->willReturn([]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('search')->willReturn([]);

		$data = (new ActionMatrixController(request: $this->createMock(IRequest::class), actionAuth: $auth, groupManager: $groups))
			->getMatrix()->getData();

		$this->assertSame(['tile.list'], $data['actions']);
	}//end testNumericSeedKeysAreSkipped()

	/**
	 * A built bundle that cannot be read answers 404, like one that was never built.
	 *
	 * @return void
	 */
	public function testAnUnreadableBundleIsNotFound(): void {
		$dir = sys_get_temp_dir() . '/launchpad-embed-io-' . bin2hex(random_bytes(4));
		mkdir($dir . '/js/embed-sdk', 0777, true);
		file_put_contents($dir . '/js/embed-sdk/embed-sdk.umd.js', 'window.LaunchPadEmbed={}');
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppPath')->willReturn($dir);
		$controller = new EmbedSdkController(appName: 'launchpad', request: $this->createMock(IRequest::class), appManager: $apps);

		try {
			$this->assertSame(200, $controller->bundle('embed-sdk.umd.js')->getStatus());

			FunctionShadow::override('file_get_contents', static fn (array $args, callable $real): bool => false);
			$this->assertSame(404, $controller->bundle('embed-sdk.umd.js')->getStatus());
		} finally {
			unlink($dir . '/js/embed-sdk/embed-sdk.umd.js');
			rmdir($dir . '/js/embed-sdk');
			rmdir($dir . '/js');
			rmdir($dir);
		}
	}//end testAnUnreadableBundleIsNotFound()

	/**
	 * A memory stream that cannot be opened answers 404 instead of a broken stream.
	 *
	 * @return void
	 */
	public function testAStreamThatCannotBeOpenedIsNotFound(): void {
		$file = $this->createMock(ISimpleFile::class);
		$file->method('getSize')->willReturn(3);
		$file->method('getContent')->willReturn('png');
		$serve = $this->createMock(ResourceServeService::class);
		$serve->method('findFile')->willReturn($file);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));

		FunctionShadow::override('fopen', static fn (array $args, callable $real): bool => false);
		$response = (new ResourceServeController(
			request: $this->createMock(IRequest::class),
			serving: new ServeTools(serve: $serve, logger: new NullLogger()),
			actionAuth: $this->createMock(ActionAuthService::class),
			userSession: $session
		))->getResource('logo.png');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['filename' => 'php://memory', 'mode' => 'r+b'], FunctionShadow::$calls['fopen'][0]);
	}//end testAStreamThatCannotBeOpenedIsNotFound()

	/**
	 * A genuine PHP upload is read and stored under its name's extension.
	 *
	 * @return void
	 */
	public function testAGenuineUploadIsReadAndStored(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$service = $this->createMock(ResourceService::class);
		$service->expects($this->once())->method('uploadRaw')->with('PNGBYTES', 'png')
			->willReturn(['url' => '/r/logo.png', 'name' => 'logo.png', 'size' => 8]);

		$tmp = tempnam(sys_get_temp_dir(), 'lp-upload');
		file_put_contents($tmp, 'PNGBYTES');
		FunctionShadow::override('is_uploaded_file', static fn (array $args, callable $real): bool => array_values($args)[0] === $tmp);
		$_FILES['file'] = ['name' => 'Logo.PNG', 'tmp_name' => $tmp, 'size' => 8, 'error' => UPLOAD_ERR_OK];
		try {
			$response = (new ResourceController(
				request: $this->createMock(IRequest::class),
				tools: new ResourceTools(
					resourceService: $service,
					parser: $this->createMock(ResourceUploadRequestParser::class),
					logger: new NullLogger()
				),
				userSession: $session,
				groupManager: $groups
			))->uploadMultipart();
		} finally {
			unset($_FILES['file']);
			unlink($tmp);
		}

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['status' => 'success', 'url' => '/r/logo.png', 'name' => 'logo.png', 'size' => 8], $response->getData());
	}//end testAGenuineUploadIsReadAndStored()

	/**
	 * A JSON body is what gets saved; an empty or non-object body falls back to the request params.
	 *
	 * @return void
	 */
	public function testTheJsonBodyIsSavedAndOtherBodiesFallBackToParams(): void {
		$cases = [
			'json object' => ['{"groupId":"editors"}', ['groupId' => 'editors']],
			'empty body' => ['', ['groupId' => 'from-params']],
			'unreadable body' => [false, ['groupId' => 'from-params']],
			'json scalar' => ['"editors"', ['groupId' => 'from-params']],
		];
		foreach ($cases as $name => [$body, $expected]) {
			FunctionShadow::reset();
			FunctionShadow::override(
				'file_get_contents',
				static fn (array $args, callable $real): string|bool => (array_values($args)[0] === 'php://input') ? $body : $real(...$args)
			);
			$request = $this->createMock(IRequest::class);
			$request->method('getParams')->willReturn(['groupId' => 'from-params']);
			$service = $this->createMock(RoleFeaturePermissionService::class);
			$saved = null;
			$service->method('savePermission')->willReturnCallback(
				static function (array $data) use (&$saved): RoleFeaturePermission {
					$saved = $data;
					return new RoleFeaturePermission();
				}
			);

			$response = (new RoleFeaturePermissionApiController(
				request: $request,
				service: $service,
				responseHelper: new ResponseHelper(logger: new NullLogger())
			))->savePermission();

			$this->assertSame(201, $response->getStatus(), $name);
			$this->assertSame($expected, $saved, $name);
		}
	}//end testTheJsonBodyIsSavedAndOtherBodiesFallBackToParams()
}//end class
