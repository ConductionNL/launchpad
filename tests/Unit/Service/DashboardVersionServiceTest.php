<?php

/**
 * DashboardVersionService Test
 *
 * Unit tests for the dashboard versioning service backing the
 * `dashboard-versioning` capability (REQ-VERS-001..009). Covers:
 *   - automatic snapshot capture (REQ-VERS-001)
 *   - debounce window enforcement (REQ-VERS-001)
 *   - explicit snapshot creation bypasses debounce (REQ-VERS-002)
 *   - permission guard returns canonical sentinel (REQ-VERS-003..005)
 *   - retention pruning is invoked on every successful insert
 *     (REQ-VERS-006)
 *   - restore captures a pre-restore snapshot (REQ-VERS-005)
 *   - restore-to-current is idempotent (REQ-VERS-005)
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

use OCA\LaunchPad\Service\VersionStores;
use Exception;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Db\DashboardVersionMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IGroupManager;
use PHPUnit\Framework\MockObject\MockObject;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for the dashboard version service.
 */
class DashboardVersionServiceTest extends TestCase {

	/**
	 * Version mapper mock.
	 *
	 * @var DashboardVersionMapper&MockObject
	 */
	private $versionMapper;

	/**
	 * Dashboard mapper mock.
	 *
	 * @var DashboardMapper&MockObject
	 */
	private $dashboardMapper;

	/**
	 * Placement mapper mock.
	 *
	 * @var WidgetPlacementMapper&MockObject
	 */
	private $placementMapper;

	/**
	 * Group manager mock.
	 *
	 * @var IGroupManager&MockObject
	 */
	private $groupManager;

	/**
	 * Cache factory mock.
	 *
	 * @var ICacheFactory&MockObject
	 */
	private $cacheFactory;

	/**
	 * Cache mock.
	 *
	 * @var ICache&MockObject
	 */
	private $cache;

	/**
	 * Service under test.
	 *
	 * @var DashboardVersionService
	 */
	private DashboardVersionService $service;

	/**
	 * Set up fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->versionMapper = $this->createMock(DashboardVersionMapper::class);
		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->cache = $this->createMock(ICache::class);
		$logger = $this->createMock(LoggerInterface::class);

		$this->cacheFactory->method('createDistributed')
			->willReturn($this->cache);

		$this->service = new DashboardVersionService(
			stores: new VersionStores(
				versionMapper: $this->versionMapper,
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper
			),
			groupManager: $this->groupManager,
			cacheFactory: $this->cacheFactory,
			logger: $logger
		);
	}//end setUp()

	/**
	 * Build a minimal owner-stamped dashboard fixture.
	 *
	 * @param string $userId The owning user.
	 * @param string $uuid The UUID to assign.
	 *
	 * @return Dashboard The fixture entity.
	 */
	private function makeDashboard(
		string $userId = 'alice',
		string $uuid = 'd-uuid-1',
	): Dashboard {
		$dashboard = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUuid($uuid);
		$dashboard->setUserId($userId);
		$dashboard->setName('Test');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		return $dashboard;
	}//end makeDashboard()

	/**
	 * REQ-VERS-001: automatic snapshot inserts a row when no debounce
	 * key is set, and increments versionNumber from max+1.
	 *
	 * @return void
	 */
	public function testAutomaticSnapshotInsertsRow(): void {
		$dashboard = $this->makeDashboard();

		$this->cache->method('hasKey')->willReturn(false);

		$this->versionMapper->method('findMaxVersionNumber')
			->with(dashboardUuid: 'd-uuid-1')
			->willReturn(2);

		$this->versionMapper->expects($this->once())
			->method('insert')
			->willReturnArgument(0);

		$this->versionMapper->expects($this->once())
			->method('pruneOldVersions')
			->with(
				dashboardUuid: 'd-uuid-1',
				keepCount: DashboardVersionService::RETENTION_LIMIT
			);

		$this->placementMapper->method('findByDashboardId')->willReturn([]);

		$result = $this->service->captureSnapshot(
			dashboard: $dashboard,
			createdBy: 'alice',
			options: [
				'snapshotJson' => null,
				'note'         => null,
				'explicit'     => false,
			]
		);

		$this->assertNotNull($result);
		$this->assertSame(3, $result->getVersionNumber());
		$this->assertSame('alice', $result->getCreatedBy());
		$this->assertNull($result->getNote());
	}//end testAutomaticSnapshotInsertsRow()

	/**
	 * REQ-VERS-001: an automatic snapshot notes what changed since the
	 * dashboard's newest stored version.
	 *
	 * @return void
	 */
	public function testAutomaticSnapshotNotesWhatChanged(): void {
		$dashboard = $this->makeDashboard();
		$previous  = new DashboardVersion();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$previous->setSnapshotJson('{"dashboard":{"name":"Test"},"placements":[]}');

		$this->cache->method('hasKey')->willReturn(false);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(1);
		$this->versionMapper->expects($this->once())
			->method('findLatestByDashboard')
			->with(dashboardUuid: 'd-uuid-1', limit: 1)
			->willReturn([$previous]);
		$this->versionMapper->method('insert')->willReturnArgument(0);

		$result = $this->service->captureSnapshot(
			dashboard: $dashboard,
			createdBy: 'alice',
			options: [
				'snapshotJson' => '{"dashboard":{"name":"Test"},"placements":[{"id":5,"widgetId":"notes","customTitle":"Notes"}]}',
				'note'         => 'ignored',
			]
		);

		$this->assertNotNull(actual: $result);
		$this->assertSame(expected: 'Widget Notes added', actual: $result->getNote());
	}//end testAutomaticSnapshotNotesWhatChanged()

