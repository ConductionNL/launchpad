<?php

/**
 * BulkOperationServiceTest
 *
 * Unit tests for the dashboard-bulk-operations service. Covers
 * REQ-BULK-001..011: per-uuid idempotency, all-or-nothing permission
 * pre-check, request size cap, dry-run isolation, and per-operation
 * envelope shape (delete / move / status / reindex).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\BulkOperationAccess;
use OCA\LaunchPad\Service\BulkDashboardStores;
use InvalidArgumentException;
use OCA\LaunchPad\Activity\ActivityPublisher;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Exception\DashboardHasChildrenException;
use OCA\LaunchPad\Service\BulkOperationService;
use OCA\LaunchPad\Service\BulkStatusRequest;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\PermissionDeniedException;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for {@see BulkOperationService}.
 */
class BulkOperationServiceTest extends TestCase {

	/**
	 * @var DashboardMapper&MockObject
	 */
	private $dashboardMapper;

	/**
	 * @var WidgetPlacementMapper&MockObject
	 */
	private $placementMapper;

	/**
	 * @var PermissionService&MockObject
	 */
	private $permissionService;

	/**
	 * @var DashboardTreeService&MockObject
	 */
	private $treeService;

	/**
	 * @var ActivityPublisher&MockObject
	 */
	private $activityPublisher;

	/**
	 * @var IGroupManager&MockObject
	 */
	private $groupManager;

	/**
	 * @var IAppConfig&MockObject
	 */
	private $appConfig;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	private BulkOperationService $service;

	protected function setUp(): void {
		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$this->permissionService = $this->createMock(PermissionService::class);
		$this->treeService = $this->createMock(DashboardTreeService::class);
		$this->activityPublisher = $this->createMock(ActivityPublisher::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->appConfig->method('getValueInt')->willReturn(500);
		$this->permissionService->method('resolveAccessLevel')
			->willReturn(Dashboard::PERMISSION_FULL);

		$this->service = new BulkOperationService(
			stores: new BulkDashboardStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				treeService: $this->treeService
			),
			access: new BulkOperationAccess(
				permissionService: $this->permissionService,
				groupManager: $this->groupManager,
				appConfig: $this->appConfig
			),
			activityPublisher: $this->activityPublisher,
			logger: $this->logger
		);
	}//end setUp()

	/**
	 * Build a minimal Dashboard entity.
	 */
	private function makeDashboard(
		string $uuid,
		?string $parentUuid = null,
		string $publicationStatus = Dashboard::STATUS_PUBLISHED,
		?int $id = 1,
	): Dashboard {
		$dash = new Dashboard();
		$dash->setUuid($uuid);
		if ($parentUuid !== null) {
			$dash->setParentUuid($parentUuid);
		}

		$dash->setPublicationStatus($publicationStatus);
		if ($id !== null) {
			$dash->setId($id);
		}

		return $dash;
	}//end makeDashboard()

	public function testBulkDeleteHardDeletesEachDashboard(): void {
		$dash1 = $this->makeDashboard(uuid: 'uuid-1', id: 11);
		$dash2 = $this->makeDashboard(uuid: 'uuid-2', id: 12);

		$this->dashboardMapper->method('findByUuid')->willReturnMap(
			[
				['uuid-1', $dash1],
				['uuid-2', $dash2],
			]
		);
		$this->dashboardMapper->method('countChildrenByParent')->willReturn(0);

		$this->dashboardMapper->expects(self::exactly(2))->method('delete');
		$this->placementMapper->expects(self::exactly(2))->method('deleteByDashboardId');

		$result = $this->service->bulkDelete(
			dashboardUuids: ['uuid-1', 'uuid-2'],
			userId: 'admin',
			dryRun: false,
			cascade: false
		);

		self::assertSame(2, $result['deletedCount']);
		self::assertSame(0, $result['skippedCount']);
		self::assertSame([], $result['errors']);
		self::assertFalse($result['dryRun']);
	}//end testBulkDeleteHardDeletesEachDashboard()

