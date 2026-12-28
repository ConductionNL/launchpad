<?php

/**
 * AdminCleanupControllerEnvelopeTest
 *
 * The envelopes of the orphaned-data cleanup endpoints: every field of a fresh
 * scan, and a dry-run purge that asks the service for a dry run.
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

use OCA\LaunchPad\Controller\AdminCleanupController;
use OCA\LaunchPad\Controller\CleanupSources;
use OCA\LaunchPad\Db\CleanupResult;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\Cleanup\CategoryRegistryService;
use OCA\LaunchPad\Service\OrphanedDataCleanupService;
use OCA\LaunchPad\Service\RequestGuard;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Controller\AdminCleanupController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\CleanupSources::class)]
#[UsesClass(\OCA\LaunchPad\Db\CleanupResult::class)]
#[UsesClass(\OCA\LaunchPad\Service\RequestGuard::class)]
class AdminCleanupControllerEnvelopeTest extends TestCase {
	private OrphanedDataCleanupService&MockObject $cleanupService;

	private CategoryRegistryService&MockObject $registry;

	private IGroupManager&MockObject $groupManager;

	private IUserSession&MockObject $userSession;

	/**
	 * Set up the shared collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->cleanupService = $this->createMock(OrphanedDataCleanupService::class);
		$this->registry = $this->createMock(CategoryRegistryService::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
	}//end setUp()

	/**
	 * Build the controller under test.
	 *
	 * @return AdminCleanupController
	 */
	private function makeController(): AdminCleanupController {
		return new AdminCleanupController(
			request: $this->createMock(IRequest::class),
			cleanup: new CleanupSources(cleanupService: $this->cleanupService, registry: $this->registry),
			guard: new RequestGuard(
				userSession: $this->userSession,
				groupManager: $this->groupManager,
				actionAuth: $this->createMock(ActionAuthService::class)
			)
		);
	}//end makeController()

	/**
	 * A signed-in user with the given admin flag.
	 *
	 * @param bool $isAdmin Whether the user is an admin.
	 *
	 * @return IUser
	 */
	private function user(bool $isAdmin): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('root');
		$this->groupManager->method('isAdmin')->with('root')->willReturn($isAdmin);

		return $user;
	}//end user()

	/**
	 * Scenario "GET /api/admin/cleanup/scan returns current orphan counts": every
	 * field of the envelope is there, and with no cache entry the scan is fresh.
	 *
	 * @return void
	 */
	public function testTheScanEnvelopeCarriesEveryFieldOfTheSpec(): void {
		$this->userSession->method('getUser')->willReturn($this->user(isAdmin: true));
		$this->cleanupService->method('getCachedScanResult')->willReturn(null);
		$this->cleanupService->expects($this->once())
			->method('scan')
			->willReturn(new CleanupResult(
				byCategory: ['expired_locks' => 3],
				totalRows: 3,
				durationMs: 12,
				dryRun: true,
				scannedAt: '2026-11-13T10:00:00Z'
			));

		$response = $this->makeController()->scan();
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		foreach (['byCategory', 'totalRows', 'durationMs', 'dryRun', 'scannedAt', 'skipped', 'cached', 'cachedAt'] as $field) {
			$this->assertArrayHasKey($field, $data);
		}

		$this->assertFalse($data['cached']);
		$this->assertSame('2026-11-13T10:00:00Z', $data['scannedAt']);
	}

	/**
	 * Scenario "Purge with dryRun=true": the service is asked for a dry run, and the
	 * answer has the purge envelope with `dryRun: true`.
	 *
	 * @return void
	 */
	public function testADryRunPurgeAsksForADryRunAndSaysSo(): void {
		$this->userSession->method('getUser')->willReturn($this->user(isAdmin: true));
		$this->registry->method('getCategoryNames')->willReturn(['expired_locks']);
		$asked = null;
		$this->cleanupService->expects($this->once())
			->method('previewPurge')
			->willReturnCallback(
				function (array $categoryNames) use (&$asked): CleanupResult {
					$dryRun = true;
					$asked  = $dryRun;

					return new CleanupResult(
						byCategory: ['expired_locks' => 4],
						totalRows: 4,
						durationMs: 5,
						dryRun: $dryRun,
						scannedAt: '2026-11-13T10:00:00Z'
					);
				}
			);

		$response = $this->makeController()->purge(categories: ['expired_locks'], dryRun: true);
		$data = $response->getData();

		$this->assertTrue($asked);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertTrue($data['dryRun']);
		$this->assertSame(['expired_locks' => 4], $data['purgedByCategory']);
		foreach (['purgedByCategory', 'totalRows', 'durationMs', 'dryRun', 'skipped'] as $field) {
			$this->assertArrayHasKey($field, $data);
		}
	}
}
