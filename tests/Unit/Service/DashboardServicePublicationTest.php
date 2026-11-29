<?php

/**
 * DashboardService Publication-State Test
 *
 * Covers the publication-state workflow added by the
 * `dashboard-draft-published` change (REQ-DASH-031..037):
 *   - publish() flips status, stamps publishedAt on first publish, is
 *     idempotent on subsequent calls.
 *   - unpublish() returns the dashboard to draft while preserving
 *     publishedAt.
 *   - schedule() validates that publishAt parses and is strictly in
 *     the future.
 *   - Owner-or-admin guard: non-owner non-admin callers receive the
 *     canonical 403 sentinel.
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

use OCA\LaunchPad\Service\DashboardOutlets;
use OCA\LaunchPad\Service\DashboardPlatform;
use OCA\LaunchPad\Service\DashboardStructure;
use OCA\LaunchPad\Service\DashboardBuilders;
use OCA\LaunchPad\Service\DashboardStores;
use Exception;
use InvalidArgumentException;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardFactory;
use OCA\LaunchPad\Service\DashboardResolver;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\PersonalLayerService;
use OCA\LaunchPad\Service\TemplateService;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for the publish / unpublish / schedule workflow.
 */
class DashboardServicePublicationTest extends TestCase {

	/**
	 * Dashboard mapper mock.
	 *
	 * @var DashboardMapper&MockObject
	 */
	private $dashboardMapper;

	/**
	 * Group manager mock — used by the owner-or-admin guard.
	 *
	 * @var IGroupManager&MockObject
	 */
	private $groupManager;

	/**
	 * Service under test.
	 *
	 * @var DashboardService
	 */
	private DashboardService $service;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$settingMapper = $this->createMock(AdminSettingMapper::class);
		$templateService = $this->createMock(TemplateService::class);
		$dashboardFactory = $this->createMock(DashboardFactory::class);
		$dashResolver = $this->createMock(DashboardResolver::class);
		$treeService = $this->createMock(DashboardTreeService::class);
		$adminTemplateService = $this->createMock(AdminTemplateService::class);
		$db = $this->createMock(IDBConnection::class);
		$config = $this->createMock(IConfig::class);
		$l10nFactory = $this->createMock(IFactory::class);
		$logger = $this->createMock(LoggerInterface::class);