	/**
	 * REQ-VERS-001: a failing lookup of the previous version leaves the
	 * note empty and still stores the snapshot.
	 *
	 * @return void
	 */
	public function testAutomaticSnapshotSurvivesAFailingChangeLookup(): void {
		$this->cache->method('hasKey')->willReturn(false);
		$this->versionMapper->method('findLatestByDashboard')->willThrowException(new RuntimeException('db down'));
		$this->versionMapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$result = $this->service->captureSnapshot(
			dashboard: $this->makeDashboard(),
			createdBy: 'alice',
			options: ['snapshotJson' => '{"placements":[]}']
		);

		$this->assertNotNull(actual: $result);
		$this->assertNull(actual: $result->getNote());
	}//end testAutomaticSnapshotSurvivesAFailingChangeLookup()

	/**
	 * REQ-VERS-001: debounce key present → automatic snapshot is
	 * suppressed. The mapper MUST NOT be touched.
	 *
	 * @return void
	 */
	public function testAutomaticSnapshotIsDebounced(): void {
		$dashboard = $this->makeDashboard();

		$this->cache->method('hasKey')->willReturn(true);
		$this->versionMapper->expects($this->never())->method('insert');
		$this->versionMapper->expects($this->never())->method('findMaxVersionNumber');

		$result = $this->service->captureSnapshot(
			dashboard: $dashboard,
			createdBy: 'alice',
			options: [
				'snapshotJson' => '{}',
				'note'         => null,
				'explicit'     => false,
			]
		);

		$this->assertNull($result);
	}//end testAutomaticSnapshotIsDebounced()

	/**
	 * REQ-VERS-002: explicit snapshot bypasses the debounce window.
	 *
	 * @return void
	 */
	public function testExplicitSnapshotBypassesDebounce(): void {
		$dashboard = $this->makeDashboard();

		$this->cache->method('hasKey')->willReturn(true);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(0);
		$this->versionMapper->expects($this->once())
			->method('insert')
			->willReturnArgument(0);
		$this->versionMapper->expects($this->once())->method('pruneOldVersions');

		$result = $this->service->captureSnapshot(
			dashboard: $dashboard,
			createdBy: 'alice',
			options: [
				'snapshotJson' => '{"foo":1}',
				'note'         => 'manual',
				'explicit'     => true,
			]
		);

		$this->assertNotNull($result);
		$this->assertSame(1, $result->getVersionNumber());
		$this->assertSame('manual', $result->getNote());
		$this->assertSame('{"foo":1}', $result->getSnapshotJson());
	}//end testExplicitSnapshotBypassesDebounce()

	/**
	 * REQ-VERS-003: list endpoint serialises each version row and
	 * returns `modeSupported: true` for DB-backed dashboards.
	 *
	 * @return void
	 */
	public function testListVersionsReturnsRows(): void {
		$dashboard = $this->makeDashboard();

		$row = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$row->setDashboardUuid('d-uuid-1');
		$row->setVersionNumber(2);
		$row->setCreatedBy('alice');
		$row->setCreatedAt('2026-05-02 10:00:00');
		$row->setSnapshotJson('{"x":1}');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->versionMapper->method('findLatestByDashboard')
			->willReturn([$row]);

		$envelope = $this->service->listVersions(
			dashboard: $dashboard,
			requestingUser: 'alice'
		);

		$this->assertTrue($envelope['modeSupported']);
		$this->assertCount(1, $envelope['versions']);
		$this->assertSame(2, $envelope['versions'][0]['versionNumber']);
		$this->assertArrayNotHasKey(
			key: 'snapshotJson',
			array: $envelope['versions'][0]
		);
	}//end testListVersionsReturnsRows()

	/**
	 * REQ-VERS-003 / -004 / -005: non-owner non-admin caller MUST be
	 * rejected with the canonical sentinel.
	 *
	 * @return void
	 */
	public function testPermissionGuardRejectsNonOwnerNonAdmin(): void {
		$dashboard = $this->makeDashboard(userId: 'alice');
		$this->groupManager->method('isAdmin')->willReturn(false);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage(
			DashboardVersionService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN
		);

		$this->service->listVersions(
			dashboard: $dashboard,
			requestingUser: 'bob'
		);
	}//end testPermissionGuardRejectsNonOwnerNonAdmin()