	/**
	 * With a dispatcher wired, each deleted row announces its removal with
	 * the owner's id, or the actor's for an ownerless row.
	 *
	 * @return void
	 */
	public function testBulkDeleteAnnouncesEachDeletedDashboard(): void {
		$owned = $this->makeDashboard(uuid: 'uuid-1', id: 11);
		$owned->setUserId('alice');
		$owned->setType(Dashboard::TYPE_USER);
		$orphan = $this->makeDashboard(uuid: 'uuid-2', id: 12);
		$this->dashboardMapper->method('findByUuid')->willReturnMap([['uuid-1', $owned], ['uuid-2', $orphan]]);
		$this->dashboardMapper->method('countChildrenByParent')->willReturn(0);
		$events = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use (&$events): void {
				$events[] = $event;
			}
		);
		$service = new BulkOperationService(
			stores: new BulkDashboardStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				treeService: $this->treeService,
				eventDispatcher: $dispatcher
			),
			access: new BulkOperationAccess(
				permissionService: $this->permissionService,
				groupManager: $this->groupManager,
				appConfig: $this->appConfig
			),
			activityPublisher: $this->activityPublisher,
			logger: $this->logger
		);

		$result = $service->bulkDelete(dashboardUuids: ['uuid-1', 'uuid-2'], userId: 'admin', dryRun: false, cascade: false);

		self::assertSame(2, $result['deletedCount']);
		self::assertCount(2, $events);
		self::assertInstanceOf(DashboardDeletedEvent::class, $events[0]);
		self::assertSame('uuid-1', $events[0]->getDashboardUuid());
		self::assertSame('alice', $events[0]->getOwnerUserId());
		self::assertSame(11, $events[0]->getDashboardId());
		self::assertSame('admin', $events[1]->getOwnerUserId());
		self::assertSame(Dashboard::TYPE_USER, $events[1]->getType());
	}//end testBulkDeleteAnnouncesEachDeletedDashboard()

	/**
	 * A row without a UUID has no children to count and is deleted as a leaf.
	 *
	 * @return void
	 */
	public function testBulkDeleteOfARowWithoutUuidSkipsTheChildCount(): void {
		$this->dashboardMapper->method('findByUuid')->willReturn($this->makeDashboard(uuid: '', id: 13));
		$this->dashboardMapper->expects(self::never())->method('countChildrenByParent');
		$this->placementMapper->expects(self::once())->method('deleteByDashboardId')->with(dashboardId: 13);

		$result = $this->service->bulkDelete(dashboardUuids: ['legacy'], userId: 'admin', dryRun: false, cascade: false);

		self::assertSame(1, $result['deletedCount']);
	}//end testBulkDeleteOfARowWithoutUuidSkipsTheChildCount()

	public function testBulkDeleteSkipsAlreadyDeleted(): void {
		$dash1 = $this->makeDashboard(uuid: 'uuid-1', id: 11);

		$this->dashboardMapper->method('findByUuid')->willReturnCallback(
			function (string $uuid) use ($dash1) {
				if ($uuid === 'uuid-1') {
					return $dash1;
				}

				throw new DoesNotExistException(msg: 'gone');
			}
		);
		$this->dashboardMapper->method('countChildrenByParent')->willReturn(0);

		$result = $this->service->bulkDelete(
			dashboardUuids: ['uuid-1', 'uuid-2'],
			userId: 'admin',
			dryRun: false,
			cascade: false
		);

		self::assertSame(1, $result['deletedCount']);
		self::assertSame(1, $result['skippedCount']);
		self::assertSame('uuid-2', $result['errors'][0]['uuid']);
		self::assertSame(BulkOperationService::REASON_ALREADY_DELETED, $result['errors'][0]['reason']);
	}//end testBulkDeleteSkipsAlreadyDeleted()

	public function testBulkDeleteParentWithChildrenAndCascadeFalseSkipsWithError(): void {
		$dash = $this->makeDashboard(uuid: 'parent', id: 1);
		$this->dashboardMapper->method('findByUuid')->willReturn($dash);
		$this->dashboardMapper->method('countChildrenByParent')->willReturn(5);

		$this->dashboardMapper->expects(self::never())->method('delete');

		$result = $this->service->bulkDelete(
			dashboardUuids: ['parent'],
			userId: 'admin',
			dryRun: false,
			cascade: false
		);

		self::assertSame(0, $result['deletedCount']);
		self::assertSame(1, $result['skippedCount']);
		self::assertCount(1, $result['errors']);
		self::assertSame(DashboardHasChildrenException::ERROR_CODE, $result['errors'][0]['reason']);
		self::assertSame(5, $result['errors'][0]['childCount']);
	}//end testBulkDeleteParentWithChildrenAndCascadeFalseSkipsWithError()

	public function testBulkDeleteCascadeTrueDelegatesToTreeService(): void {
		$dash = $this->makeDashboard(uuid: 'parent', id: 1);
		$this->dashboardMapper->method('findByUuid')->willReturn($dash);
		$this->dashboardMapper->method('countChildrenByParent')->willReturn(5);
		$this->treeService->expects(self::once())->method('deleteSubtree')->willReturn(6);

		$this->dashboardMapper->expects(self::never())->method('delete');

		$result = $this->service->bulkDelete(
			dashboardUuids: ['parent'],
			userId: 'admin',
			dryRun: false,
			cascade: true
		);

		self::assertSame(6, $result['deletedCount']);
		self::assertSame(0, $result['skippedCount']);
		self::assertSame([], $result['errors']);
	}//end testBulkDeleteCascadeTrueDelegatesToTreeService()

	public function testBulkDeleteRejectsRequestExceedingCap(): void {
		$uuids = array_fill(start_index: 0, count: 501, value: 'uuid');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('maximum is 500');
		$this->service->bulkDelete(dashboardUuids: $uuids, userId: 'admin', dryRun: false, cascade: false);
	}//end testBulkDeleteRejectsRequestExceedingCap()

	public function testBulkDeletePermissionDeniedIsAllOrNothing(): void {
		$dash = $this->makeDashboard(uuid: 'uuid-3', id: 3);
		$this->dashboardMapper->method('findByUuid')->willReturn($dash);

		// Override the default permission resolution.
		$perm = $this->createMock(PermissionService::class);
		$perm->method('resolveAccessLevel')->willReturn(null);

		$service = new BulkOperationService(
			stores: new BulkDashboardStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				treeService: $this->treeService
			),
			access: new BulkOperationAccess(
				permissionService: $perm,
				groupManager: $this->groupManager,
				appConfig: $this->appConfig
			),
			activityPublisher: $this->activityPublisher,
			logger: $this->logger
		);

		$this->dashboardMapper->expects(self::never())->method('delete');

		$caught = false;
		try {
			$service->bulkDelete(
				dashboardUuids: ['uuid-3'],
				userId: 'admin',
				dryRun: false,
				cascade: false
			);
		} catch (PermissionDeniedException $e) {
			$caught = true;
			self::assertSame(['uuid-3'], $e->getDeniedUuids());
		}

		self::assertTrue($caught, 'expected PermissionDeniedException');
	}//end testBulkDeletePermissionDeniedIsAllOrNothing()

	public function testReadingAnAdminTemplateDoesNotLetABulkOperationTouchIt(): void {
		$template = $this->makeDashboard(uuid: 'tpl-1', id: 7);
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$this->dashboardMapper->method('findByUuid')->willReturn($template);

		// The template is served to the actor (a read level), but its
		// management is the edit check's (REQ-PERM-011), and that says no.
		$perm = $this->createMock(PermissionService::class);
		$perm->method('resolveAccessLevel')->willReturn(Dashboard::PERMISSION_VIEW_ONLY);
		$perm->method('canEditDashboard')->willReturn(false);

		$service = new BulkOperationService(
			stores: new BulkDashboardStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				treeService: $this->treeService
			),
			access: new BulkOperationAccess(
				permissionService: $perm,
				groupManager: $this->groupManager,
				appConfig: $this->appConfig
			),
			activityPublisher: $this->activityPublisher,
			logger: $this->logger
		);

		$this->dashboardMapper->expects(self::never())->method('delete');
		$this->expectException(PermissionDeniedException::class);
		$service->bulkDelete(dashboardUuids: ['tpl-1'], userId: 'admin', dryRun: false, cascade: false);
	}//end testReadingAnAdminTemplateDoesNotLetABulkOperationTouchIt()

	public function testBulkDeleteNonAdminRejected(): void {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);

		$service = new BulkOperationService(
			stores: new BulkDashboardStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				treeService: $this->treeService
			),
			access: new BulkOperationAccess(
				permissionService: $this->permissionService,
				groupManager: $groupManager,
				appConfig: $this->appConfig
			),
			activityPublisher: $this->activityPublisher,
			logger: $this->logger
		);

		$this->expectException(PermissionDeniedException::class);
		$service->bulkDelete(dashboardUuids: ['uuid-1'], userId: 'bob', dryRun: false, cascade: false);
	}//end testBulkDeleteNonAdminRejected()

	public function testBulkDeleteDryRunDoesNotMutate(): void {
		$dash = $this->makeDashboard(uuid: 'uuid-1', id: 1);
		$this->dashboardMapper->method('findByUuid')->willReturn($dash);
		$this->dashboardMapper->method('countChildrenByParent')->willReturn(0);

		$this->dashboardMapper->expects(self::never())->method('delete');

		$result = $this->service->bulkDelete(
			dashboardUuids: ['uuid-1'],
			userId: 'admin',
			dryRun: true,
			cascade: false
		);

		self::assertSame(1, $result['wouldDeleteCount']);
		self::assertSame(0, $result['wouldSkipCount']);
		self::assertTrue($result['dryRun']);
	}//end testBulkDeleteDryRunDoesNotMutate()

	public function testBulkMoveValidBatch(): void {
		$dash = $this->makeDashboard(uuid: 'child', parentUuid: 'old');
		$parent = $this->makeDashboard(uuid: 'new-parent', id: 99);

		$this->dashboardMapper->method('findByUuid')->willReturnCallback(
			function (string $uuid) use ($dash, $parent) {
				return ($uuid === 'new-parent') ? $parent : $dash;
			}
		);

		$this->dashboardMapper->expects(self::once())->method('update');

		$result = $this->service->bulkMove(
			dashboardUuids: ['child'],
			parentUuid: 'new-parent',
			userId: 'admin',
			dryRun: false
		);

		self::assertSame(1, $result['movedCount']);
		self::assertSame(0, $result['skippedCount']);
	}//end testBulkMoveValidBatch()

	public function testBulkMoveDetectsCycle(): void {
		$dash = $this->makeDashboard(uuid: 'A', parentUuid: null);
		$parent = $this->makeDashboard(uuid: 'C');

		$this->dashboardMapper->method('findByUuid')->willReturnCallback(
			function (string $uuid) use ($dash, $parent) {
				return ($uuid === 'C') ? $parent : $dash;
			}
		);

		$this->treeService->method('validateParent')->willThrowException(
			new InvalidArgumentException(message: DashboardTreeService::ERR_CYCLE_DETECTED)
		);

		$this->dashboardMapper->expects(self::never())->method('update');

		$result = $this->service->bulkMove(
			dashboardUuids: ['A'],
			parentUuid: 'C',
			userId: 'admin',
			dryRun: false
		);

		self::assertSame(0, $result['movedCount']);
		self::assertSame(BulkOperationService::REASON_CYCLE_DETECTED, $result['errors'][0]['reason']);
	}//end testBulkMoveDetectsCycle()

	public function testBulkMoveNoOpWhenParentMatches(): void {
		$dash = $this->makeDashboard(uuid: 'child', parentUuid: 'target');
		$parent = $this->makeDashboard(uuid: 'target');

		$this->dashboardMapper->method('findByUuid')->willReturnCallback(
			function (string $uuid) use ($dash, $parent) {
				return ($uuid === 'target') ? $parent : $dash;
			}
		);

		$this->dashboardMapper->expects(self::never())->method('update');

		$result = $this->service->bulkMove(
			dashboardUuids: ['child'],
			parentUuid: 'target',
			userId: 'admin',
			dryRun: false
		);

		self::assertSame(0, $result['movedCount']);
		self::assertSame(1, $result['skippedCount']);
		self::assertSame(BulkOperationService::REASON_PARENT_ALREADY_MATCH, $result['errors'][0]['reason']);
	}//end testBulkMoveNoOpWhenParentMatches()

	public function testBulkMoveDryRun(): void {
		$dash = $this->makeDashboard(uuid: 'child', parentUuid: null);
		$parent = $this->makeDashboard(uuid: 'p');

		$this->dashboardMapper->method('findByUuid')->willReturnCallback(
			function (string $uuid) use ($dash, $parent) {
				return ($uuid === 'p') ? $parent : $dash;
			}
		);

		$this->dashboardMapper->expects(self::never())->method('update');

		$result = $this->service->bulkMove(
			dashboardUuids: ['child'],
			parentUuid: 'p',
			userId: 'admin',
			dryRun: true
		);

		self::assertSame(1, $result['wouldMoveCount']);
		self::assertTrue($result['dryRun']);
	}//end testBulkMoveDryRun()

	public function testBulkMoveRejectsMissingParent(): void {
		$this->dashboardMapper->method('findByUuid')->willThrowException(
			new DoesNotExistException(msg: 'missing')
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(DashboardTreeService::ERR_PARENT_NOT_FOUND);

		$this->service->bulkMove(
			dashboardUuids: ['child'],
			parentUuid: 'missing-parent',
			userId: 'admin',
			dryRun: false
		);
	}//end testBulkMoveRejectsMissingParent()

	/**
	 * Each operation writes one audit row named after it, with the batch
	 * size, the dry-run flag and, for status, the target status.
	 */
	public function testEveryOperationWritesItsAuditRow(): void {
		$rows = [];
		$this->activityPublisher->method('publish')->willReturnCallback(
			static function (\OCA\LaunchPad\Activity\ActivityRow $row, string $recipientUserId) use (&$rows): bool {
				$params = $row->extraParams;
				self::assertIsInt($params['durationMs']);
				unset($params['durationMs']);
				$rows[] = [$row->dashboard->uuid, $row->dashboard->name, $row->actorUserId, $recipientUserId, $params];
				return true;
			}
		);
		$this->dashboardMapper->method('findByUuid')->willReturn($this->makeDashboard(uuid: 'd1', publicationStatus: Dashboard::STATUS_DRAFT));

		$this->service->bulkDelete(dashboardUuids: ['d1', 'd2'], userId: 'admin', dryRun: true, cascade: false);
		$this->service->bulkMove(dashboardUuids: ['d1'], parentUuid: null, userId: 'admin', dryRun: true);
		$this->service->bulkStatus(dashboardUuids: ['d1'], request: new BulkStatusRequest(publicationStatus: Dashboard::STATUS_PUBLISHED, publishAt: null, dryRun: true), userId: 'admin');
		$this->service->bulkReindex(dashboardUuids: ['d1', 'd2', 'd3'], userId: 'admin', dryRun: true);

		$params = static fn (string $op, int $count, array $extra=[]): array => ['bulkOperation' => $op, 'dashboardCount' => $count, 'dryRun' => true] + $extra;
		self::assertSame(
			[
				['bulk-delete', 'Bulk delete (2 dashboards)', 'admin', 'admin', $params('delete', 2)],
				['bulk-move', 'Bulk move (1 dashboards)', 'admin', 'admin', $params('move', 1)],
				['bulk-status', 'Bulk status (1 dashboards)', 'admin', 'admin', $params('status', 1, ['publicationStatus' => Dashboard::STATUS_PUBLISHED])],
				['bulk-reindex', 'Bulk reindex (3 dashboards)', 'admin', 'admin', $params('reindex', 3)],
			],
			$rows
		);
	}//end testEveryOperationWritesItsAuditRow()

	/**
	 * A failing audit write is logged with the operation and does not stop
	 * the bulk operation; the row carried the duration in milliseconds.
	 */
	public function testAFailedAuditRowIsLoggedAndTheOperationCompletes(): void {
		$this->dashboardMapper->method('findByUuid')->willReturn($this->makeDashboard(uuid: 'd1', publicationStatus: Dashboard::STATUS_DRAFT));
		$failure = new \RuntimeException('activity down');
		$seen = [];
		$this->activityPublisher->method('publish')->willReturnCallback(
			static function (\OCA\LaunchPad\Activity\ActivityRow $row) use (&$seen, $failure): bool {
				$seen[] = [$row->type, $row->extraParams['durationMs'] >= 0, $row->extraParams['durationMs'] < 60000];
				throw $failure;
			}
		);
		$this->logger->expects(self::once())->method('warning')->with(
			'BulkOperationService audit event failed',
			['operation' => 'reindex', 'exception' => $failure]
		);

		$result = $this->service->bulkReindex(dashboardUuids: ['d1'], userId: 'admin', dryRun: true);

		self::assertSame([[\OCA\LaunchPad\Activity\Extension::EVENT_UPDATED, true, true]], $seen);
		self::assertIsArray($result);
	}//end testAFailedAuditRowIsLoggedAndTheOperationCompletes()

	public function testBulkStatusValidPublishesDrafts(): void {
		$dash = $this->makeDashboard(uuid: 'd1', publicationStatus: Dashboard::STATUS_DRAFT);
		$this->dashboardMapper->method('findByUuid')->willReturn($dash);

		$this->dashboardMapper->expects(self::once())->method('update');

		$result = $this->service->bulkStatus(
			dashboardUuids: ['d1'],
			request: new BulkStatusRequest(publicationStatus: Dashboard::STATUS_PUBLISHED, publishAt: null, dryRun: false),
			userId: 'admin'
		);

		self::assertSame(1, $result['updatedCount']);
		self::assertSame(0, $result['skippedCount']);
	}//end testBulkStatusValidPublishesDrafts()

	public function testBulkStatusIdempotentSkip(): void {
		$dash = $this->makeDashboard(uuid: 'd1', publicationStatus: Dashboard::STATUS_PUBLISHED);
		$this->dashboardMapper->method('findByUuid')->willReturn($dash);

		$this->dashboardMapper->expects(self::never())->method('update');

		$result = $this->service->bulkStatus(
			dashboardUuids: ['d1'],
			request: new BulkStatusRequest(publicationStatus: Dashboard::STATUS_PUBLISHED, publishAt: null, dryRun: false),
			userId: 'admin'
		);

		self::assertSame(0, $result['updatedCount']);
		self::assertSame(1, $result['skippedCount']);
		self::assertSame(BulkOperationService::REASON_STATUS_ALREADY_MATCH, $result['errors'][0]['reason']);
	}//end testBulkStatusIdempotentSkip()

	public function testBulkStatusInvalidStatusRejected(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('publicationStatus must be one of');

		$this->service->bulkStatus(
			dashboardUuids: ['d1'],
			request: new BulkStatusRequest(publicationStatus: 'bogus', publishAt: null, dryRun: false),
			userId: 'admin'
		);
	}//end testBulkStatusInvalidStatusRejected()

	public function testBulkStatusScheduledRequiresPublishAt(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('publishAt is required');

		$this->service->bulkStatus(
			dashboardUuids: ['d1'],
			request: new BulkStatusRequest(publicationStatus: Dashboard::STATUS_SCHEDULED, publishAt: null, dryRun: false),
			userId: 'admin'
		);
	}//end testBulkStatusScheduledRequiresPublishAt()

	public function testBulkStatusScheduledRejectsPastPublishAt(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->service->bulkStatus(
			dashboardUuids: ['d1'],
			request: new BulkStatusRequest(publicationStatus: Dashboard::STATUS_SCHEDULED, publishAt: '2000-01-01T00:00:00Z', dryRun: false),
			userId: 'admin'
		);
	}//end testBulkStatusScheduledRejectsPastPublishAt()

	public function testBulkReindexValidBatch(): void {
		$dash1 = $this->makeDashboard(uuid: 'd1');
		$dash2 = $this->makeDashboard(uuid: 'd2');

		$this->dashboardMapper->method('findByUuid')->willReturnMap(
			[
				['d1', $dash1],
				['d2', $dash2],
			]
		);

		$this->dashboardMapper->expects(self::exactly(2))->method('update');

		$result = $this->service->bulkReindex(
			dashboardUuids: ['d1', 'd2'],
			userId: 'admin',
			dryRun: false
		);

		self::assertSame(2, $result['reindexedCount']);
		self::assertSame([], $result['errors']);
	}//end testBulkReindexValidBatch()

	public function testBulkReindexDryRun(): void {
		$dash1 = $this->makeDashboard(uuid: 'd1');
		$this->dashboardMapper->method('findByUuid')->willReturn($dash1);

		$this->dashboardMapper->expects(self::never())->method('update');

		$result = $this->service->bulkReindex(
			dashboardUuids: ['d1'],
			userId: 'admin',
			dryRun: true
		);

		self::assertSame(1, $result['wouldReindexCount']);
		self::assertTrue($result['dryRun']);
	}//end testBulkReindexDryRun()

	public function testEffectiveCapFallsBackOnInvalidConfig(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturn(0);

		$service = new BulkOperationService(
			stores: new BulkDashboardStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				treeService: $this->treeService
			),
			access: new BulkOperationAccess(
				permissionService: $this->permissionService,
				groupManager: $this->groupManager,
				appConfig: $appConfig
			),
			activityPublisher: $this->activityPublisher,
			logger: $this->logger
		);

		self::assertSame(BulkOperationService::DEFAULT_MAX_PER_REQUEST, $service->getEffectiveCap());
	}//end testEffectiveCapFallsBackOnInvalidConfig()

	public function testEmitsAuditEventOncePerOperation(): void {
		$dash = $this->makeDashboard(uuid: 'uuid-1', id: 1);
		$this->dashboardMapper->method('findByUuid')->willReturn($dash);
		$this->dashboardMapper->method('countChildrenByParent')->willReturn(0);

		$this->activityPublisher->expects(self::once())->method('publish');

		$this->service->bulkDelete(
			dashboardUuids: ['uuid-1'],
			userId: 'admin',
			dryRun: false,
			cascade: false
		);
	}//end testEmitsAuditEventOncePerOperation()
}//end class
