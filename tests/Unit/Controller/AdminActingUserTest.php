<?php

/**
 * AdminActingUserTest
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

namespace OCA\LaunchPad\Tests\Unit\Controller;

use OCA\LaunchPad\Controller\AdminBulkController;
use OCA\LaunchPad\Controller\AdminCleanupController;
use OCA\LaunchPad\Controller\CleanupSources;
use OCA\LaunchPad\Db\CleanupResult;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\BulkOperationService;
use OCA\LaunchPad\Service\BulkRunMode;
use OCA\LaunchPad\Service\Cleanup\CategoryRegistryService;
use OCA\LaunchPad\Service\OrphanedDataCleanupService;
use OCA\LaunchPad\Service\RequestGuard;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * The endpoints that act on the session user's behalf hand the services that
 * user, never a value from the request. The request answers `mallory` for
 * every user-shaped parameter.
 */
#[CoversClass(\OCA\LaunchPad\Controller\AdminBulkController::class)]
#[CoversClass(\OCA\LaunchPad\Controller\AdminCleanupController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\CleanupSources::class)]
#[UsesTrait(\OCA\LaunchPad\Controller\RespondsWithErrors::class)]
#[UsesClass(\OCA\LaunchPad\Service\RequestGuard::class)]
#[UsesClass(BulkRunMode::class)]
class AdminActingUserTest extends TestCase {
	/**
	 * A request whose user-shaped parameters are forged.
	 *
	 * @return IRequest The request.
	 */
	private function forgedRequest(): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static function (string $key, mixed $default = null): mixed {
			return in_array($key, ['userId', 'user', 'uid', 'requestedBy'], true) === true ? 'mallory' : $default;
		});
		return $request;
	}

	/**
	 * A guard over the given session user, who is an administrator and holds every action.
	 *
	 * @param string|null $uid The session user.
	 *
	 * @return RequestGuard The guard.
	 */
	private function guard(?string $uid): RequestGuard {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => $userId === $uid);
		return new RequestGuard(userSession: $session, groupManager: $groups, actionAuth: $this->createMock(ActionAuthService::class));
	}

	/**
	 * Bulk delete runs for the session user.
	 *
	 * @return void
	 */
	public function testBulkDeleteActsAsTheSessionUser(): void {
		$service = $this->createMock(BulkOperationService::class);
		$service->expects($this->once())->method('bulkDelete')->with(['uuid-1'], 'alice', $this->equalTo(new BulkRunMode(dryRun: false, cascade: false)))->willReturn([]);
		$controller = new AdminBulkController(request: $this->forgedRequest(), bulkService: $service, guard: $this->guard(uid: 'alice'));

		$this->assertSame(200, $controller->bulkDelete(dashboardUuids: ['uuid-1'])->getStatus());
	}

	/**
	 * Bulk move runs for the session user.
	 *
	 * @return void
	 */
	public function testBulkMoveActsAsTheSessionUser(): void {
		$service = $this->createMock(BulkOperationService::class);
		$service->expects($this->once())->method('bulkMove')->with(['uuid-1'], 'parent-1', 'alice', $this->equalTo(new BulkRunMode(dryRun: false, cascade: false)))->willReturn([]);
		$controller = new AdminBulkController(request: $this->forgedRequest(), bulkService: $service, guard: $this->guard(uid: 'alice'));

		$this->assertSame(200, $controller->bulkMove(dashboardUuids: ['uuid-1'], parentUuid: 'parent-1')->getStatus());
	}

	/**
	 * Bulk reindex runs for the session user.
	 *
	 * @return void
	 */
	public function testBulkReindexActsAsTheSessionUser(): void {
		$service = $this->createMock(BulkOperationService::class);
		$service->expects($this->once())->method('bulkReindex')->with(['uuid-1'], 'alice', $this->equalTo(new BulkRunMode(dryRun: false, cascade: false)))->willReturn([]);
		$controller = new AdminBulkController(request: $this->forgedRequest(), bulkService: $service, guard: $this->guard(uid: 'alice'));

		$this->assertSame(200, $controller->bulkReindex(dashboardUuids: ['uuid-1'])->getStatus());
	}

	/**
	 * A cleanup purge is recorded against the session user.
	 *
	 * @return void
	 */
	public function testCleanupPurgeActsAsTheSessionUser(): void {
		$service = $this->createMock(OrphanedDataCleanupService::class);
		$service->expects($this->once())->method('purge')->with([], 'alice', 'api')->willReturn($this->createMock(CleanupResult::class));
		$controller = new AdminCleanupController(
			request: $this->forgedRequest(),
			cleanup: new CleanupSources(cleanupService: $service, registry: $this->createMock(CategoryRegistryService::class)),
			guard: $this->guard(uid: 'alice')
		);

		$this->assertSame(200, $controller->purge()->getStatus());
	}

}