	/**
	 * REQ-VERS-005: restore captures a pre-restore snapshot before
	 * applying the historical body.
	 *
	 * @return void
	 */
	public function testRestoreCapturesPreRestoreSnapshot(): void {
		$dashboard = $this->makeDashboard();

		$target = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$target->setDashboardUuid('d-uuid-1');
		$target->setVersionNumber(2);
		$target->setSnapshotJson('{"old":true}');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->versionMapper->method('findByDashboardAndVersion')
			->willReturn($target);
		// Latest is 5, target is 2 → not idempotent path.
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(5);

		// The pre-restore snapshot and the restored draft (publication-is-a-version).
		$this->versionMapper->expects($this->exactly(count: 2))
			->method('insert')
			->willReturnArgument(0);
		$this->versionMapper->method('pruneOldVersions');
		$this->placementMapper->method('findByDashboardId')->willReturn([]);

		$this->dashboardMapper->expects($this->once())->method('update');

		$result = $this->service->restoreVersion(
			dashboard: $dashboard,
			versionNumber: 2,
			restoringUser: 'alice'
		);

		$this->assertSame('{"old":true}', $result['snapshot']);
		$this->assertSame(2, $result['version']->getVersionNumber());
	}//end testRestoreCapturesPreRestoreSnapshot()

	/**
	 * A restored placement must carry the snapshot's FIELDS, not the DB defaults.
	 *
	 * This is the case no existing restore test covered: all three of them stub
	 * `findByDashboardId` to `[]`, so `applySnapshotPayload()`'s copy loop never
	 * executed and the bug below was invisible to a green suite.
	 *
	 * THE BUG. The loop guarded each assignment with
	 * `method_exists($entity, 'set'.ucfirst($field))`. 31 of WidgetPlacement's 33
	 * setters are MAGIC — declared as `@method` and dispatched through
	 * Entity::__call — and method_exists() is false for those. So every field was
	 * skipped, the placement was inserted with nothing but its dashboard id, and
	 * the remaining columns fell back to their DB defaults. Live, that surfaced as
	 *
	 *   Not null violation: null value in column "widget_id"
	 *
	 * because widget_id is NOT NULL and has no default, and the inserted row was
	 * otherwise exactly the default set (grid 4x4, is_visible 1, show_title 1).
	 *
	 * So this asserts the VALUES that arrive at the mapper, which is the only way
	 * to tell "restored" from "inserted a blank row and crashed".
	 *
	 * @return void
	 */
	public function testRestoredPlacementCarriesTheSnapshotFieldsNotTheDefaults(): void {
		$dashboard = $this->makeDashboard();
		// applySnapshotPayload() returns early when the dashboard has no id —
		// makeDashboard() does not set one, which is the second reason the copy
		// loop was unreachable from this suite.
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(1);

		$snapshot = json_encode(
			[
				'placements' => [
					[
						'id' => 99,
						'dashboardId' => 4242,
						'widgetId' => 'files',
						'gridX' => 3,
						'gridY' => 7,
						'gridWidth' => 6,
						'gridHeight' => 2,
						'isVisible' => 0,
						'customTitle' => 'restored title',
						'styleConfig' => ['bg' => 'red'],
						'calculatedFields' => [['key' => 'total', 'expression' => 'a + b']],
					],
				],
			]
		);

		$target = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$target->setDashboardUuid('d-uuid-1');
		$target->setVersionNumber(2);
		$target->setSnapshotJson($snapshot);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->versionMapper->method('findByDashboardAndVersion')->willReturn($target);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(5);
		$this->versionMapper->method('insert')->willReturnArgument(0);
		$this->versionMapper->method('pruneOldVersions');
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->dashboardMapper->method('update');

		$inserted = null;
		$this->placementMapper->expects($this->once())
			->method('insert')
			->willReturnCallback(
				function ($entity) use (&$inserted) {
					$inserted = $entity;
					return $entity;
				}
			);

		$this->service->restoreVersion(
			dashboard: $dashboard,
			versionNumber: 2,
			restoringUser: 'alice'
		);

		$this->assertNotNull($inserted, 'no placement was inserted at all');

		// The field that made this a 500 rather than a wrong row: NOT NULL, no
		// default, so it is the one the DB noticed.
		$this->assertSame('files', $inserted->getWidgetId());

		// The rest prove the loop actually assigned, rather than the DB defaults
		// happening to match. Every value here differs from its column default.
		$this->assertSame(3, $inserted->getGridX());
		$this->assertSame(7, $inserted->getGridY());
		$this->assertSame(6, $inserted->getGridWidth(), 'grid width is the DB default (4), so nothing was assigned');
		$this->assertSame(2, $inserted->getGridHeight(), 'grid height is the DB default (4), so nothing was assigned');
		$this->assertSame(0, $inserted->getIsVisible(), 'is_visible is the DB default (1), so nothing was assigned');
		$this->assertSame('restored title', $inserted->getCustomTitle());

		// styleConfig is TEXT in the DB and an object in the snapshot; the array
		// setter has to do the encoding or the column stores the string "Array".
		$this->assertSame(['bg' => 'red'], $inserted->getStyleConfigArray());
		// The calculated fields are TEXT too, and a snapshot carries them as a list.
		$this->assertSame(expected: [['key' => 'total', 'expression' => 'a + b']], actual: $inserted->getCalculatedFieldsArray());

		// The snapshot's dashboardId must be IGNORED — honouring it would let a
		// snapshot captured elsewhere move placements onto another dashboard.
		$this->assertSame(1, $inserted->getDashboardId());
	}//end testRestoredPlacementCarriesTheSnapshotFieldsNotTheDefaults()

