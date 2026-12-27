<?php

/**
 * DashboardService lifecycle test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Activity\DashboardActivityEmitter;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardLockMapper;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Exception\DashboardHasChildrenException;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardBuilders;
use OCA\LaunchPad\Service\DashboardFactory;
use OCA\LaunchPad\Service\DashboardLimits;
use OCA\LaunchPad\Service\DashboardOutlets;
use OCA\LaunchPad\Service\DashboardPlatform;
use OCA\LaunchPad\Service\DashboardPublicationService;
use OCA\LaunchPad\Service\DashboardResolver;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardStores;
use OCA\LaunchPad\Service\DashboardStructure;
use OCA\LaunchPad\Service\DashboardTranslationService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\PersonalLayerService;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCA\LaunchPad\Service\TemplateService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\L10N\IFactory;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Lifecycle paths of the dashboard service: delete with its child rows,
 * activation, lookups, preferences, publication input, forking and the
 * effective-dashboard rungs that write.
 *
 *
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[CoversClass(\OCA\LaunchPad\Service\DashboardService::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Exception\DashboardHasChildrenException::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ForbiddenException::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardBuilders::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardFactory::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardLimits::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardOutlets::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardPlatform::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardStores::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardStructure::class)]
#[UsesClass(\OCA\LaunchPad\Service\SlugGenerator::class)]
#[UsesClass(\OCA\LaunchPad\Service\StartPageWidgetSeeds::class)]
class DashboardServiceLifecycleTest extends TestCase {

	/** @var DashboardMapper&MockObject */
	private $dashboardMapper;

	/** @var WidgetPlacementMapper&MockObject */
	private $placementMapper;

	/** @var AdminSettingMapper&MockObject */
	private $settingMapper;

	/** @var DashboardResolver&MockObject */
	private $dashResolver;

	/** @var AdminTemplateService&MockObject */
	private $adminTemplateService;

	/** @var TemplateService&MockObject */
	private $templateService;

	/** @var DashboardTreeService&MockObject */
	private $treeService;

	/** @var IGroupManager&MockObject */
	private $groupManager;

	/** @var IConfig&MockObject */
	private $config;

	/** @var IDBConnection&MockObject */
	private $db;

	/** @var IFactory&MockObject */
	private $l10nFactory;

	/** @var LoggerInterface&MockObject */
	private $logger;

	/**
	 * The user preferences `getUserValue` answers from.
	 *
	 * @var array<string, string>
	 */
	private array $prefs = [];

	/**
	 * Who `IGroupManager::isAdmin` calls an administrator.
	 *
	 * @var string[]
	 */
	private array $admins = [];

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->dashboardMapper      = $this->createMock(DashboardMapper::class);
		$this->placementMapper      = $this->createMock(WidgetPlacementMapper::class);
		$this->settingMapper        = $this->createMock(AdminSettingMapper::class);
		$this->dashResolver         = $this->createMock(DashboardResolver::class);
		// The resolver bound to a user is the same double (DashboardResolver::forUser).
		$this->dashResolver->method('forUser')->willReturnSelf();
		$this->adminTemplateService = $this->createMock(AdminTemplateService::class);
		$this->templateService      = $this->createMock(TemplateService::class);
		$this->treeService          = $this->createMock(DashboardTreeService::class);
		$this->groupManager         = $this->createMock(IGroupManager::class);
		$this->config               = $this->createMock(IConfig::class);
		$this->db                   = $this->createMock(IDBConnection::class);
		$this->l10nFactory          = $this->createMock(IFactory::class);
		$this->logger               = $this->createMock(LoggerInterface::class);

		$this->groupManager->method('isAdmin')->willReturnCallback(
			fn (string $userId): bool => in_array(needle: $userId, haystack: $this->admins, strict: true)
		);
		$this->config->method('getUserValue')->willReturnCallback(
			fn (string $userId, string $appName, string $key, mixed $default = ''): string => ($this->prefs[$key] ?? '')
		);
	}//end setUp()

	/**
	 * The service under test, with the optional collaborators given.
	 *
	 * @param DashboardTranslationService|null  $translations The translation service.
	 * @param DashboardLockMapper|null          $locks        The editing-lock mapper.
	 * @param DashboardLimits|null              $limits       The limits bundle.
	 * @param DashboardPublicationService|null  $publication  The publication service.
	 * @param DashboardActivityEmitter|null     $activity     The activity emitter.
	 *
	 * @return DashboardService
	 */
	private function service(
		?DashboardTranslationService $translations = null,
		?DashboardLockMapper $locks = null,
		?DashboardLimits $limits = null,
		?DashboardPublicationService $publication = null,
		?DashboardActivityEmitter $activity = null,
	): DashboardService {
		return new DashboardService(
			stores: new DashboardStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				settingMapper: $this->settingMapper,
				lockMapper: $locks
			),
			builders: new DashboardBuilders(
				templateService: $this->templateService,
				dashboardFactory: new DashboardFactory(),
				dashResolver: $this->dashResolver,
				adminTemplateService: $this->adminTemplateService
			),
			structure: new DashboardStructure(
				treeService: $this->treeService,
				personalLayers: $this->createMock(PersonalLayerService::class),
				translationService: $translations
			),
			platform: new DashboardPlatform(
				groupManager: $this->groupManager,
				db: $this->db,
				config: $this->config,
				l10nFactory: $this->l10nFactory
			),
			outlets: new DashboardOutlets(
				logger: $this->logger,
				activity: $activity,
				publication: $publication
			),
			limits: ($limits ?? new DashboardLimits())
		);
	}//end service()

	/**
	 * A dashboard row.
	 *
	 * @param int         $id    The id.
	 * @param string      $uuid  The UUID.
	 * @param string|null $owner The owner.
	 *
	 * @return Dashboard
	 */
	private function dashboard(int $id, string $uuid, ?string $owner = 'alice'): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setUuid($uuid);
		$dashboard->setName('Board ' . $id);
		$dashboard->setUserId($owner);
		$dashboard->setType(Dashboard::TYPE_USER);
		$dashboard->setPermissionLevel(Dashboard::PERMISSION_FULL);
		$dashboard->setPublicationStatus(Dashboard::STATUS_PUBLISHED);

		return $dashboard;
	}//end dashboard()

	/**
	 * Someone else's dashboard cannot be deleted.
	 *
	 * @return void
	 */
	public function testDeletingAnotherUsersDashboardIsRefused(): void {
		$this->dashboardMapper->method('find')->willReturn($this->dashboard(id: 5, uuid: 'u-5', owner: 'bob'));
		$this->dashboardMapper->expects($this->never())->method('delete');

		$this->expectException(ForbiddenException::class);
		$this->expectExceptionMessage('Access denied');

		$this->service()->deleteDashboard(dashboardId: 5, userId: 'alice', cascade: false);
	}//end testDeletingAnotherUsersDashboardIsRefused()

	/**
	 * A dashboard that still has children is not deleted without cascade.
	 *
	 * @return void
	 */
	public function testDeletingAParentWithoutCascadeIsRefused(): void {
		$this->dashboardMapper->method('find')->willReturn($this->dashboard(id: 5, uuid: 'u-5'));
		$this->dashboardMapper->expects($this->once())->method('countChildrenByParent')
			->with(parentUuid: 'u-5')->willReturn(3);
		$this->dashboardMapper->expects($this->never())->method('delete');

		try {
			$this->service()->deleteDashboard(dashboardId: 5, userId: 'alice', cascade: false);
			$this->fail(message: 'Expected DashboardHasChildrenException');
		} catch (DashboardHasChildrenException $e) {
			$this->assertSame(expected: 3, actual: $e->getChildCount());
		}
	}//end testDeletingAParentWithoutCascadeIsRefused()

	/**
	 * A leaf delete clears its translations, placements and editing lock.
	 *
	 * @return void
	 */
	public function testALeafDeleteClearsTranslationsPlacementsAndTheLock(): void {
		$dashboard = $this->dashboard(id: 5, uuid: 'u-5');
		$this->dashboardMapper->method('find')->willReturn($dashboard);
		$this->dashboardMapper->method('countChildrenByParent')->willReturn(0);

		$translations = $this->createMock(DashboardTranslationService::class);
		$translations->expects($this->once())->method('deleteAllForDashboard')->with(dashboardUuid: 'u-5');
		$locks = $this->createMock(DashboardLockMapper::class);
		$locks->expects($this->once())->method('deleteByDashboardUuid')->with(dashboardUuid: 'u-5');
		$this->placementMapper->expects($this->once())->method('deleteByDashboardId')->with(dashboardId: 5);
		$this->dashboardMapper->expects($this->once())->method('delete')->with(entity: $dashboard);

		$this->service(translations: $translations, locks: $locks)->deleteDashboard(dashboardId: 5, userId: 'alice', cascade: false);
	}//end testALeafDeleteClearsTranslationsPlacementsAndTheLock()

	/**
	 * A cascading delete clears every descendant's translations, the
	 * root's translations and lock, then hands the subtree to the tree
	 * service.
	 *
	 * @return void
	 */
	public function testACascadingDeleteClearsTheSubtree(): void {
		$root = $this->dashboard(id: 5, uuid: 'u-5');
		$this->dashboardMapper->method('find')->willReturn($root);
		$this->dashboardMapper->expects($this->never())->method('countChildrenByParent');
		$this->dashboardMapper->expects($this->once())->method('findDescendants')->with(ancestorUuid: 'u-5')->willReturn(
			[
				$this->dashboard(id: 6, uuid: 'u-6'),
				$this->dashboard(id: 7, uuid: ''),
			]
		);

		$cleared = [];
		$translations = $this->createMock(DashboardTranslationService::class);
		$translations->method('deleteAllForDashboard')->willReturnCallback(
			static function (string $dashboardUuid) use (&$cleared): int {
				$cleared[] = $dashboardUuid;
				return 1;
			}
		);
		$locks = $this->createMock(DashboardLockMapper::class);
		$locks->expects($this->once())->method('deleteByDashboardUuid')->with(dashboardUuid: 'u-5');
		$this->treeService->expects($this->once())->method('deleteSubtree')->with(dashboard: $root);
		$this->dashboardMapper->expects($this->never())->method('delete');

		$this->service(translations: $translations, locks: $locks)->deleteDashboard(dashboardId: 5, userId: 'alice', cascade: true);

		$this->assertSame(expected: ['u-6', 'u-5'], actual: $cleared);
	}//end testACascadingDeleteClearsTheSubtree()

	/**
	 * Without a translation service or lock mapper a cascade only walks the
	 * tree.
	 *
	 * @return void
	 */
	public function testACascadingDeleteWithoutOptionalStoresOnlyWalksTheTree(): void {
		$root = $this->dashboard(id: 5, uuid: 'u-5');
		$this->dashboardMapper->method('find')->willReturn($root);
		$this->dashboardMapper->expects($this->never())->method('findDescendants');
		$this->treeService->expects($this->once())->method('deleteSubtree')->with(dashboard: $root);

		$this->service()->deleteDashboard(dashboardId: 5, userId: 'alice', cascade: true);
	}//end testACascadingDeleteWithoutOptionalStoresOnlyWalksTheTree()

	/**
	 * The owner activating their dashboard writes the active flag.
	 *
	 * @return void
	 */
	public function testTheOwnerActivatingADashboardSetsItActive(): void {
		$dashboard = $this->dashboard(id: 5, uuid: 'u-5');
		$dashboard->setIsActive(0);
		$this->dashboardMapper->method('find')->willReturn($dashboard);
		$this->dashboardMapper->expects($this->once())->method('setActive')->with(5, userId: 'alice');

		$result = $this->service()->activateDashboard(dashboardId: 5, userId: 'alice');

		$this->assertSame(expected: $dashboard, actual: $result);
		$this->assertSame(expected: 1, actual: (int)$result->getIsActive());
	}//end testTheOwnerActivatingADashboardSetsItActive()

	/**
	 * The thin lookups pass straight through to the mapper.
	 *
	 * @return void
	 */
	public function testTheLookupsReadTheMapper(): void {
		$dashboard = $this->dashboard(id: 5, uuid: 'u-5');
		$this->dashboardMapper->method('findByUuid')->with(uuid: 'u-5')->willReturn($dashboard);
		$this->dashboardMapper->method('findByGroup')->with(groupId: 'sales')->willReturn([$dashboard]);
		$this->dashboardMapper->method('find')->willReturnCallback(
			fn (int $id): Dashboard => $id === 5 ? $dashboard : throw new DoesNotExistException(msg: 'gone')
		);

		$service = $this->service();

		$this->assertSame(expected: $dashboard, actual: $service->findByUuid(uuid: 'u-5'));
		$this->assertSame(expected: [$dashboard], actual: $service->listGroupDashboards(groupId: 'sales'));
		$this->assertTrue(condition: $service->dashboardExists(dashboardId: 5));
		$this->assertFalse(condition: $service->dashboardExists(dashboardId: 9));
	}//end testTheLookupsReadTheMapper()

	/**
	 * A reader's own layer is not laid over their own dashboard.
	 *
	 * @return void
	 */
	public function testTheReaderLayerLeavesTheOwnersDashboardAlone(): void {
		$placements = [new WidgetPlacement()];

		$result = $this->service()->withReaderLayer(
			placements: $placements,
			dashboard: $this->dashboard(id: 5, uuid: 'u-5'),
			userId: 'alice'
		);

		$this->assertSame(expected: $placements, actual: $result);
	}//end testTheReaderLayerLeavesTheOwnersDashboardAlone()

	/**
	 * The caller authorises a group-shared patch, so the service saves one
	 * from a user who is not a Nextcloud admin, such as the group's group
	 * admin changing its columns (REQ-PERM-012).
	 *
	 * @return void
	 */
	public function testAnAuthorisedGroupAdminsPatchOfAGroupSharedDashboardIsSaved(): void {
		$dashboard = $this->dashboard(id: 5, uuid: 'u-5', owner: null);
		$dashboard->setType(Dashboard::TYPE_GROUP_SHARED);
		$dashboard->setGroupId('sales');
		$dashboard->setGridColumns(12);
		$this->dashboardMapper->method('findByUuid')->with(uuid: 'u-5')->willReturn($dashboard);
		$this->dashboardMapper->expects($this->once())->method('update')->willReturnArgument(0);

		$saved = $this->service()->updateGroupShared(actorUserId: 'alice', groupId: 'sales', uuid: 'u-5', patch: ['gridColumns' => 8]);

		$this->assertSame(expected: 8, actual: $saved->getGridColumns());
	}//end testAnAuthorisedGroupAdminsPatchOfAGroupSharedDashboardIsSaved()

	/**
	 * Group access: administrators always, others by membership.
	 *
	 * @return void
	 */
	public function testGroupAccessIsAdminOrMembership(): void {
		$this->admins = ['admin'];
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturnCallback(
			static fn (string $userId): array => $userId === 'alice' ? ['sales'] : []
		);

		$service = $this->service();

		$this->assertTrue(condition: $service->userCanAccessGroup(userId: 'admin', groupId: 'hr'));
		$this->assertTrue(condition: $service->userCanAccessGroup(userId: 'alice', groupId: 'sales'));
		$this->assertFalse(condition: $service->userCanAccessGroup(userId: 'alice', groupId: 'hr'));
	}//end testGroupAccessIsAdminOrMembership()

	/**
	 * Group access follows the membership as it is now: a group the sign-in adds opens the group dashboard without an
	 * administrator step, and one the identity provider stops sending closes it again.
	 *
	 * @return void
	 */
	public function testGroupAccessFollowsAMembershipThatChanges(): void {
		$this->admins = ['admin'];
		$this->adminTemplateService->method('getUserGroupIdsFor')->with('pieter')
			->willReturnOnConsecutiveCalls([], ['KCC'], []);

		$service = $this->service();

		$this->assertFalse(condition: $service->userCanAccessGroup(userId: 'pieter', groupId: 'KCC'));
		$this->assertTrue(condition: $service->userCanAccessGroup(userId: 'pieter', groupId: 'KCC'));
		$this->assertFalse(condition: $service->userCanAccessGroup(userId: 'pieter', groupId: 'KCC'));
	}//end testGroupAccessFollowsAMembershipThatChanges()

	/**
	 * A UUID is stored as the user's explicit default-dashboard pin and
	 * nothing is deleted.
	 *
	 * @return void
	 */
	public function testADefaultPreferenceIsStoredForTheUser(): void {
		$this->config->expects($this->once())->method('setUserValue')
			->with(userId: 'alice', appName: 'launchpad', key: DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY, value: 'u-9');
		$this->config->expects($this->never())->method('deleteUserValue');

		$this->service()->setDefaultPreference(userId: 'alice', uuid: 'u-9');
	}//end testADefaultPreferenceIsStoredForTheUser()

	/**
	 * An empty UUID clears the default-dashboard preference instead of
	 * storing an empty one.
	 *
	 * @return void
	 */
	public function testAnEmptyDefaultPreferenceIsDeleted(): void {
		$this->config->expects($this->once())->method('deleteUserValue')
			->with(userId: 'alice', appName: 'launchpad', key: DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY);
		$this->config->expects($this->never())->method('setUserValue');

		$this->service()->setDefaultPreference(userId: 'alice', uuid: '');
	}//end testAnEmptyDefaultPreferenceIsDeleted()

	/**
	 * Updating the description writes it on the entity that is saved.
	 *
	 * @return void
	 */
	public function testAnUpdateWritesTheDescription(): void {
		$dashboard = $this->dashboard(id: 5, uuid: 'u-5');
		$this->dashboardMapper->method('find')->willReturn($dashboard);
		$this->dashboardMapper->method('update')->willReturnArgument(0);

		$saved = $this->service()->updateDashboard(dashboardId: 5, userId: 'alice', data: ['description' => 'New words']);

		$this->assertSame(expected: 'New words', actual: $saved->getDescription());
	}//end testAnUpdateWritesTheDescription()

	/**
	 * Publishing with a take-down time parses it and announces a newly
	 * live version.
	 *
	 * @return void
	 */
	public function testPublishingWithATakeDownTimeNormalisesItAndAnnounces(): void {
		$dashboard = $this->dashboard(id: 5, uuid: 'u-5');
		$saved     = $this->dashboard(id: 5, uuid: 'u-5');
		$saved->setPublishedVersionId(42);
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);

		$publication = $this->createMock(DashboardPublicationService::class);
		$publication->expects($this->once())->method('publish')->with(
			$dashboard,
			'alice',
			$this->matchesRegularExpression(pattern: '/^2099-01-02 03:04:05$/')
		)->willReturn($saved);
		$activity = $this->createMock(DashboardActivityEmitter::class);
		$activity->expects($this->once())->method('published')->with(dashboard: $saved, actor: 'alice');

		$result = $this->service(publication: $publication, activity: $activity)
			->publishDashboard(uuid: 'u-5', userId: 'alice', unpublishAt: '2099-01-02T03:04:05');

		$this->assertSame(expected: $saved, actual: $result);
	}//end testPublishingWithATakeDownTimeNormalisesItAndAnnounces()

	/**
	 * Republishing when the published version stays the same announces
	 * nothing: only a newly live version is announced (#713).
	 *
	 * @return void
	 */
	public function testRepublishingTheSameVersionAnnouncesNothing(): void {
		$dashboard = $this->dashboard(id: 5, uuid: 'u-5');
		$dashboard->setPublishedVersionId(42);
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);

		$publication = $this->createMock(DashboardPublicationService::class);
		$publication->expects($this->once())->method('publish')->willReturn($dashboard);
		$activity = $this->createMock(DashboardActivityEmitter::class);
		$activity->expects($this->never())->method('published');

		$result = $this->service(publication: $publication, activity: $activity)
			->publishDashboard(uuid: 'u-5', userId: 'alice');

		$this->assertSame(expected: $dashboard, actual: $result);
	}//end testRepublishingTheSameVersionAnnouncesNothing()

	/**
	 * A blank or unparseable take-down time is refused before publishing.
	 *
	 * @return void
	 */
	public function testABlankOrUnparseableTakeDownTimeIsRefused(): void {
		$this->dashboardMapper->method('findByUuid')->willReturn($this->dashboard(id: 5, uuid: 'u-5'));
		$publication = $this->createMock(DashboardPublicationService::class);
		$publication->expects($this->never())->method('publish');
		$service = $this->service(publication: $publication);

		foreach (['   ', 'not a date at all'] as $value) {
			try {
				$service->publishDashboard(uuid: 'u-5', userId: 'alice', unpublishAt: $value);
				$this->fail(message: 'Expected InvalidArgumentException for ' . $value);
			} catch (InvalidArgumentException $e) {
				$this->assertSame(expected: DashboardService::ERR_SCHEDULE_PAST_DATE, actual: $e->getMessage());
			}
		}
	}//end testABlankOrUnparseableTakeDownTimeIsRefused()

	/**
	 * A group manager that throws counts as "not an administrator": the
	 * visible set still comes back, filtered as for anyone.
	 *
	 * @return void
	 */
	public function testAThrowingGroupManagerIsNotAnAdministrator(): void {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willThrowException(new RuntimeException(message: 'backend down'));
		$this->groupManager = $groupManager;
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturn([]);
		$this->dashboardMapper->method('findDueScheduled')->willReturn([]);
		$draft = $this->dashboard(id: 6, uuid: 'u-6', owner: 'bob');
		$draft->setPublicationStatus(Dashboard::STATUS_DRAFT);
		$published = $this->dashboard(id: 7, uuid: 'u-7', owner: 'bob');
		$this->dashboardMapper->method('findVisibleToUser')->willReturn(
			[
				['dashboard' => $draft, 'source' => Dashboard::SOURCE_GROUP],
				['dashboard' => $published, 'source' => Dashboard::SOURCE_GROUP],
			]
		);
		$this->dashResolver->method('findSharedDashboards')->willReturn([]);

		$visible = $this->service()->getVisibleToUser(userId: 'alice');

		$this->assertSame(expected: [$published], actual: array_column(array: $visible, column_key: 'dashboard'));
	}//end testAThrowingGroupManagerIsNotAnAdministrator()

	/**
	 * A share whose level is no longer on record falls back to the row's
	 * level; a view-only start page opens editable for an administrator.
	 *
	 * @return void
	 */
	public function testAShareWithoutALevelOnTheStartPageOpensEditableForAnAdmin(): void {
		$this->admins = ['alice'];
		$start = $this->dashboard(id: 8, uuid: 'u-8', owner: 'bob');
		$start->setSlug('start');
		$start->setGroupId('default');
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturn([]);
		$this->dashboardMapper->method('findDueScheduled')->willReturn([]);
		$this->dashboardMapper->method('findVisibleToUser')->willReturn([]);
		$this->dashResolver->method('findSharedDashboards')->willReturn(
			[['dashboard' => $start, 'source' => Dashboard::SOURCE_SHARED]]
		);
		$this->dashResolver->expects($this->once())->method('findSharedLevels')->willReturn([99 => Dashboard::PERMISSION_FULL]);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->dashResolver->method('buildResult')->willReturn(
			['dashboard' => $start, 'placements' => [], 'permissionLevel' => Dashboard::PERMISSION_VIEW_ONLY]
		);

		$result = $this->service()->getDashboardForUser(dashboardId: 8, userId: 'alice');

		$this->assertSame(expected: Dashboard::PERMISSION_FULL, actual: $result['permissionLevel']);
		$this->assertSame(expected: Dashboard::SOURCE_SHARED, actual: $result['source']);
	}//end testAShareWithoutALevelOnTheStartPageOpensEditableForAnAdmin()

	/**
	 * REQ-DASH-040: an applicable template is never copied or served on a
	 * read, also not for a member whose primary group is the default group
	 * and who owns nothing.
	 *
	 * @return void
	 */
	public function testATemplateIsNeverCopiedOnARead(): void {
		$template = $this->dashboard(id: 20, uuid: 'u-20', owner: null);
		$this->templateService->expects($this->never())->method('createDashboardFromTemplate');
		$this->adminTemplateService->method('resolvePrimaryGroup')->willReturn(Dashboard::DEFAULT_GROUP_ID);
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturn([]);
		$this->dashboardMapper->method('findByUserId')->willReturn([]);
		$this->dashboardMapper->method('findDueScheduled')->willReturn([]);
		$this->dashboardMapper->method('findVisibleToUser')->willReturn([]);
		$this->dashResolver->method('findSharedDashboards')->willReturn([]);
		$this->settingMapper->method('getValue')->willReturn(true);
		$this->config->expects($this->never())->method('setUserValue');

		$result = $this->service()->getEffectiveDashboard(userId: 'alice');

		$this->assertTrue($result === null || $result['dashboard'] !== $template);
	}//end testATemplateIsNeverCopiedOnARead()

	/**
	 * Wire the role-defaults provisioning path: no template, personal
	 * dashboards on, role layout defaults for the user, nothing visible.
	 *
	 * @param int $seeded What seeding from the role defaults answers.
	 *
	 * @return RoleFeaturePermissionService&MockObject
	 */
	private function provisioningRoles(int $seeded): RoleFeaturePermissionService {
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturn([]);
		$this->adminTemplateService->method('resolvePrimaryGroup')->willReturn(Dashboard::DEFAULT_GROUP_ID);
		$this->dashboardMapper->method('findDueScheduled')->willReturn([]);
		$this->dashboardMapper->method('findVisibleToUser')->willReturn([]);
		$this->dashboardMapper->method('findByUserId')->willReturn([]);
		$this->dashboardMapper->method('findChildBySlug')->willReturn(null);
		$this->dashboardMapper->method('insert')->willReturnCallback(
			static function (Dashboard $dashboard): Dashboard {
				$dashboard->setId(30);
				return $dashboard;
			}
		);
		$this->dashResolver->method('findSharedDashboards')->willReturn([]);
		$this->settingMapper->method('getValue')->willReturnCallback(
			static fn (string $key, mixed $default): mixed => $key === 'allow_user_dashboards' ? true : $default
		);
		$roles = $this->createMock(RoleFeaturePermissionService::class);
		$roles->method('hasRoleLayoutDefaultsFor')->willReturn(true);
		$roles->method('seedLayoutFromRoleDefaults')->willReturn($seeded);

		return $roles;
	}//end provisioningRoles()

	/**
	 * A user id that slugs to nothing skips the per-user candidate; taken
	 * candidates are passed over until one is free.
	 *
	 * @return void
	 */
	public function testProvisioningSkipsAnEmptyAndATakenSlug(): void {
		$roles = $this->provisioningRoles(seeded: 2);
		$tried = [];
		$this->treeService->method('validateSlugUnique')->willReturnCallback(
			static function (?string $parentUuid, string $slug) use (&$tried): void {
				$tried[] = $slug;
				if ($slug === 'my-dashboard') {
					throw new InvalidArgumentException(message: 'taken');
				}
			}
		);
		$placement = new WidgetPlacement();
		$this->placementMapper->method('findByDashboardId')->with(dashboardId: 30)->willReturn([$placement]);

		$result = $this->service(limits: new DashboardLimits(roleFeaturePerm: $roles))->getEffectiveDashboard(userId: '***');

		$this->assertSame(expected: 'my-dashboard', actual: $tried[0]);
		$this->assertMatchesRegularExpression(pattern: '/^my-dashboard-[0-9a-f]{8}$/', string: (string)$result['dashboard']->getSlug());
		$this->assertNotContains(needle: 'my-dashboard-', haystack: $tried);
		$this->assertSame(expected: Dashboard::PERMISSION_FULL, actual: $result['permissionLevel']);
	}//end testProvisioningSkipsAnEmptyAndATakenSlug()

	/**
	 * When every candidate is taken a longer random slug is used, and a
	 * negative seed count yields no placements.
	 *
	 * @return void
	 */
	public function testProvisioningFallsBackToALongRandomSlug(): void {
		$roles = $this->provisioningRoles(seeded: -1);
		$this->treeService->method('validateSlugUnique')->willReturnCallback(
			static function (?string $parentUuid, string $slug): void {
				if (preg_match(pattern: '/^my-dashboard-[0-9a-f]{12}$/', subject: $slug) !== 1) {
					throw new InvalidArgumentException(message: 'taken');
				}
			}
		);
		$this->placementMapper->expects($this->never())->method('findByDashboardId');

		$result = $this->service(limits: new DashboardLimits(roleFeaturePerm: $roles))->getEffectiveDashboard(userId: 'alice');

		$this->assertMatchesRegularExpression(pattern: '/^my-dashboard-[0-9a-f]{12}$/', string: (string)$result['dashboard']->getSlug());
		$this->assertSame(expected: [], actual: $result['placements']);
	}//end testProvisioningFallsBackToALongRandomSlug()

	/**
	 * When the first hundred numbered root slugs are taken, a random
	 * suffix settles it.
	 *
	 * @return void
	 */
	public function testARootSlugWithAHundredHoldersGetsARandomSuffix(): void {
		$this->dashboardMapper->method('findChildBySlug')->willReturn($this->dashboard(id: 1, uuid: 'u-1', owner: 'bob'));
		$this->dashboardMapper->method('insert')->willReturnArgument(0);

		$created = $this->service()->createDashboard(userId: 'alice', name: 'Team');

		$this->assertMatchesRegularExpression(pattern: '/^team-[0-9a-f]{8}$/', string: (string)$created->getSlug());
	}//end testARootSlugWithAHundredHoldersGetsARandomSuffix()

	/**
	 * Wire a fork of a visible source by an administrator.
	 *
	 * @return Dashboard The source.
	 */
	private function forkableSource(): Dashboard {
		$this->admins = ['alice'];
		$source = $this->dashboard(id: 40, uuid: 'u-40', owner: 'bob');
		$source->setName('Sales');
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturn([]);
		$this->dashboardMapper->method('findDueScheduled')->willReturn([]);
		$this->dashboardMapper->method('findVisibleToUser')->willReturn(
			[['dashboard' => $source, 'source' => Dashboard::SOURCE_GROUP]]
		);
		$this->dashResolver->method('findSharedDashboards')->willReturn([]);
		$this->dashboardMapper->method('insert')->willReturnArgument(0);

		return $source;
	}//end forkableSource()

	/**
	 * Without a locking provider the fork runs unlocked; a nested
	 * dashboard's slug never blocks a root fork name.
	 *
	 * @return void
	 */
	public function testAForkWithoutALockingProviderIgnoresNestedSlugs(): void {
		$this->forkableSource();
		$nested = $this->dashboard(id: 41, uuid: 'u-41');
		$nested->setSlug('copy');
		$nested->setParentUuid('u-1');
		$this->dashboardMapper->method('findByUserId')->willReturn([$nested]);

		$fork = $this->service()->forkAsPersonal(userId: 'alice', sourceUuid: 'u-40', name: 'Copy');

		$this->assertSame(expected: 'Copy', actual: $fork->getName());
	}//end testAForkWithoutALockingProviderIgnoresNestedSlugs()

	/**
	 * A lock that stays held is given up on with a warning, the fork still
	 * happens and nothing is released.
	 *
	 * @return void
	 */
	public function testAForkProceedsUnlockedWhenTheLockStaysHeld(): void {
		$this->forkableSource();
		$this->dashboardMapper->method('findByUserId')->willReturn([]);
		$locking = $this->createMock(ILockingProvider::class);
		$locking->expects($this->exactly(10))->method('acquireLock')
			->willThrowException(new LockedException(path: 'launchpad/fork/alice'));
		$locking->expects($this->never())->method('releaseLock');
		$this->logger->expects($this->once())->method('warning')->with(
			'forkAsPersonal could not acquire the fork-naming lock; proceeding unlocked',
			['app' => 'launchpad', 'lockKey' => 'launchpad/fork/alice']
		);

		$fork = $this->service(limits: new DashboardLimits(lockingProvider: $locking))
			->forkAsPersonal(userId: 'alice', sourceUuid: 'u-40', name: 'Mine');

		$this->assertSame(expected: 'Mine', actual: $fork->getName());
	}//end testAForkProceedsUnlockedWhenTheLockStaysHeld()
}//end class
