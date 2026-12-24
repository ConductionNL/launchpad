<?php

/**
 * TemplateResyncServiceTest
 *
 * Unit tests for the `admin-template-resync` capability
 * (REQ-RESYNC-001..005). Covers:
 *   - Dry-run reports the plan and mutates nothing.
 *   - `merge` reconciles template-origin placements while preserving
 *     user-added ones; `overwrite` replaces the whole layout.
 *   - Compulsory widgets are reconciled (restored + position/flags
 *     aligned) under BOTH strategies.
 *   - Idempotency — re-applying an unchanged template is a no-op.
 *   - The audit record is written exactly once per real run.
 *   - Affected users are notified.
 *   - Invalid strategy / non-template dashboard are rejected.
 *   - Large target groups enqueue the async job instead of applying
 *     inline.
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

use OCA\LaunchPad\Service\ResyncStores;
use InvalidArgumentException;
use OCA\LaunchPad\Activity\ActivityPublisher;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Service\DashboardPublicationService;
use OCA\LaunchPad\Service\PersonalLayerService;
use OCA\LaunchPad\Service\ResyncFollowUps;
use OCA\LaunchPad\Service\TemplateResyncRequest;
use OCA\LaunchPad\Service\TemplateResyncService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\BackgroundJob\IJobList;
use OCP\IDBConnection;
use OCP\IL10N;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for {@see TemplateResyncService}.
 */
class TemplateResyncServiceTest extends TestCase {
	/** @var DashboardMapper&MockObject */
	private $dashboardMapper;

	/** @var WidgetPlacementMapper&MockObject */
	private $placementMapper;

	/** @var IDBConnection&MockObject */
	private $db;

	/** @var ActivityPublisher&MockObject */
	private $activityPublisher;

	/**
	 * Audit rows whose checks ran.
	 *
	 * @var int
	 */
	private int $audited = 0;

	/** @var INotificationManager&MockObject */
	private $notificationManager;

	/** @var IJobList&MockObject */
	private $jobList;

	/** @var LoggerInterface&MockObject */
	private $logger;

	/** @var PersonalLayerService&MockObject */
	private $personalLayers;