	/**
	 * A snapshot placement with no widgetId is SKIPPED, not fatal.
	 *
	 * widget_id is NOT NULL with no default, so such a row cannot be inserted.
	 * Skipping it with a warning keeps an older or hand-edited snapshot
	 * restorable instead of making the whole version permanently un-restorable
	 * behind a 500.
	 *
	 * @return void
	 */
	public function testSnapshotPlacementWithoutWidgetIdIsSkippedRatherThanFatal(): void {
		$dashboard = $this->makeDashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(1);

		$target = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$target->setDashboardUuid('d-uuid-1');
		$target->setVersionNumber(2);
		$target->setSnapshotJson(json_encode(['placements' => [['gridX' => 1]]]));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->versionMapper->method('findByDashboardAndVersion')->willReturn($target);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(5);
		$this->versionMapper->method('insert')->willReturnArgument(0);
		$this->versionMapper->method('pruneOldVersions');
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->dashboardMapper->method('update');

		$this->placementMapper->expects($this->never())->method('insert');

		$result = $this->service->restoreVersion(
			dashboard: $dashboard,
			versionNumber: 2,
			restoringUser: 'alice'
		);

		$this->assertSame(2, $result['version']->getVersionNumber());
	}//end testSnapshotPlacementWithoutWidgetIdIsSkippedRatherThanFatal()

	/**
	 * REQ-VERS-005: restoring to the current version is a no-op — no
	 * pre-restore snapshot, no DB update.
	 *
	 * @return void
	 */
	public function testRestoreToCurrentIsNoOp(): void {
		$dashboard = $this->makeDashboard();

		$target = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$target->setDashboardUuid('d-uuid-1');
		$target->setVersionNumber(5);
		$target->setSnapshotJson('{"current":true}');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->versionMapper->method('findByDashboardAndVersion')
			->willReturn($target);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(5);
		$this->versionMapper->expects($this->never())->method('insert');
		$this->dashboardMapper->expects($this->never())->method('update');

		$result = $this->service->restoreVersion(
			dashboard: $dashboard,
			versionNumber: 5,
			restoringUser: 'alice'
		);

		$this->assertSame('{"current":true}', $result['snapshot']);
	}//end testRestoreToCurrentIsNoOp()

	/**
	 * Board LpRestoreVersion: the current state stays as the next number
	 * when the newest version differs from it, and the preview carries the
	 * current placements for the "What changes" list.
	 *
	 * @return void
	 */
	public function testRestorePreviewKeepsTheCurrentStateAsTheNextNumber(): void {
		$dashboard = $this->makeDashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(1);

		$current = new WidgetPlacement();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$current->setId(10);
		$current->setDashboardId(1);
		$current->setWidgetId('text');
		$current->setGridWidth(6);
		$newest = new DashboardVersion();
		$newest->setDashboardUuid('d-uuid-1');
		$newest->setVersionNumber(13);
		$newest->setSnapshotJson(json_encode(['placements' => [['id' => 9, 'widgetId' => 'clock']]]));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->placementMapper->method('findByDashboardId')->willReturn([$current]);
		$this->versionMapper->method('findLatestByDashboard')->willReturn([$newest]);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(13);

		$preview = $this->service->restorePreview(dashboard: $dashboard);

		$this->assertSame(14, $preview['keptAs']);
		$this->assertCount(1, $preview['placements']);
		$this->assertSame('text', $preview['placements'][0]['widgetId']);
		$this->assertSame(6, $preview['placements'][0]['gridWidth']);
	}//end testRestorePreviewKeepsTheCurrentStateAsTheNextNumber()

	/**
	 * When the newest version already holds the current placements no copy is
	 * made, so the current state stays as that version.
	 *
	 * @return void
	 */
	public function testRestorePreviewKeepsTheCurrentStateAsTheNewestWhenItHoldsIt(): void {
		$dashboard = $this->makeDashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(1);

		$current = new WidgetPlacement();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$current->setId(10);
		$current->setDashboardId(1);
		$current->setWidgetId('text');
		$newest = new DashboardVersion();
		$newest->setDashboardUuid('d-uuid-1');
		$newest->setVersionNumber(13);
		$newest->setSnapshotJson(json_encode(['placements' => [array_merge($current->jsonSerialize(), ['id' => 99])]]));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->placementMapper->method('findByDashboardId')->willReturn([$current]);
		$this->versionMapper->method('findLatestByDashboard')->willReturn([$newest]);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(13);

		$this->assertSame(13, $this->service->restorePreview(dashboard: $dashboard)['keptAs']);
	}//end testRestorePreviewKeepsTheCurrentStateAsTheNewestWhenItHoldsIt()