		$this->service = new DashboardService(
			stores: new DashboardStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $placementMapper,
				settingMapper: $settingMapper
			),
			builders: new DashboardBuilders(
				templateService: $templateService,
				dashboardFactory: $dashboardFactory,
				dashResolver: $dashResolver,
				adminTemplateService: $adminTemplateService
			),
			structure: new DashboardStructure(
				treeService: $treeService,
				personalLayers: $this->createMock(PersonalLayerService::class),
				footerService: $this->createMock(\OCA\LaunchPad\Service\FooterService::class)
			),
			platform: new DashboardPlatform(
				groupManager: $this->groupManager,
				db: $db,
				config: $config,
				l10nFactory: $l10nFactory
			),
			outlets: new DashboardOutlets(
				logger: $logger
			)
		);
	}//end setUp()

	/**
	 * Build a fresh dashboard fixture in draft state owned by `$userId`.
	 *
	 * @param string $userId The owning user.
	 * @param string $uuid The UUID to assign.
	 *
	 * @return Dashboard The fixture entity.
	 */
	private function makeDraftDashboard(
		string $userId,
		string $uuid = 'd-uuid-1',
	): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid($uuid);
		$dashboard->setUserId($userId);
		$dashboard->setName('Test');
		$dashboard->setPublicationStatus(Dashboard::STATUS_DRAFT);

		return $dashboard;
	}//end makeDraftDashboard()

	/**
	 * REQ-DASH-032: publish() MUST flip status to published and stamp
	 * publishedAt the first time.
	 *
	 * @return void
	 */
	public function testPublishFlipsStatusAndStampsPublishedAt(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');

		$this->dashboardMapper->expects($this->once())
			->method('findByUuid')
			->with(uuid: 'd-uuid-1')
			->willReturn($dashboard);

		$this->dashboardMapper->expects($this->once())
			->method('update')
			->willReturnArgument(0);

		$result = $this->service->publishDashboard(uuid: 'd-uuid-1', userId: 'alice');

		$this->assertSame(
			Dashboard::STATUS_PUBLISHED,
			$result->getPublicationStatus()
		);
		$this->assertNotNull($result->getPublishedAt());
		$this->assertNull($result->getPublishAt());
	}//end testPublishFlipsStatusAndStampsPublishedAt()

	/**
	 * REQ-DASH-032: republishing an already-published dashboard MUST
	 * leave publishedAt unchanged (idempotent).
	 *
	 * @return void
	 */
	public function testPublishIsIdempotent(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$dashboard->setPublicationStatus(Dashboard::STATUS_PUBLISHED);
		$dashboard->setPublishedAt('2026-03-20 14:30:00');

		$this->dashboardMapper->expects($this->once())
			->method('findByUuid')
			->willReturn($dashboard);
		$this->dashboardMapper->expects($this->never())
			->method('update');

		$result = $this->service->publishDashboard(uuid: 'd-uuid-1', userId: 'alice');

		$this->assertSame('2026-03-20 14:30:00', $result->getPublishedAt());
	}//end testPublishIsIdempotent()

	/**
	 * REQ-DASH-032: non-owner non-admin caller MUST be rejected with the
	 * canonical sentinel error.
	 *
	 * @return void
	 */
	public function testPublishForbiddenForNonOwnerNonAdmin(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');

		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->groupManager->method('isAdmin')->willReturn(false);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage(
			DashboardService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN
		);

		$this->service->publishDashboard(uuid: 'd-uuid-1', userId: 'bob');
	}//end testPublishForbiddenForNonOwnerNonAdmin()

	/**
	 * REQ-DASH-032: a Nextcloud admin MUST be allowed to publish a
	 * dashboard owned by another user.
	 *
	 * @return void
	 */
	public function testPublishAllowedForAdmin(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');

		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->dashboardMapper->method('update')->willReturnArgument(0);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$result = $this->service->publishDashboard(
			uuid: 'd-uuid-1',
			userId: 'root'
		);

		$this->assertSame(
			Dashboard::STATUS_PUBLISHED,
			$result->getPublicationStatus()
		);
	}//end testPublishAllowedForAdmin()

	/**
	 * REQ-DASH-033: unpublish MUST preserve publishedAt while flipping
	 * status back to draft.
	 *
	 * @return void
	 */
	public function testUnpublishPreservesPublishedAt(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$dashboard->setPublicationStatus(Dashboard::STATUS_PUBLISHED);
		$dashboard->setPublishedAt('2026-03-20 14:30:00');

		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->dashboardMapper->expects($this->once())
			->method('update')
			->willReturnArgument(0);

		$result = $this->service->unpublish(
			uuid: 'd-uuid-1',
			userId: 'alice'
		);

		$this->assertSame(
			Dashboard::STATUS_DRAFT,
			$result->getPublicationStatus()
		);
		$this->assertSame('2026-03-20 14:30:00', $result->getPublishedAt());
		$this->assertNull($result->getPublishAt());
	}//end testUnpublishPreservesPublishedAt()

	/**
	 * REQ-DASH-033: unpublish on an already-draft dashboard is a no-op
	 * round-trip; no DB write fires.
	 *
	 * @return void
	 */
	public function testUnpublishIsIdempotent(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');

		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->dashboardMapper->expects($this->never())->method('update');

		$result = $this->service->unpublish(
			uuid: 'd-uuid-1',
			userId: 'alice'
		);

		$this->assertSame(
			Dashboard::STATUS_DRAFT,
			$result->getPublicationStatus()
		);
	}//end testUnpublishIsIdempotent()

	/**
	 * REQ-DASH-034: schedule MUST set status, normalise publishAt to
	 * the storage format, and reject past dates.
	 *
	 * @return void
	 */
	public function testScheduleAcceptsFutureDate(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');

		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->dashboardMapper->method('update')->willReturnArgument(0);

		$future = (new \DateTime('+1 day'))->format('c');
		$result = $this->service->schedule(
			uuid: 'd-uuid-1',
			publishAt: $future,
			userId: 'alice'
		);

		$this->assertSame(
			Dashboard::STATUS_SCHEDULED,
			$result->getPublicationStatus()
		);
		$this->assertNotNull($result->getPublishAt());
		// Format normalised to Y-m-d H:i:s.
		$this->assertMatchesRegularExpression(
			'/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
			$result->getPublishAt()
		);
	}//end testScheduleAcceptsFutureDate()

	/**
	 * REQ-DASH-034: scheduling with a past date MUST raise the canonical
	 * InvalidArgumentException with the i18n-translatable message.
	 *
	 * @return void
	 */
	public function testScheduleRejectsPastDate(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(
			DashboardService::ERR_SCHEDULE_PAST_DATE
		);

		$past = (new \DateTime('-1 day'))->format('c');
		$this->service->schedule(
			uuid: 'd-uuid-1',
			publishAt: $past,
			userId: 'alice'
		);
	}//end testScheduleRejectsPastDate()

	/**
	 * REQ-DASH-034: scheduling with an empty / unparseable publishAt
	 * MUST raise the same canonical exception as a past date.
	 *
	 * @return void
	 */
	public function testScheduleRejectsEmptyPublishAt(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(
			DashboardService::ERR_SCHEDULE_PAST_DATE
		);

		$this->service->schedule(
			uuid: 'd-uuid-1',
			publishAt: '',
			userId: 'alice'
		);
	}//end testScheduleRejectsEmptyPublishAt()

	/**
	 * sharing-dashboard-schedule-screen REQ-SCHEDUI-002: a take-down time
	 * is stored with the go-live time.
	 *
	 * @return void
	 */
	public function testScheduleTakesATakeDownTime(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->dashboardMapper->method('update')->willReturnArgument(0);

		$result = $this->service->schedule(
			uuid: 'd-uuid-1',
			publishAt: (new \DateTime('+1 day'))->format('c'),
			userId: 'alice',
			unpublishAt: (new \DateTime('+3 days'))->format('c')
		);

		$this->assertSame(Dashboard::STATUS_SCHEDULED, $result->getPublicationStatus());
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string)$result->getUnpublishAt());
	}//end testScheduleTakesATakeDownTime()

	/**
	 * A take-down before the go-live is refused.
	 *
	 * @return void
	 */
	public function testTakeDownBeforeGoLiveIsRefused(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(DashboardService::ERR_UNPUBLISH_BEFORE_PUBLISH);

		$this->service->schedule(
			uuid: 'd-uuid-1',
			publishAt: (new \DateTime('+3 days'))->format('c'),
			userId: 'alice',
			unpublishAt: (new \DateTime('+1 day'))->format('c')
		);
	}//end testTakeDownBeforeGoLiveIsRefused()

	/**
	 * A take-down at the go-live moment is refused too, and schedule() is owner-gated.
	 *
	 * @return void
	 */
	public function testTakeDownAtGoLiveIsRefusedAndScheduleIsOwnerGated(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->dashboardMapper->expects($this->never())->method('update');
		$at = (new \DateTime('+2 days'))->format('c');

		try {
			$this->service->schedule(uuid: 'd-uuid-1', publishAt: $at, userId: 'alice', unpublishAt: $at);
			$this->fail('equal times accepted');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(DashboardService::ERR_UNPUBLISH_BEFORE_PUBLISH, $e->getMessage());
		}

		try {
			$this->service->schedule(uuid: 'd-uuid-1', publishAt: null, userId: 'alice', unpublishAt: '  ');
			$this->fail('no times accepted');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(DashboardService::ERR_SCHEDULE_PAST_DATE, $e->getMessage());
		}

		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->expectException(Exception::class);
		$this->expectExceptionMessage(DashboardService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN);
		$this->service->schedule(uuid: 'd-uuid-1', publishAt: $at, userId: 'mallory');
	}//end testTakeDownAtGoLiveIsRefusedAndScheduleIsOwnerGated()

	/**
	 * A take-down time alone keeps a published dashboard published until then.
	 *
	 * @return void
	 */
	public function testTakeDownAloneKeepsItPublished(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$dashboard->setPublicationStatus(Dashboard::STATUS_PUBLISHED);
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->dashboardMapper->method('update')->willReturnArgument(0);

		$result = $this->service->schedule(
			uuid: 'd-uuid-1',
			publishAt: null,
			userId: 'alice',
			unpublishAt: (new \DateTime('+1 day'))->format('c')
		);

		$this->assertSame(Dashboard::STATUS_PUBLISHED, $result->getPublicationStatus());
		$this->assertNotNull($result->getUnpublishAt());
	}//end testTakeDownAloneKeepsItPublished()

	/**
	 * REQ-SCHEDUI-002: once the take-down time has passed, a colleague no
	 * longer sees the dashboard; the owner still does.
	 *
	 * @return void
	 */
	public function testAPassedTakeDownHidesTheDashboardFromColleagues(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$dashboard->setId(9);
		$dashboard->setPublicationStatus(Dashboard::STATUS_PUBLISHED);
		$dashboard->setUnpublishAt((new \DateTime('-1 hour'))->format('Y-m-d H:i:s'));
		$this->dashboardMapper->method('findVisibleToUser')->willReturn(
			[['dashboard' => $dashboard, 'source' => 'group']]
		);

		$this->assertSame([], $this->service->getVisibleToUser(userId: 'bob'));
		$this->assertCount(1, $this->service->getVisibleToUser(userId: 'alice'));
	}//end testAPassedTakeDownHidesTheDashboardFromColleagues()
	/**
	 * Publishing now overrides a take-down time that already passed, even
	 * when the stored status is still published (the take-down is computed
	 * at read time); unpublishing drops the take-down time (REQ-SCHEDUI-002).
	 *
	 * @return void
	 */
	public function testPublishAndUnpublishClearAPassedTakeDownTime(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$dashboard->setPublicationStatus(Dashboard::STATUS_PUBLISHED);
		$dashboard->setUnpublishAt((new \DateTime('-1 hour'))->format('Y-m-d H:i:s'));
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->dashboardMapper->expects($this->exactly(2))->method('update')->willReturnArgument(0);

		$result = $this->service->publishDashboard(uuid: 'd-uuid-1', userId: 'alice');
		$this->assertNull($result->getUnpublishAt());
		$this->assertSame(Dashboard::STATUS_PUBLISHED, $result->getPublicationStatus());

		$dashboard->setUnpublishAt((new \DateTime('+1 hour'))->format('Y-m-d H:i:s'));
		$result = $this->service->unpublish(uuid: 'd-uuid-1', userId: 'alice');
		$this->assertNull($result->getUnpublishAt());
	}//end testPublishAndUnpublishClearAPassedTakeDownTime()

	/**
	 * publication-is-a-version: with the publication service wired, publish,
	 * take offline, schedule and cancel move the version pointers through it,
	 * after the owner-or-admin check, and a scheduled version that went live
	 * counts as materialised.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function testThePublicationServiceMovesThePointers(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->dashboardMapper->method('findDueScheduled')->willReturn([]);
		$publication = $this->createMock(\OCA\LaunchPad\Service\DashboardPublicationService::class);
		$publication->expects($this->once())->method('publish')
			->with(dashboard: $dashboard, userId: 'alice', unpublishAt: null)->willReturn($dashboard);
		$publication->expects($this->once())->method('unpublish')->with(dashboard: $dashboard)->willReturn($dashboard);
		$publication->expects($this->once())->method('schedule')
			->with(dashboard: $dashboard, userId: 'alice', publishAt: '2099-10-12 06:00:00', unpublishAt: null)
			->willReturn($dashboard);
		$publication->expects($this->once())->method('cancelSchedule')->with(dashboard: $dashboard)->willReturn($dashboard);
		$publication->method('materialiseDue')->willReturn([$dashboard]);
		$this->dashboardMapper->expects($this->never())->method('update');

		$service = $this->serviceWith(publication: $publication);
		$service->publishDashboard(uuid: 'd-uuid-1', userId: 'alice');
		$service->unpublish(uuid: 'd-uuid-1', userId: 'alice');
		$service->schedule(uuid: 'd-uuid-1', publishAt: '2099-10-12 06:00:00', userId: 'alice');
		$service->cancelSchedule(uuid: 'd-uuid-1', userId: 'alice');
		$this->assertSame(expected: 1, actual: $service->materialiseScheduledDashboards());

		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->expectException(\Exception::class);
		$service->cancelSchedule(uuid: 'd-uuid-1', userId: 'mallory');
	}//end testThePublicationServiceMovesThePointers()

	/**
	 * Without the publication service, Cancel schedule turns a scheduled dashboard back into a draft.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-publishing-can-be-scheduled-on-the-draft-req-pub-004
	 */
	public function testCancellingWithoutThePublicationService(): void {
		$dashboard = $this->makeDraftDashboard(userId: 'alice');
		$dashboard->setPublicationStatus(Dashboard::STATUS_SCHEDULED);
		$dashboard->setPublishAt('2099-10-12 06:00:00');
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->dashboardMapper->method('update')->willReturnArgument(0);

		$saved = $this->service->cancelSchedule(uuid: 'd-uuid-1', userId: 'alice');

		$this->assertSame(expected: Dashboard::STATUS_DRAFT, actual: $saved->getPublicationStatus());
		$this->assertNull(actual: $saved->getPublishAt());
	}//end testCancellingWithoutThePublicationService()

	/**
	 * The service under test with a publication service wired.
	 *
	 * @param \OCA\LaunchPad\Service\DashboardPublicationService $publication The publication double.
	 *
	 * @return DashboardService
	 */
	private function serviceWith(\OCA\LaunchPad\Service\DashboardPublicationService $publication): DashboardService {
		$reflection = new \ReflectionClass(objectOrClass: $this->service);
		$part = fn (string $name) => $reflection->getProperty(name: $name)->getValue(object: $this->service);

		return new DashboardService(
			stores: $part('stores'),
			builders: $part('builders'),
			structure: $part('structure'),
			platform: $part('platform'),
			outlets: new DashboardOutlets(
				logger: $this->createMock(LoggerInterface::class),
				publication: $publication
			)
		);
	}//end serviceWith()
}//end class