	private TemplateResyncService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->activityPublisher = $this->createMock(ActivityPublisher::class);
		$this->notificationManager = $this->createMock(INotificationManager::class);
		$this->jobList = $this->createMock(IJobList::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->personalLayers = $this->createMock(PersonalLayerService::class);

		$this->service = new TemplateResyncService(
			stores: new ResyncStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				db: $this->db,
				jobList: $this->jobList
			),
			activityPublisher: $this->activityPublisher,
			notificationManager: $this->notificationManager,
			logger: $this->logger,
			followUps: new ResyncFollowUps(personalLayers: $this->personalLayers, l10n: $this->englishL10n())
		);
	}

	// ---------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------

	private function makeTemplate(int $id = 1): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setUuid('template-uuid-' . $id);
		$dashboard->setName('Marketing Dashboard');
		$dashboard->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$dashboard->setUserId(null);

		return $dashboard;
	}

	private function makeUserDashboard(int $id = 5): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setUuid('user-dashboard-uuid-' . $id);
		$dashboard->setName('My Dashboard');
		$dashboard->setType(Dashboard::TYPE_USER);
		$dashboard->setUserId('alice');

		return $dashboard;
	}

	private function makeCopy(int $id, string $userId): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setUuid('copy-uuid-' . $id);
		$dashboard->setName('Marketing Dashboard');
		$dashboard->setType(Dashboard::TYPE_USER);
		$dashboard->setUserId($userId);
		$dashboard->setBasedOnTemplate(1);

		return $dashboard;
	}

	private function makePlacement(
		int $id,
		int $dashboardId,
		string $widgetId = 'w1',
		int $gridX = 0,
		int $isCompulsory = 0,
		?int $templatePlacementId = null,
	): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setDashboardId($dashboardId);
		$placement->setWidgetId($widgetId);
		$placement->setGridX($gridX);
		$placement->setGridY(0);
		$placement->setGridWidth(4);
		$placement->setGridHeight(4);
		$placement->setIsCompulsory($isCompulsory);
		$placement->setIsVisible(1);
		$placement->setShowTitle(1);
		$placement->setSortOrder(0);
		$placement->setRequiresAcknowledgement(0);
		$placement->setReacknowledgeOnChange(0);
		$placement->setAcknowledgementContentVersion(1);
		$placement->setTemplatePlacementId($templatePlacementId);

		return $placement;
	}

	// ---------------------------------------------------------------
	// Validation
	// ---------------------------------------------------------------

	public function testInvalidStrategyIsRejected(): void {
		$this->dashboardMapper->method('find')->willReturn($this->makeTemplate());

		$this->expectException(InvalidArgumentException::class);
		$this->service->resync(
			request: new TemplateResyncRequest(templateId: 1, strategy: 'replace-all'),
			dryRun: true,
			actingAdminId: 'admin1'
		);
	}

	public function testNonTemplateDashboardIsRejected(): void {
		$this->dashboardMapper->method('find')->willReturn($this->makeUserDashboard());

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Not an admin template');
		$this->service->resync(
			request: new TemplateResyncRequest(templateId: 5, strategy: TemplateResyncService::STRATEGY_OVERWRITE),
			dryRun: true,
			actingAdminId: 'admin1'
		);
	}

	public function testUnknownTemplateIdIsRejected(): void {
		$this->dashboardMapper->method('find')
			->willThrowException(new DoesNotExistException(msg: 'not found'));

		$this->expectException(InvalidArgumentException::class);
		$this->service->resync(
			request: new TemplateResyncRequest(templateId: 999, strategy: TemplateResyncService::STRATEGY_OVERWRITE),
			dryRun: true,
			actingAdminId: 'admin1'
		);
	}

	// ---------------------------------------------------------------
	// Dry-run — reports without mutating (REQ-RESYNC-002)
	// ---------------------------------------------------------------

	public function testDryRunReportsAffectedCopiesWithoutMutating(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);

		// Template now has 2 placements; the announcements one is new.
		$templatePlacements = [
			$this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links'),
			$this->makePlacement(id: 11, dashboardId: 1, widgetId: 'announcements'),
		];

		$copyA = $this->makeCopy(id: 100, userId: 'alice');
		$copyB = $this->makeCopy(id: 101, userId: 'bob');

		$this->dashboardMapper->method('findByBasedOnTemplate')
			->willReturn([$copyA, $copyB]);

		// alice's copy still has only the original "links" placement,
		// cloned from template placement 10.
		$aliceCopyPlacements = [
			$this->makePlacement(id: 200, dashboardId: 100, widgetId: 'links', templatePlacementId: 10),
		];
		// bob's copy also has "links" plus a personal "notes" widget.
		$bobCopyPlacements = [
			$this->makePlacement(id: 201, dashboardId: 101, widgetId: 'links', templatePlacementId: 10),
			$this->makePlacement(id: 202, dashboardId: 101, widgetId: 'notes', templatePlacementId: null),
		];

		$this->placementMapper->method('findByDashboardId')
			->willReturnMap([
				[1, $templatePlacements],
				[100, $aliceCopyPlacements],
				[101, $bobCopyPlacements],
			]);

		$this->placementMapper->expects($this->never())->method('insert');
		$this->placementMapper->expects($this->never())->method('update');
		$this->placementMapper->expects($this->never())->method('delete');
		$this->activityPublisher->expects($this->never())->method('publish');
		$this->notificationManager->expects($this->never())->method('notify');

		$result = $this->service->resync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE),
			dryRun: true,
			actingAdminId: 'admin1'
		);

		$this->assertTrue($result['dryRun']);
		$this->assertFalse($result['async']);
		$this->assertSame(2, $result['totalCopies']);
		// Both copies are missing the new "announcements" placement.
		$this->assertSame(2, $result['affectedCount']);
		// No copy holds the new template placement, so the rollout summary lists it as gained.
		$this->assertCount(1, $result['gained']);
		$this->assertSame([], $result['lost']);

		$aliceReport = $this->findCopyReport($result['copies'], 100);
		$this->assertSame(1, $aliceReport['toAdd']);
		$this->assertSame(0, $aliceReport['toUpdate']);
		$this->assertSame(0, $aliceReport['toRemove']);
		$this->assertSame(1, $aliceReport['toPreserve']);

		$bobReport = $this->findCopyReport($result['copies'], 101);
		$this->assertSame(1, $bobReport['toAdd']);
		$this->assertSame(0, $bobReport['toRemove']);
		// bob's personal "notes" widget is preserved under merge.
		$this->assertSame(2, $bobReport['toPreserve']);
	}

	public function testDryRunOnUpToDateTemplateReportsNoChanges(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);

		$templatePlacement = $this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links');
		$copy = $this->makeCopy(id: 100, userId: 'alice');
		$copyPlacement = $this->makePlacement(id: 200, dashboardId: 100, widgetId: 'links', templatePlacementId: 10);

		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);
		$this->placementMapper->method('findByDashboardId')
			->willReturnMap([
				[1, [$templatePlacement]],
				[100, [$copyPlacement]],
			]);

		$result = $this->service->resync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_OVERWRITE),
			dryRun: true,
			actingAdminId: 'admin1'
		);

		$this->assertSame(0, $result['affectedCount']);
		$report = $this->findCopyReport($result['copies'], 100);
		$this->assertSame(0, $report['toAdd']);
		$this->assertSame(0, $report['toUpdate']);
		$this->assertSame(0, $report['toRemove']);
		$this->assertSame(1, $report['toPreserve']);
	}

	// ---------------------------------------------------------------
	// Merge preserves user-added widgets (REQ-RESYNC-003)
	// ---------------------------------------------------------------

	public function testMergeKeepsUserAddedWidgetsWhileApplyingTemplateChanges(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);

		// Template: "links" moved to gridX=4, new "announcements" added.
		$templatePlacements = [
			$this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links', gridX: 4),
			$this->makePlacement(id: 11, dashboardId: 1, widgetId: 'announcements'),
		];

		foreach ($templatePlacements as $templatePlacement) {
			$templatePlacement->setTileTitle('Tile ' . $templatePlacement->getId());
			$templatePlacement->setAnnouncementKey('key-' . $templatePlacement->getId());
			$templatePlacement->setAcknowledgementPrompt('Please read ' . $templatePlacement->getId());
		}

		$copy = $this->makeCopy(id: 100, userId: 'alice');
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);

		$linksCopy = $this->makePlacement(id: 200, dashboardId: 100, widgetId: 'links', gridX: 0, templatePlacementId: 10);
		$notesCopy = $this->makePlacement(id: 201, dashboardId: 100, widgetId: 'notes', templatePlacementId: null);

		$this->placementMapper->method('findByDashboardId')
			->willReturnMap([
				[1, $templatePlacements],
				[100, [$linksCopy, $notesCopy]],
			]);

		$this->placementMapper->expects($this->once())
			->method('insert')
			->with($this->callback(function (WidgetPlacement $p) {
				return $p->getWidgetId() === 'announcements'
					&& $p->getDashboardId() === 100
					&& $p->getTemplatePlacementId() === 11
					&& $p->getTileTitle() === 'Tile 11'
					&& $p->getAnnouncementKey() === 'key-11'
					&& $p->getAcknowledgementPrompt() === 'Please read 11';
			}));

		$this->placementMapper->expects($this->once())
			->method('update')
			->with($this->callback(function (WidgetPlacement $p) {
				return $p->getId() === 200 && $p->getGridX() === 4
					&& $p->getTileTitle() === 'Tile 10'
					&& $p->getAnnouncementKey() === 'key-10'
					&& $p->getAcknowledgementPrompt() === 'Please read 10';
			}));

		// The user-added "notes" widget must never be deleted under merge.
		$this->placementMapper->expects($this->never())->method('delete');

		$result = $this->service->applyResync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE),
			actingAdminId: 'admin1'
		);

		$this->assertSame(1, $result['affectedCount']);
	}

	// ---------------------------------------------------------------
	// Overwrite replaces the layout (REQ-RESYNC-003)
	// ---------------------------------------------------------------

	public function testOverwriteReplacesTheLayout(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);

		$templatePlacements = [
			$this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links'),
		];

		$copy = $this->makeCopy(id: 101, userId: 'bob');
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);

		$linksCopy = $this->makePlacement(id: 300, dashboardId: 101, widgetId: 'links', gridX: 6, templatePlacementId: 10);
		$userAdded = $this->makePlacement(id: 301, dashboardId: 101, widgetId: 'personal-widget', templatePlacementId: null);

		$this->placementMapper->method('findByDashboardId')
			->willReturnMap([
				[1, $templatePlacements],
				[101, [$linksCopy, $userAdded]],
			]);

		// "links" repositioned back to template's gridX=0.
		$this->placementMapper->expects($this->once())
			->method('update')
			->with($this->callback(fn (WidgetPlacement $p) => $p->getId() === 300 && $p->getGridX() === 0));

		// bob's personally-added widget MUST be removed under overwrite.
		$this->placementMapper->expects($this->once())
			->method('delete')
			->with($this->callback(fn (WidgetPlacement $p) => $p->getId() === 301));

		// The removal sweeps the personal layers on the copy (REQ-DWMS-001, task 1.5).
		$this->personalLayers->expects($this->once())
			->method('pruneDashboard')
			->with(101, [300, 301]);

		$result = $this->service->applyResync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_OVERWRITE),
			actingAdminId: 'admin1'
		);

		$this->assertSame(1, $result['affectedCount']);
	}

	// ---------------------------------------------------------------
	// Compulsory widgets reconciled under both strategies (REQ-RESYNC-004)
	// ---------------------------------------------------------------

	#[DataProvider('strategyProvider')]
	public function testCompulsoryWidgetRestoredUnderBothStrategies(string $strategy): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);

		$compulsoryTemplatePlacement = $this->makePlacement(
			id: 10,
			dashboardId: 1,
			widgetId: 'company-news',
			isCompulsory: 1
		);

		$copy = $this->makeCopy(id: 102, userId: 'carol');
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);

		// Carol's copy is missing the compulsory widget entirely.
		$this->placementMapper->method('findByDashboardId')
			->willReturnMap([
				[1, [$compulsoryTemplatePlacement]],
				[102, []],
			]);

		$this->placementMapper->expects($this->once())
			->method('insert')
			->with($this->callback(function (WidgetPlacement $p) {
				return $p->getWidgetId() === 'company-news'
					&& $p->getIsCompulsory() === 1
					&& $p->getTemplatePlacementId() === 10;
			}));

		$result = $this->service->applyResync(
			request: new TemplateResyncRequest(templateId: 1, strategy: $strategy),
			actingAdminId: 'admin1'
		);

		$this->assertSame(1, $result['affectedCount']);
	}

	#[DataProvider('strategyProvider')]
	public function testCompulsoryWidgetPositionAlignedUnderBothStrategies(string $strategy): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);

		$compulsoryTemplatePlacement = $this->makePlacement(
			id: 10,
			dashboardId: 1,
			widgetId: 'company-news',
			gridX: 8,
			isCompulsory: 1
		);

		$copy = $this->makeCopy(id: 103, userId: 'dave');
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);

		// Dave's copy has the compulsory widget at the old position.
		$staleCopyPlacement = $this->makePlacement(
			id: 400,
			dashboardId: 103,
			widgetId: 'company-news',
			gridX: 0,
			isCompulsory: 1,
			templatePlacementId: 10
		);

		$this->placementMapper->method('findByDashboardId')
			->willReturnMap([
				[1, [$compulsoryTemplatePlacement]],
				[103, [$staleCopyPlacement]],
			]);

		$this->placementMapper->expects($this->once())
			->method('update')
			->with($this->callback(fn (WidgetPlacement $p) => $p->getId() === 400 && $p->getGridX() === 8));

		$this->service->applyResync(
			request: new TemplateResyncRequest(templateId: 1, strategy: $strategy),
			actingAdminId: 'admin1'
		);
	}

	public static function strategyProvider(): array {
		return [
			'overwrite' => [TemplateResyncService::STRATEGY_OVERWRITE],
			'merge' => [TemplateResyncService::STRATEGY_MERGE],
		];
	}

	// ---------------------------------------------------------------
	// Idempotency, audit, notification (REQ-RESYNC-005)
	// ---------------------------------------------------------------

	public function testAReSyncThatRemovesNothingLeavesTheLayersAlone(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);
		$copy = $this->makeCopy(id: 101, userId: 'bob');
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);
		$linksCopy = $this->makePlacement(id: 300, dashboardId: 101, widgetId: 'links', gridX: 6, templatePlacementId: 10);
		$this->placementMapper->method('findByDashboardId')->willReturnMap([
			[1, [$this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links')]],
			[101, [$linksCopy]],
		]);

		$this->personalLayers->expects($this->never())->method('pruneDashboard');

		$result = $this->service->applyResync(request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_OVERWRITE), actingAdminId: 'admin1');

		$this->assertSame(1, $result['affectedCount']);
	}

	public function testAFailedLayerSweepIsLoggedAndTheReSyncStillCounts(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);
		$copy = $this->makeCopy(id: 101, userId: 'bob');
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);
		$this->placementMapper->method('findByDashboardId')->willReturnMap([
			[1, []],
			[101, [$this->makePlacement(id: 301, dashboardId: 101, widgetId: 'personal-widget', templatePlacementId: null)]],
		]);
		$this->personalLayers->method('pruneDashboard')->willThrowException(new \RuntimeException('db gone'));

		$this->logger->expects($this->once())
			->method('warning')
			->with('launchpad.template_resync.layer_prune_failed', $this->callback(static fn (array $context): bool => $context['dashboardId'] === 101));

		$result = $this->service->applyResync(request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_OVERWRITE), actingAdminId: 'admin1');

		$this->assertSame(1, $result['affectedCount']);
	}

	// ---------------------------------------------------------------
	// The version a re-synced copy gets (REQ-VERSUI-005)
	// ---------------------------------------------------------------

	/**
	 * Translations that keep the English source strings.
	 *
	 * @return IL10N The translations.
	 */
	private function englishL10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters)
		);

		return $l10n;
	}

	/**
	 * A service that writes versions through the given version service and translations.
	 *
	 * @param DashboardVersionService $versions The version service.
	 * @param IL10N|null              $l10n     The translations, or null for English.
	 *
	 * @return TemplateResyncService The service.
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-a-template-update-is-noted-as-such-req-versui-005
	 */
	private function serviceWithVersions(DashboardVersionService $versions, ?IL10N $l10n=null, ?DashboardPublicationService $publication=null): TemplateResyncService {
		return new TemplateResyncService(
			stores: new ResyncStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				db: $this->db,
				jobList: $this->jobList
			),
			activityPublisher: $this->activityPublisher,
			notificationManager: $this->notificationManager,
			logger: $this->logger,
			followUps: new ResyncFollowUps(
				personalLayers: $this->personalLayers,
				l10n: ($l10n ?? $this->englishL10n()),
				versions: $versions,
				publication: $publication
			)
		);
	}

	/**
	 * Wire one template (id 1) with one placement and one copy (id 100) without it.
	 *
	 * @param string $templateName The template's name.
	 *
	 * @return Dashboard The copy.
	 */
	private function oneChangedCopy(string $templateName='Marketing Dashboard'): Dashboard {
		$template = $this->makeTemplate();
		$template->setName($templateName);
		$this->dashboardMapper->method('find')->willReturn($template);
		$copy = $this->makeCopy(id: 100, userId: 'erin');
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);
		$this->placementMapper->method('findByDashboardId')->willReturnMap([
			[1, [$this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links')]],
			[100, []],
		]);

		return $copy;
	}

	/**
	 * Run a merge resync of template 1.
	 *
	 * @param TemplateResyncService $service The service.
	 *
	 * @return array<string, mixed> The applied report.
	 */
	private function mergeTemplateOne(TemplateResyncService $service): array {
		return $service->applyResync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE),
			actingAdminId: 'admin1'
		);
	}

	/**
	 * A changed copy gets a version by "Template {name}" with the note "Updated from the template".
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-a-template-update-is-noted-as-such-req-versui-005
	 */
	public function testAReSyncedCopyGetsAVersionByTheTemplate(): void {
		$copy     = $this->oneChangedCopy();
		$versions = $this->createMock(originalClassName: DashboardVersionService::class);
		$versions->expects($this->once())->method('captureSnapshot')->with(
			$copy,
			'Template Marketing Dashboard',
			['note' => 'Updated from the template', 'explicit' => true]
		);

		$result = $this->mergeTemplateOne(service: $this->serviceWithVersions(versions: $versions));

		$this->assertSame(expected: 1, actual: $result['affectedCount']);
	}

	/**
	 * A re-sync leaves the copy's new version a draft: the publication service
	 * hears the save without the request to publish.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/admin-templates/spec.md#requirement-req-resync-001-re-sync-action-pushes-template-updates-to-existing-copies
	 */
	public function testAReSyncWritesADraftOnTheCopy(): void {
		$copy        = $this->oneChangedCopy();
		$version     = new DashboardVersion();
		$versions    = $this->createMock(originalClassName: DashboardVersionService::class);
		$versions->method('captureSnapshot')->willReturn($version);
		$publication = $this->createMock(originalClassName: DashboardPublicationService::class);
		$publication->expects($this->once())->method('afterSave')->with($copy, $version, 'admin1', false);

		$result = $this->mergeTemplateOne(service: $this->serviceWithVersions(versions: $versions, publication: $publication));

		$this->assertFalse($result['publishCopies']);
	}

	/**
	 * "Publish all copies" publishes the copy's new version, stamped with the administrator.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/admin-templates/spec.md#requirement-req-resync-001-re-sync-action-pushes-template-updates-to-existing-copies
	 */
	public function testPublishAllCopiesPublishesEachCopy(): void {
		$copy        = $this->oneChangedCopy();
		$version     = new DashboardVersion();
		$versions    = $this->createMock(originalClassName: DashboardVersionService::class);
		$versions->method('captureSnapshot')->willReturn($version);
		$publication = $this->createMock(originalClassName: DashboardPublicationService::class);
		$publication->expects($this->once())->method('afterSave')->with($copy, $version, 'admin1', true);

		$result = $this->serviceWithVersions(versions: $versions, publication: $publication)->applyResync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE, publishCopies: true),
			actingAdminId: 'admin1'
		);

		$this->assertTrue($result['publishCopies']);
	}

	/**
	 * A re-sync applied at once (not queued) keeps "Publish all copies".
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/admin-templates/spec.md#requirement-req-resync-001-re-sync-action-pushes-template-updates-to-existing-copies
	 */
	public function testAnInlineResyncKeepsPublishAllCopies(): void {
		$copy        = $this->oneChangedCopy();
		$version     = new DashboardVersion();
		$versions    = $this->createMock(originalClassName: DashboardVersionService::class);
		$versions->method('captureSnapshot')->willReturn($version);
		$publication = $this->createMock(originalClassName: DashboardPublicationService::class);
		$publication->expects($this->once())->method('afterSave')->with($copy, $version, 'admin1', true);

		$result = $this->serviceWithVersions(versions: $versions, publication: $publication)->resync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE, publishCopies: true),
			dryRun: false,
			actingAdminId: 'admin1'
		);

		$this->assertTrue($result['publishCopies']);
	}

	/**
	 * A dry run publishes nothing, even when asked to publish all copies.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/admin-templates/spec.md#requirement-req-resync-001-re-sync-action-pushes-template-updates-to-existing-copies
	 */
	public function testADryRunPublishesNothing(): void {
		$this->oneChangedCopy();
		$versions    = $this->createMock(originalClassName: DashboardVersionService::class);
		$versions->expects($this->never())->method('captureSnapshot');
		$publication = $this->createMock(originalClassName: DashboardPublicationService::class);
		$publication->expects($this->never())->method('afterSave');

		$this->serviceWithVersions(versions: $versions, publication: $publication)->resync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE, publishCopies: true),
			dryRun: true,
			actingAdminId: 'admin1'
		);
	}

	/**
	 * The author and the note follow the translations.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-a-template-update-is-noted-as-such-req-versui-005
	 */
	public function testTheTemplateVersionIsTranslated(): void {
		$copy = $this->oneChangedCopy();
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => match ($text) {
				'Template %s' => vsprintf('Sjabloon %s', $parameters),
				'Updated from the template' => 'Bijgewerkt vanuit het sjabloon',
				default => $text,
			}
		);
		$versions = $this->createMock(originalClassName: DashboardVersionService::class);
		$versions->expects($this->once())->method('captureSnapshot')->with(
			$copy,
			'Sjabloon Marketing Dashboard',
			['note' => 'Bijgewerkt vanuit het sjabloon', 'explicit' => true]
		);

		$this->mergeTemplateOne(service: $this->serviceWithVersions(versions: $versions, l10n: $l10n));
	}

	/**
	 * A long template name is cut to the 64 characters the version author holds.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-a-template-update-is-noted-as-such-req-versui-005
	 */
	public function testALongTemplateNameIsCutToTheAuthorColumn(): void {
		$this->oneChangedCopy(templateName: str_repeat('Ä', 80));
		$author   = null;
		$versions = $this->createMock(originalClassName: DashboardVersionService::class);
		$versions->method('captureSnapshot')->willReturnCallback(
			static function (Dashboard $dashboard, string $createdBy) use (&$author) {
				$author = $createdBy;
				return null;
			}
		);

		$this->mergeTemplateOne(service: $this->serviceWithVersions(versions: $versions));

		$this->assertSame(expected: 'Template '.str_repeat('Ä', 55), actual: $author);
	}

	/**
	 * An unchanged copy gets no version.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-a-template-update-is-noted-as-such-req-versui-005
	 */
	public function testAnUnchangedCopyGetsNoVersion(): void {
		$this->dashboardMapper->method('find')->willReturn($this->makeTemplate());
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$this->makeCopy(id: 101, userId: 'bob')]);
		$this->placementMapper->method('findByDashboardId')->willReturnMap([
			[1, [$this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links')]],
			[101, [$this->makePlacement(id: 300, dashboardId: 101, widgetId: 'links', templatePlacementId: 10)]],
		]);
		$versions = $this->createMock(originalClassName: DashboardVersionService::class);
		$versions->expects($this->never())->method('captureSnapshot');

		$result = $this->mergeTemplateOne(service: $this->serviceWithVersions(versions: $versions));

		$this->assertSame(expected: 0, actual: $result['affectedCount']);
	}

	/**
	 * A failing version write is logged and the copy still counts as re-synced.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-a-template-update-is-noted-as-such-req-versui-005
	 */
	public function testAFailedVersionWriteIsLoggedAndTheReSyncStillCounts(): void {
		$this->oneChangedCopy();
		$versions = $this->createMock(originalClassName: DashboardVersionService::class);
		$versions->method('captureSnapshot')->willThrowException(new \RuntimeException('versions down'));
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'launchpad.template_resync.version_failed',
				$this->callback(callback: static fn (array $context): bool => $context['dashboardId'] === 100)
			);

		$result = $this->mergeTemplateOne(service: $this->serviceWithVersions(versions: $versions));

		$this->assertSame(expected: 1, actual: $result['affectedCount']);
	}

	/**
	 * Without a version service the resync writes no version and still applies.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-a-template-update-is-noted-as-such-req-versui-005
	 */
	public function testWithoutAVersionServiceNoVersionIsWritten(): void {
		$this->oneChangedCopy();
		$this->logger->expects($this->never())->method('warning');

		$result = $this->mergeTemplateOne(service: $this->service);

		$this->assertSame(expected: 1, actual: $result['affectedCount']);
	}

	public function testReapplyingAnUnchangedTemplateIsANoOp(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);

		$templatePlacement = $this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links');
		$copy = $this->makeCopy(id: 100, userId: 'alice');
		// Already reconciled: matches the template exactly.
		$copyPlacement = $this->makePlacement(id: 200, dashboardId: 100, widgetId: 'links', templatePlacementId: 10);

		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);
		$this->placementMapper->method('findByDashboardId')
			->willReturnMap([
				[1, [$templatePlacement]],
				[100, [$copyPlacement]],
			]);

		$this->placementMapper->expects($this->never())->method('insert');
		$this->placementMapper->expects($this->never())->method('update');
		$this->placementMapper->expects($this->never())->method('delete');
		$this->notificationManager->expects($this->never())->method('notify');

		$result = $this->service->applyResync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_OVERWRITE),
			actingAdminId: 'admin1'
		);

		$this->assertSame(0, $result['affectedCount']);

		// Running it again is still a no-op — no exception, same result.
		$result2 = $this->service->applyResync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_OVERWRITE),
			actingAdminId: 'admin1'
		);
		$this->assertSame(0, $result2['affectedCount']);
	}

	public function testAuditRecordIsWrittenOnARealRun(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);

		$templatePlacement = $this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links');
		$copies = [];
		$copyPlacementsById = [];
		for ($i = 1; $i <= 12; $i++) {
			$copy = $this->makeCopy(id: 100 + $i, userId: 'user' . $i);
			$copies[] = $copy;
			// Every copy is missing the "links" widget → all 12 affected.
			$copyPlacementsById[100 + $i] = [];
		}

		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn($copies);

		$returnMap = [[1, [$templatePlacement]]];
		foreach ($copyPlacementsById as $id => $placements) {
			$returnMap[] = [$id, $placements];
		}
		$this->placementMapper->method('findByDashboardId')->willReturnMap($returnMap);

		$this->activityPublisher->expects($this->once())
			->method('publish')
			->willReturnCallback(function (\OCA\LaunchPad\Activity\ActivityRow $row, string $recipientUserId) {
				$this->assertSame('admin1', $row->actorUserId);
				$this->assertSame('admin1', $recipientUserId);
				$this->assertSame('template-resync-1', $row->dashboard->uuid);
				$this->assertSame('Template resync: Marketing Dashboard (merge, 12 copies)', $row->dashboard->name);
				$this->assertSame(\OCA\LaunchPad\Activity\Extension::EVENT_UPDATED, $row->type);
				$this->assertSame(
					['templateResync' => true, 'templateId' => 1, 'strategy' => TemplateResyncService::STRATEGY_MERGE, 'affectedCount' => 12],
					$row->extraParams
				);
				$this->audited++;
				return true;
			});

		$result = $this->service->applyResync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE),
			actingAdminId: 'admin1'
		);

		$this->assertSame(12, $result['affectedCount']);
		$this->assertSame(1, $this->audited, 'the audit row reached the publisher and its checks ran');
	}

	/**
	 * A failing audit write is logged with the template id and does not
	 * stop the run.
	 */
	public function testAFailedAuditRowIsLoggedAndTheRunCompletes(): void {
		$this->dashboardMapper->method('find')->willReturn($this->makeTemplate(id: 3));
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([]);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$failure = new \RuntimeException('activity down');
		$this->activityPublisher->method('publish')->willThrowException($failure);
		$this->logger->expects($this->once())->method('warning')->with(
			'launchpad.template_resync.audit_event_failed',
			['templateId' => 3, 'exception' => $failure]
		);

		$result = $this->service->applyResync(
			request: new TemplateResyncRequest(templateId: 3, strategy: TemplateResyncService::STRATEGY_OVERWRITE),
			actingAdminId: 'admin1'
		);

		$this->assertSame(0, $result['affectedCount']);
	}

	public function testAffectedUsersAreNotified(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);

		$templatePlacement = $this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links');
		$copy = $this->makeCopy(id: 100, userId: 'erin');
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);
		$this->placementMapper->method('findByDashboardId')
			->willReturnMap([
				[1, [$templatePlacement]],
				[100, []],
			]);

		$notification = $this->createMock(INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->with('erin')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')
			->with('dashboard_template_resynced', $this->anything())
			->willReturnSelf();

		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())
			->method('notify')
			->with($notification);

		$this->service->applyResync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE),
			actingAdminId: 'admin1'
		);
	}

	// ---------------------------------------------------------------
	// Async for large groups (REQ-RESYNC-005)
	// ---------------------------------------------------------------

	public function testLargeGroupsEnqueueTheAsyncJobInsteadOfApplyingInline(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);

		$templatePlacement = $this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links');

		// Above TemplateResyncService::ASYNC_THRESHOLD (50) — REQ-RESYNC-005
		// "Large groups apply asynchronously" (the spec scenario itself
		// uses 800; 60 already exercises the threshold branch without
		// slowing the suite down).
		$copyCount = TemplateResyncService::ASYNC_THRESHOLD + 10;
		$copies = [];
		$returnMap = [[1, [$templatePlacement]]];
		for ($i = 1; $i <= $copyCount; $i++) {
			$copy = $this->makeCopy(id: 1000 + $i, userId: 'user' . $i);
			$copies[] = $copy;
			$returnMap[] = [1000 + $i, [$this->makePlacement(id: 5000 + $i, dashboardId: 1000 + $i, widgetId: 'links', templatePlacementId: 10)]];
		}

		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn($copies);
		$this->placementMapper->method('findByDashboardId')->willReturnMap($returnMap);

		$this->jobList->expects($this->once())
			->method('add')
			->with(
				\OCA\LaunchPad\BackgroundJob\TemplateResyncJob::class,
				$this->callback(fn (array $arg) => $arg['templateId'] === 1
					&& $arg['strategy'] === TemplateResyncService::STRATEGY_OVERWRITE
					&& $arg['actingAdminId'] === 'admin1')
			);

		$this->placementMapper->expects($this->never())->method('insert');
		$this->placementMapper->expects($this->never())->method('update');
		$this->placementMapper->expects($this->never())->method('delete');

		$result = $this->service->resync(
			request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_OVERWRITE),
			dryRun: false,
			actingAdminId: 'admin1'
		);

		$this->assertTrue($result['async']);
		$this->assertTrue($result['accepted']);
		$this->assertSame($copyCount, $result['totalCopies']);
	}

	/**
	 * The applied report, the audit row and the notifications for a run
	 * with an unchanged copy, a copy that takes the change and a copy whose
	 * write fails (pinned before applyResync() was split).
	 */
	public function testAppliedReportAuditAndNotificationsOfAMixedRun(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);
		$templatePlacement = $this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links');
		$unchanged = $this->makeCopy(id: 101, userId: 'amy');
		$changed = $this->makeCopy(id: 102, userId: 'bob');
		$failing = $this->makeCopy(id: 103, userId: 'cas');
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$unchanged, $changed, $failing]);
		$this->placementMapper->method('findByDashboardId')->willReturnMap([
			[1, [$templatePlacement]],
			[101, [$this->makePlacement(id: 201, dashboardId: 101, widgetId: 'links', templatePlacementId: 10)]],
			[102, []],
			[103, []],
		]);
		$this->placementMapper->method('insert')->willReturnCallback(
			static function (WidgetPlacement $placement): WidgetPlacement {
				if ($placement->getDashboardId() === 103) {
					throw new \RuntimeException('disk full');
				}
				return $placement;
			}
		);

		$published = [];
		$this->activityPublisher->method('publish')->willReturnCallback(
			static function ($row, string $recipientUserId) use (&$published): void {
				$published[] = [$row->dashboard->name, $row->extraParams, $recipientUserId];
			}
		);
		$notified = [];
		$this->notificationManager->method('createNotification')->willReturnCallback(function () use (&$notified) {
			$notification = $this->createMock(INotification::class);
			foreach (['setApp', 'setDateTime', 'setObject', 'setSubject'] as $method) {
				$notification->method($method)->willReturnSelf();
			}
			$notification->method('setUser')->willReturnCallback(
				function (string $user) use (&$notified, $notification) {
					$notified[] = $user;
					return $notification;
				}
			);
			return $notification;
		});

		$result = $this->service->applyResync(request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE), actingAdminId: 'admin1');

		$this->assertSame(['templateId', 'strategy', 'dryRun', 'async', 'totalCopies', 'affectedCount', 'publishCopies', 'copies'], array_keys($result));
		$this->assertSame([1, TemplateResyncService::STRATEGY_MERGE, false, false, 3, 1], array_slice(array_values($result), 0, 6));
		$this->assertSame([101, 102, 103], array_map(static fn (array $c) => $c['dashboardId'], $result['copies']));
		$this->assertTrue($this->findCopyReport($result['copies'], 101)['applied']);
		$this->assertTrue($this->findCopyReport($result['copies'], 102)['applied']);
		$this->assertFalse($this->findCopyReport($result['copies'], 103)['applied']);
		$this->assertNotNull($this->findCopyReport($result['copies'], 103)['error']);
		$this->assertSame(
			[['Template resync: ' . $template->getName() . ' (merge, 1 copies)', ['templateResync' => true, 'templateId' => 1, 'strategy' => 'merge', 'affectedCount' => 1], 'admin1']],
			$published
		);
		$this->assertSame(['bob'], $notified);
	}

	/**
	 * The dry-run and the accepted async report shapes.
	 */
	public function testDryRunAndAsyncReportShapes(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->willReturn($template);
		$templatePlacement = $this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links');
		$copies = [];
		$map = [[1, [$templatePlacement]]];
		for ($i = 1; $i <= TemplateResyncService::ASYNC_THRESHOLD + 1; $i++) {
			$copies[] = $this->makeCopy(id: 1000 + $i, userId: 'u' . $i);
			$map[] = [1000 + $i, ($i % 2 === 0 ? [] : [$this->makePlacement(id: 5000 + $i, dashboardId: 1000 + $i, widgetId: 'links', templatePlacementId: 10)])];
		}
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn($copies);
		$this->placementMapper->method('findByDashboardId')->willReturnMap($map);

		$dry = $this->service->resync(request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE), dryRun: true, actingAdminId: 'admin1');
		$this->assertTrue($dry['dryRun']);
		$this->assertFalse($dry['async']);
		$this->assertSame(25, $dry['affectedCount']);

		$async = $this->service->resync(request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE), dryRun: false, actingAdminId: 'admin1');
		$this->assertSame(
			['templateId' => 1, 'strategy' => 'merge', 'dryRun' => false, 'async' => true, 'accepted' => true, 'totalCopies' => 51, 'affectedCount' => 25],
			$async
		);
	}

	// ---------------------------------------------------------------
	// Small helpers
	// ---------------------------------------------------------------

	private function findCopyReport(array $copies, int $dashboardId): array {
		foreach ($copies as $copy) {
			if ($copy['dashboardId'] === $dashboardId) {
				return $copy;
			}
		}

		$this->fail('No report found for dashboard ' . $dashboardId);
	}

	public function testACopyWithoutOwnerIsNotNotified(): void {
		$this->dashboardMapper->method('find')->willReturn($this->makeTemplate());
		$copy = $this->makeCopy(id: 100, userId: '');
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);
		$this->placementMapper->method('findByDashboardId')->willReturnMap([
			[1, [$this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links')]],
			[100, []],
		]);
		$this->placementMapper->expects($this->once())->method('insert')->willReturnArgument(0);
		$this->notificationManager->expects($this->never())->method('createNotification');

		$this->service->applyResync(request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE), actingAdminId: 'admin1');
	}

	public function testAFailedNotificationIsLoggedAndTheReSyncCompletes(): void {
		$this->dashboardMapper->method('find')->willReturn($this->makeTemplate());
		$copy = $this->makeCopy(id: 100, userId: 'erin');
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);
		$this->placementMapper->method('findByDashboardId')->willReturnMap([
			[1, [$this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links')]],
			[100, []],
		]);
		$this->placementMapper->expects($this->once())->method('insert')->willReturnArgument(0);
		$failure = new \RuntimeException('notifier down');
		$this->notificationManager->method('createNotification')->willThrowException($failure);
		$this->logger->expects($this->once())->method('warning')->with(
			'launchpad.template_resync.notify_failed',
			['dashboardId' => 100, 'userId' => 'erin', 'exception' => $failure]
		);

		$result = $this->service->applyResync(request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_MERGE), actingAdminId: 'admin1');

		$this->assertSame(1, $result['affectedCount']);
	}

	public function testACopyWithoutAColumnCountIsLaidOutOnTwelveColumns(): void {
		$this->dashboardMapper->method('find')->willReturn($this->makeTemplate());
		$copy = $this->makeCopy(id: 100, userId: 'erin');
		$copy->setGridColumns(0);
		$this->dashboardMapper->method('findByBasedOnTemplate')->willReturn([$copy]);
		$this->placementMapper->method('findByDashboardId')->willReturnMap([
			[1, [
				$this->makePlacement(id: 10, dashboardId: 1, widgetId: 'links'),
				$this->makePlacement(id: 11, dashboardId: 1, widgetId: 'news'),
			]],
			[100, [$this->makePlacement(id: 200, dashboardId: 100, widgetId: 'links', templatePlacementId: 10)]],
		]);
		$inserted = [];
		$this->placementMapper->method('insert')->willReturnCallback(
			static function (WidgetPlacement $placement) use (&$inserted): WidgetPlacement {
				$inserted[] = $placement;
				return $placement;
			}
		);
		$this->notificationManager->method('createNotification')->willThrowException(new \RuntimeException('skip'));

		$this->service->applyResync(request: new TemplateResyncRequest(templateId: 1, strategy: TemplateResyncService::STRATEGY_ADD_ONLY), actingAdminId: 'admin1');

		// The new widget lands next to the copy's own (4 wide at x 0) on row 0,
		// which only fits when the copy is read as 12 columns wide.
		$this->assertCount(1, $inserted);
		$this->assertSame('news', $inserted[0]->getWidgetId());
		$this->assertSame(4, $inserted[0]->getGridX());
		$this->assertSame(0, $inserted[0]->getGridY());
	}
}//end class