	/**
	 * REQ-VERS-005 "Restore is reversible": the newest version is a
	 * pre-restore snapshot that differs from the dashboard, so restoring it
	 * is a real restore, not the no-op for the current version.
	 *
	 * @return void
	 */
	public function testRestoringTheNewestVersionThatDiffersFromTheDashboardRestoresIt(): void {
		$dashboard = $this->makeDashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(1);

		$current = new WidgetPlacement();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$current->setId(10);
		$current->setDashboardId(1);
		$current->setWidgetId('text');
		$current->setContentArray(['text' => 'state-3']);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$target = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$target->setDashboardUuid('d-uuid-1');
		$target->setVersionNumber(6);
		$stored = ['id' => 9, 'dashboardId' => 1, 'widgetId' => 'text', 'content' => ['text' => 'state-5']];
		$target->setSnapshotJson(json_encode(['placements' => [$stored]]));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->versionMapper->method('findByDashboardAndVersion')->willReturn($target);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(6);
		$this->placementMapper->method('findByDashboardId')->willReturn([$current]);
		$this->versionMapper->expects($this->exactly(count: 2))->method('insert')->willReturnArgument(0);
		$this->dashboardMapper->expects($this->once())->method('update');
		$this->placementMapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$this->service->restoreVersion(dashboard: $dashboard, versionNumber: 6, restoringUser: 'alice');
	}//end testRestoringTheNewestVersionThatDiffersFromTheDashboardRestoresIt()

	/**
	 * The newest version holding the same placements as the dashboard, under
	 * other ids and timestamps, is the current version: restoring it is a no-op.
	 *
	 * @return void
	 */
	public function testRestoringTheNewestVersionEqualToTheDashboardIsNoOp(): void {
		$dashboard = $this->makeDashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(1);

		$current = new WidgetPlacement();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$current->setId(10);
		$current->setDashboardId(1);
		$current->setWidgetId('text');
		$current->setContentArray(['text' => 'state-5']);
		$current->setUpdatedAt('2026-11-20 10:00:00');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$stored = json_decode((string)json_encode($current->jsonSerialize()), associative: true);
		$stored['id'] = 9;
		$stored['updatedAt'] = '2026-11-19 09:00:00';

		$target = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$target->setDashboardUuid('d-uuid-1');
		$target->setVersionNumber(5);
		$target->setSnapshotJson(json_encode(['placements' => [$stored]]));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->versionMapper->method('findByDashboardAndVersion')->willReturn($target);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(5);
		$this->placementMapper->method('findByDashboardId')->willReturn([$current]);
		$this->versionMapper->expects($this->never())->method('insert');
		$this->dashboardMapper->expects($this->never())->method('update');

		$this->service->restoreVersion(dashboard: $dashboard, versionNumber: 5, restoringUser: 'alice');
	}//end testRestoringTheNewestVersionEqualToTheDashboardIsNoOp()

	/**
	 * REQ-VERS-005: admin caller is allowed to restore a dashboard
	 * owned by another user.
	 *
	 * @return void
	 */
	public function testAdminMayRestoreOtherUsersDashboard(): void {
		$dashboard = $this->makeDashboard(userId: 'alice');
		$this->groupManager->method('isAdmin')->willReturn(true);

		$target = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$target->setDashboardUuid('d-uuid-1');
		$target->setVersionNumber(1);
		$target->setSnapshotJson('{}');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->versionMapper->method('findByDashboardAndVersion')
			->willReturn($target);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(2);
		$this->versionMapper->method('insert')->willReturnArgument(0);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);

		$result = $this->service->restoreVersion(
			dashboard: $dashboard,
			versionNumber: 1,
			restoringUser: 'admin'
		);

		$this->assertSame(1, $result['version']->getVersionNumber());
	}//end testAdminMayRestoreOtherUsersDashboard()

	/**
	 * Neither owner nor admin: the restore is refused before anything is read or written.
	 *
	 * @return void
	 */
	public function testNonOwnerMayNotRestore(): void {
		$dashboard = $this->makeDashboard(userId: 'alice');
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->versionMapper->expects($this->never())->method('findByDashboardAndVersion');
		$this->versionMapper->expects($this->never())->method('insert');
		$this->dashboardMapper->expects($this->never())->method('update');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage(DashboardVersionService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN);

		$this->service->restoreVersion(
			dashboard: $dashboard,
			versionNumber: 1,
			restoringUser: 'bob'
		);
	}//end testNonOwnerMayNotRestore()

	// =========================================================================
	// WF1: restoreVersion transaction envelope (wave-12 regression tests)
	// =========================================================================

	/**
	 * An explicit snapshot keeps its note and ignores the debounce; the
	 * restore first snapshots the current state under the note
	 * `pre-restore`.
	 *
	 * @return void
	 */
	public function testExplicitAndPreRestoreSnapshotsCarryTheirNotes(): void {
		$dashboard = $this->makeDashboard();
		$notes     = [];
		$this->cache->method('hasKey')->willReturn(true);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(2);
		$this->versionMapper->method('insert')->willReturnCallback(
			static function (DashboardVersion $v) use (&$notes): DashboardVersion {
				$notes[] = [$v->getNote(), $v->getCreatedBy()];
				return $v;
			}
		);
		$target = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$target->setDashboardUuid('d-uuid-1');
		$target->setVersionNumber(1);
		$target->setSnapshotJson('{"old":true}');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->versionMapper->method('findByDashboardAndVersion')->willReturn($target);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);

		$this->service->createExplicitSnapshot(dashboard: $dashboard, requestingUser: 'alice', note: 'before launch');
		$this->service->restoreVersion(dashboard: $dashboard, versionNumber: 1, restoringUser: 'alice');

		$this->assertSame([['before launch', 'alice'], ['pre-restore', 'alice'], ['Restored version 1', 'alice']], $notes);
	}//end testExplicitAndPreRestoreSnapshotsCarryTheirNotes()

	/**
	 * WF1 regression: restoreVersion wraps DB operations in a transaction
	 * — beginTransaction and commit are both called when $db is provided.
	 *
	 * @return void
	 */
	public function testRestoreVersionWrapsInTransaction(): void {
		$dashboard = $this->makeDashboard();
		$db = $this->createMock(IDBConnection::class);

		$target = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$target->setDashboardUuid('d-uuid-1');
		$target->setVersionNumber(2);
		$target->setSnapshotJson('{"old":true}');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->versionMapper->method('findByDashboardAndVersion')
			->willReturn($target);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(5);
		$this->versionMapper->method('insert')->willReturnArgument(0);
		$this->versionMapper->method('pruneOldVersions');
		$this->placementMapper->method('findByDashboardId')->willReturn([]);

		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->once())->method('commit');
		$db->expects($this->never())->method('rollBack');

		$service = new DashboardVersionService(
			stores: new VersionStores(
				versionMapper: $this->versionMapper,
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				db: $db
			),
			groupManager: $this->groupManager,
			cacheFactory: $this->cacheFactory,
			logger: $this->createMock(LoggerInterface::class)
		);

		$service->restoreVersion(
			dashboard:     $dashboard,
			versionNumber: 2,
			restoringUser: 'alice'
		);
	}//end testRestoreVersionWrapsInTransaction()

	/**
	 * WF1 regression: restoreVersion rolls back the transaction when a DB
	 * operation throws, so the dashboard is never left in a partial state.
	 *
	 * Uses dashboardMapper->update throwing to simulate a late-stage DB
	 * failure that survives captureSnapshot but aborts before commit.
	 *
	 * @return void
	 */
	public function testRestoreVersionRollsBackOnFailure(): void {
		$dashboard = $this->makeDashboard();
		$db = $this->createMock(IDBConnection::class);

		$target = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$target->setDashboardUuid('d-uuid-1');
		$target->setVersionNumber(2);
		$target->setSnapshotJson('{}');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->versionMapper->method('findByDashboardAndVersion')
			->willReturn($target);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(5);
		$this->versionMapper->method('insert')->willReturnArgument(0);
		$this->versionMapper->method('pruneOldVersions');
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->placementMapper->method('deleteByDashboardId');

		// Simulate a DB error on the final update (late-stage failure).
		$this->dashboardMapper->method('update')
			->willThrowException(new RuntimeException('DB connection lost'));

		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->never())->method('commit');
		$db->expects($this->once())->method('rollBack');

		$service = new DashboardVersionService(
			stores: new VersionStores(
				versionMapper: $this->versionMapper,
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				db: $db
			),
			groupManager: $this->groupManager,
			cacheFactory: $this->cacheFactory,
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->expectException(RuntimeException::class);

		$service->restoreVersion(
			dashboard:     $dashboard,
			versionNumber: 2,
			restoringUser: 'alice'
		);
	}//end testRestoreVersionRollsBackOnFailure()

	/**
	 * REQ-VERS-009: groupfolder-backed dashboard returns the soft-fail
	 * envelope from the list endpoint. Currently no Dashboard exposes
	 * `getContentBackend`, so this test stubs the entity to verify the
	 * dispatch hook exists.
	 *
	 * @return void
	 */
	public function testGroupfolderBackedDashboardReturnsSoftFail(): void {
		$dashboard = new class extends Dashboard {
			public function getContentBackend(): string {
				return 'groupfolder';
			}//end getContentBackend()
		};
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUuid('d-uuid-1');
		$dashboard->setUserId('alice');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->versionMapper->expects($this->never())
			->method('findLatestByDashboard');

		$envelope = $this->service->listVersions(
			dashboard: $dashboard,
			requestingUser: 'alice'
		);

		$this->assertFalse($envelope['modeSupported']);
		$this->assertSame([], $envelope['versions']);
	}//end testGroupfolderBackedDashboardReturnsSoftFail()

	/**
	 * The state before an update is the stored dashboard, or null for one that is gone.
	 *
	 * @return void
	 */
	public function testStateBeforeUpdateReadsTheStoredDashboard(): void {
		$stored = $this->makeDashboard();
		$this->dashboardMapper->method('find')->willReturnCallback(
			static function (int $id) use ($stored): Dashboard {
				if ($id === 7) {
					return $stored;
				}

				throw new DoesNotExistException(msg: 'gone');
			}
		);

		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$state = $this->service->stateBeforeUpdate(dashboardId: 7);
		$this->assertSame(expected: $stored, actual: $state['dashboard']);
		$this->assertSame(expected: $stored->getName(), actual: json_decode(json: $state['snapshotJson'], associative: true)['dashboard']['name']);
		$this->assertNull(actual: $this->service->stateBeforeUpdate(dashboardId: 8));
	}//end testStateBeforeUpdateReadsTheStoredDashboard()

	/**
	 * A service whose stores carry the given connection.
	 *
	 * @param IDBConnection $db The connection.
	 *
	 * @return DashboardVersionService The service.
	 */
	private function serviceWithDb(IDBConnection $db): DashboardVersionService {
		return new DashboardVersionService(
			stores: new VersionStores(
				versionMapper: $this->versionMapper,
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				db: $db
			),
			groupManager: $this->groupManager,
			cacheFactory: $this->cacheFactory,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end serviceWithDb()

	/**
	 * REQ-VERS-011: the first save of a dashboard without versions stores
	 * the state before the save, then the state after it, in one transaction.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboard-versioning/spec.md#requirement-the-first-version-keeps-the-state-before-the-change-req-vers-011
	 */
	public function testFirstSaveStoresTheStateBeforeAndAfter(): void {
		$before = $this->makeDashboard();
		$after  = $this->makeDashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$after->setName('After');
		$this->dashboardMapper->method('find')->willReturn($before);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->versionMapper->method('findLatestByDashboard')->willReturn([]);

		$max = 0;
		$this->versionMapper->method('findMaxVersionNumber')->willReturnCallback(static function () use (&$max): int {
			return $max;
		});
		$inserted = [];
		$this->versionMapper->method('insert')->willReturnCallback(
			static function (DashboardVersion $row) use (&$inserted, &$max): DashboardVersion {
				$inserted[] = $row;
				$max        = $row->getVersionNumber();
				return $row;
			}
		);

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->once())->method('commit');
		$db->expects($this->never())->method('rollBack');

		$saved = $this->serviceWithDb(db: $db)->saveWithVersion(dashboardId: 7, createdBy: 'alice', save: static fn (): Dashboard => $after);

		$this->assertSame(expected: $after, actual: $saved);
		$this->assertCount(expectedCount: 2, haystack: $inserted);
		$this->assertSame(expected: [1, 2], actual: [$inserted[0]->getVersionNumber(), $inserted[1]->getVersionNumber()]);
		$this->assertSame(expected: 'Test', actual: json_decode(json: $inserted[0]->getSnapshotJson(), associative: true)['dashboard']['name']);
		$this->assertSame(expected: 'After', actual: json_decode(json: $inserted[1]->getSnapshotJson(), associative: true)['dashboard']['name']);
		$this->assertSame(expected: ['alice', 'alice'], actual: [$inserted[0]->getCreatedBy(), $inserted[1]->getCreatedBy()]);
	}//end testFirstSaveStoresTheStateBeforeAndAfter()

	/**
	 * REQ-VERS-010: a later save stores exactly one version, even inside the
	 * old debounce window.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboard-versioning/spec.md#requirement-every-save-makes-one-version-of-the-whole-dashboard-req-vers-010
	 */
	public function testEverySaveStoresOneVersionWithoutDebounce(): void {
		$dashboard = $this->makeDashboard();
		$this->dashboardMapper->method('find')->willReturn($dashboard);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->versionMapper->method('findLatestByDashboard')->willReturn([]);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(4);
		$this->cache->method('hasKey')->willReturn(true);
		$this->versionMapper->expects($this->exactly(count: 2))->method('insert')->willReturnArgument(0);

		$db      = $this->createMock(originalClassName: IDBConnection::class);
		$service = $this->serviceWithDb(db: $db);
		$service->saveWithVersion(dashboardId: 7, createdBy: 'alice', save: static fn (): Dashboard => $dashboard);
		$service->saveWithVersion(dashboardId: 7, createdBy: 'alice', save: static fn (): Dashboard => $dashboard);
	}//end testEverySaveStoresOneVersionWithoutDebounce()

	/**
	 * publication-is-a-version: the step after the version runs with the saved
	 * dashboard and the version of the state after the save.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-dashboard-nobody-else-can-see-publishes-on-save-req-pub-002
	 */
	public function testTheStepAfterTheVersionGetsTheSavedVersion(): void {
		$dashboard = $this->makeDashboard();
		$this->dashboardMapper->method('find')->willReturn($dashboard);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->versionMapper->method('findLatestByDashboard')->willReturn([]);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(4);
		$this->versionMapper->method('insert')->willReturnArgument(0);
		$seen = [];

		$this->serviceWithDb(db: $this->createMock(originalClassName: IDBConnection::class))->saveWithVersion(
			dashboardId: 7,
			createdBy: 'alice',
			save: static fn (): Dashboard => $dashboard,
			afterVersion: static function (Dashboard $saved, DashboardVersion $version) use (&$seen): void {
				$seen = [$saved, $version->getVersionNumber()];
			}
		);

		$this->assertSame(expected: [$dashboard, 5], actual: $seen);
	}//end testTheStepAfterTheVersionGetsTheSavedVersion()

	/**
	 * REQ-VERS-010: a failed save stores no version and rolls back.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboard-versioning/spec.md#requirement-every-save-makes-one-version-of-the-whole-dashboard-req-vers-010
	 */
	public function testAFailedSaveStoresNoVersion(): void {
		$this->dashboardMapper->method('find')->willReturn($this->makeDashboard());
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->versionMapper->expects($this->never())->method('insert');

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->never())->method('commit');
		$db->expects($this->once())->method('rollBack');

		$this->expectException(exception: \RuntimeException::class);
		$this->serviceWithDb(db: $db)->saveWithVersion(
			dashboardId: 7,
			createdBy: 'alice',
			save: static function (): Dashboard {
				throw new \RuntimeException('refused');
			}
		);
	}//end testAFailedSaveStoresNoVersion()

	/**
	 * REQ-VERS-010: when the version cannot be written the save is rolled
	 * back too, so save and version stay together.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboard-versioning/spec.md#requirement-every-save-makes-one-version-of-the-whole-dashboard-req-vers-010
	 */
	public function testAFailingVersionWriteRollsTheSaveBack(): void {
		$dashboard = $this->makeDashboard();
		$this->dashboardMapper->method('find')->willReturn($dashboard);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->versionMapper->method('findLatestByDashboard')->willReturn([]);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(3);
		$this->versionMapper->method('insert')->willThrowException(new \RuntimeException('db down'));

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->never())->method('commit');
		$db->expects($this->once())->method('rollBack');

		$this->expectException(exception: \RuntimeException::class);
		$this->serviceWithDb(db: $db)->saveWithVersion(dashboardId: 7, createdBy: 'alice', save: static fn (): Dashboard => $dashboard);
	}//end testAFailingVersionWriteRollsTheSaveBack()

	/**
	 * publication-is-a-version REQ-VERSUI-003: when the newest version is the
	 * working copy no pre-restore copy is written; the restore writes one
	 * draft noted "Restored version n" and puts back the columns, look and
	 * languages the version holds.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
	 */
	public function testRestoreMakesOneDraftWithTheVersionsLook(): void {
		$dashboard = $this->makeDashboard();
		$notes     = [];
		$newest = new DashboardVersion();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$newest->setDashboardUuid('d-uuid-1');
		$newest->setVersionNumber(15);
		$newest->setSnapshotJson(json_encode(['placements' => []]));
		$target = new DashboardVersion();
		$target->setDashboardUuid('d-uuid-1');
		$target->setVersionNumber(12);
		$target->setSnapshotJson(json_encode([
			'dashboard'  => ['gridColumns' => 8, 'themeAccent' => '#123456', 'name' => 'Intranet (12)', 'uuid' => 'other'],
			'placements' => [],
		]));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->versionMapper->method('findByDashboardAndVersion')->willReturn($target);
		$this->versionMapper->method('findLatestByDashboard')->willReturn([$newest]);
		$this->versionMapper->method('findMaxVersionNumber')->willReturn(15);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->versionMapper->method('insert')->willReturnCallback(
			static function (DashboardVersion $v) use (&$notes): DashboardVersion {
				$notes[] = $v->getNote();
				return $v;
			}
		);

		$this->service->restoreVersion(dashboard: $dashboard, versionNumber: 12, restoringUser: 'alice');

		$this->assertSame(['Restored version 12'], $notes);
		$this->assertSame(8, $dashboard->getGridColumns());
		$this->assertSame('#123456', $dashboard->getThemeAccent());
		$this->assertSame('Intranet (12)', $dashboard->getName());
		$this->assertSame('d-uuid-1', $dashboard->getUuid());
	}//end testRestoreMakesOneDraftWithTheVersionsLook()

	/**
	 * publication-is-a-version REQ-VERSUI-001: the list marks the published,
	 * scheduled and draft version; older ones are history.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-the-owner-sees-the-version-history-req-versui-001
	 */
	public function testTheListNamesEachVersionsState(): void {
		$dashboard = $this->makeDashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setPublishedVersionId(14);
		$rows = [];
		foreach ([16, 15, 14, 13] as $number) {
			$row = new DashboardVersion();
			$row->setId($number);
			$row->setVersionNumber($number);
			$rows[] = $row;
		}

		$this->versionMapper->method('findLatestByDashboard')->willReturn($rows);
		$states = static fn (array $list): array => array_column($list['versions'], 'state');

		$this->assertSame(['draft', 'history', 'published', 'history'], $states($this->service->listVersions(dashboard: $dashboard, requestingUser: 'alice')));

		$dashboard->setScheduledVersionId(16);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->assertSame(['scheduled', 'history', 'published', 'history'], $states($this->service->listVersions(dashboard: $dashboard, requestingUser: 'alice')));
	}//end testTheListNamesEachVersionsState()

	/**
	 * A saved dashboard without a uuid keeps no version: the step after the
	 * version is not run, and the save still commits.
	 *
	 * @return void
	 */
	public function testASaveWithoutAUuidKeepsNoVersion(): void {
		$dashboard = $this->makeDashboard(uuid: '');
		$this->dashboardMapper->method('find')->willReturn($dashboard);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->versionMapper->expects($this->never())->method('insert');
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->once())->method('commit');
		$ran = false;

		$saved = $this->serviceWithDb(db: $db)->saveWithVersion(
			dashboardId: 7,
			createdBy: 'alice',
			save: static fn (): Dashboard => $dashboard,
			afterVersion: static function () use (&$ran): void {
				$ran = true;
			}
		);

		$this->assertSame(expected: $dashboard, actual: $saved);
		$this->assertFalse(condition: $ran);
	}//end testASaveWithoutAUuidKeepsNoVersion()
}//end class
