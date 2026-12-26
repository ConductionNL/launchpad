<?php

/**
 * DashboardServiceActiveResolutionTest
 *
 * Unit tests for the active-dashboard resolution chain — REQ-DASH-018 and
 * REQ-DASH-019. Covers the full 7-step precedence (saved pref → group
 * default → default-group default → first-in-group → first-in-default
 * → first personal → null), the silent stale-pref auto-clear, and the
 * persist/clear API on `DashboardService::setActivePreference`.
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
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardFactory;
use OCA\LaunchPad\Service\DashboardResolver;
use OCA\LaunchPad\Service\DashboardService;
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
 * Tests for the REQ-DASH-018 / REQ-DASH-019 active-dashboard resolver and
 * preference write API on {@see \OCA\LaunchPad\Service\DashboardService}.
 *
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class DashboardServiceActiveResolutionTest extends TestCase {

	/** @var DashboardMapper&MockObject */
	private $dashboardMapper;

	/** @var WidgetPlacementMapper&MockObject */
	private $placementMapper;

	/** @var AdminSettingMapper&MockObject */
	private $settingMapper;

	/** @var TemplateService&MockObject */
	private $templateService;

	/** @var DashboardResolver&MockObject */
	private $dashResolver;

	/** @var IGroupManager&MockObject */
	private $groupManager;

	/** @var AdminTemplateService&MockObject */
	private $adminTemplateService;

	/** @var IFactory&MockObject */
	private $l10nFactory;

	/** @var IDBConnection&MockObject */
	private $db;

	/** @var IConfig&MockObject */
	private $config;

	/** @var LoggerInterface&MockObject */
	private $logger;

	private DashboardService $service;

	/**
	 * Wire fresh mocks per test so expectation counts never leak.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$this->settingMapper = $this->createMock(AdminSettingMapper::class);
		$this->templateService = $this->createMock(TemplateService::class);
		$this->dashResolver = $this->createMock(DashboardResolver::class);
		// The resolver bound to a user is the same double (DashboardResolver::forUser).
		$this->dashResolver->method('forUser')->willReturnSelf();
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->adminTemplateService = $this->createMock(AdminTemplateService::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->config = $this->createMock(IConfig::class);
		$this->l10nFactory = $this->createMock(IFactory::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new DashboardService(
			stores: new DashboardStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				settingMapper: $this->settingMapper
			),
			builders: new DashboardBuilders(
				templateService: $this->templateService,
				dashboardFactory: new DashboardFactory(),
				dashResolver: $this->dashResolver,
				adminTemplateService: $this->adminTemplateService
			),
			structure: new DashboardStructure(
				treeService: $this->createMock(\OCA\LaunchPad\Service\DashboardTreeService::class),
				personalLayers: $this->createMock(PersonalLayerService::class),
				footerService: $this->createMock(\OCA\LaunchPad\Service\FooterService::class)
			),
			platform: new DashboardPlatform(
				groupManager: $this->groupManager,
				db: $this->db,
				config: $this->config,
				l10nFactory: $this->l10nFactory
			),
			outlets: new DashboardOutlets(
				logger: $this->logger
			)
		);
	}//end setUp()

	/**
	 * Build a Dashboard entity with the fields the resolver inspects.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param string $type The Dashboard::TYPE_* constant.
	 * @param string|null $groupId The group id (null for personal).
	 * @param int $isDefault The is_default flag (0 or 1).
	 * @param string|null $userId Owner user id for personal rows.
	 *
	 * @return Dashboard
	 */
	private function makeDashboard(
		string $uuid,
		string $type,
		?string $groupId,
		int $isDefault = 0,
		?string $userId = null,
	): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid($uuid);
		$dashboard->setType($type);
		$dashboard->setGroupId($groupId);
		$dashboard->setIsDefault($isDefault);
		if ($userId !== null) {
			$dashboard->setUserId($userId);
		}

		return $dashboard;
	}//end makeDashboard()

	/**
	 * Wire `getVisibleToUser` to return the supplied list. The resolver
	 * routes through `getVisibleToUser` which fans out to
	 * `AdminTemplateService::getUserGroupIdsFor` (REQ-TMPL-013 single
	 * source of truth for `IGroupManager`) + `DashboardMapper::findVisibleToUser`.
	 * Stub the routing helper + the mapper so the wiring stays exercised.
	 *
	 * @param string $userId The user id.
	 * @param array $visible The visible-to-user payload to return.
	 *
	 * @return void
	 */
	private function stubVisible(string $userId, array $visible): void {
		$this->adminTemplateService
			->method('getUserGroupIdsFor')
			->with(userId: $userId)
			->willReturn([]);
		$this->dashboardMapper
			->method('findVisibleToUser')
			->willReturn($visible);
	}//end stubVisible()

	/**
	 * REQ-DASH-018 step 1 (happy path): the chosen start dashboard
	 * resolves and is returned with the source attached by the
	 * visible-list builder.
	 *
	 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
	 *
	 * @return void
	 */
	public function testStep1HonoursChosenStartDashboard(): void {
		$personal = $this->makeDashboard('uuid-pref', Dashboard::TYPE_USER, null, 0, 'alice');
		$groupDefault = $this->makeDashboard(
			uuid: 'uuid-group-default',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: 'marketing',
			isDefault: 1
		);
		$this->stubVisible('alice', [
			['dashboard' => $groupDefault, 'source' => Dashboard::SOURCE_GROUP],
			['dashboard' => $personal, 'source' => Dashboard::SOURCE_USER],
		]);

		$this->config
			->method('getUserValue')
			->willReturnCallback(function ($uid, $app, $key, $default) {
				if ($key === DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY) {
					return 'uuid-pref';
				}
				if ($key === DashboardService::ACTIVE_DASHBOARD_UUID_PREF_KEY) {
					return 'uuid-group-default';
				}
				return $default;
			});

		// Pure read: never delete on a hit.
		$this->config->expects($this->never())->method('deleteUserValue');

		$result = $this->service->resolveActiveDashboard(
			userId: 'alice',
			primaryGroupId: 'marketing'
		);

		$this->assertNotNull($result);
		$this->assertSame('uuid-pref', $result['dashboard']->getUuid());
		$this->assertSame(Dashboard::SOURCE_USER, $result['source']);
	}//end testStep1HonoursChosenStartDashboard()

	/**
	 * A user whose chosen start page is their team's dashboard opens on it,
	 * although the default group has a dashboard with the slug `start` that is
	 * its default: `/apps/launchpad/start` opens what the root opens
	 * (REQ-PSP-004, REQ-DASH-018 step 1).
	 *
	 * @spec openspec/specs/dashboard-public-share/spec.md#requirement-a-signed-in-user-at-the-start-page-address-gets-their-own-start-page-req-psp-004
	 *
	 * @return void
	 */
	public function testAChosenTeamDashboardBeatsTheDefaultGroupStartPage(): void {
		$team = $this->makeDashboard(
			uuid: 'uuid-team',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: 'vergunningen'
		);
		$start = $this->makeDashboard(
			uuid: 'uuid-start',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: Dashboard::DEFAULT_GROUP_ID,
			isDefault: 1
		);
		$start->setSlug('start');
		$this->stubVisible('femke', [
			['dashboard' => $start, 'source' => Dashboard::SOURCE_DEFAULT],
			['dashboard' => $team, 'source' => Dashboard::SOURCE_GROUP],
		]);

		$this->config
			->method('getUserValue')
			->willReturnCallback(function ($uid, $app, $key, $default) {
				if ($key === DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY) {
					return 'uuid-team';
				}
				return $default;
			});

		$result = $this->service->resolveActiveDashboard(
			userId: 'femke',
			primaryGroupId: 'vergunningen'
		);

		$this->assertNotNull($result);
		$this->assertSame('uuid-team', $result['dashboard']->getUuid());
		$this->assertSame(Dashboard::SOURCE_GROUP, $result['source']);
	}//end testAChosenTeamDashboardBeatsTheDefaultGroupStartPage()

	/**
	 * A visible list the caller has read is used as is: the resolver reads
	 * no list of its own.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 *
	 * @return void
	 */
	public function testAVisibleListFromTheCallerIsNotReadAgain(): void {
		$vandaag = $this->makeDashboard(
			uuid: 'uuid-vandaag',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: Dashboard::DEFAULT_GROUP_ID,
			isDefault: 1
		);
		$this->dashboardMapper->expects($this->never())->method('findVisibleToUser');
		$this->config->method('getUserValue')->willReturnArgument(3);

		$result = $this->service->resolveActiveDashboard(
			userId: 'pieter',
			primaryGroupId: null,
			visible: [['dashboard' => $vandaag, 'source' => Dashboard::SOURCE_DEFAULT]]
		);

		$this->assertSame(expected: 'uuid-vandaag', actual: $result['dashboard']->getUuid());
	}//end testAVisibleListFromTheCallerIsNotReadAgain()

	/**
	 * REQ-DASH-018: the dashboard looked at last (`active_dashboard_uuid`)
	 * does not decide where launchpad opens. Without a chosen start
	 * dashboard the start page Vandaag (default-group default) wins, and
	 * the last-used pref is neither honoured nor cleared.
	 *
	 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
	 *
	 * @return void
	 */
	public function testLastUsedDashboardDoesNotWinOverTheStartPage(): void {
		$team = $this->makeDashboard(
			uuid: 'uuid-team',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: 'vergunningen'
		);
		$vandaag = $this->makeDashboard(
			uuid: 'uuid-vandaag',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: Dashboard::DEFAULT_GROUP_ID,
			isDefault: 1
		);
		$this->stubVisible(userId: 'pieter', visible: [
			['dashboard' => $team, 'source' => Dashboard::SOURCE_GROUP],
			['dashboard' => $vandaag, 'source' => Dashboard::SOURCE_DEFAULT],
		]);
		$this->config
			->method('getUserValue')
			->willReturnCallback(function ($uid, $app, $key, $default) {
				if ($key === DashboardService::ACTIVE_DASHBOARD_UUID_PREF_KEY) {
					return 'uuid-team';
				}
				if ($key === DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY) {
					return '';
				}
				return $default;
			});
		$this->config->expects($this->never())->method('deleteUserValue');

		$result = $this->service->resolveActiveDashboard(
			userId: 'pieter',
			primaryGroupId: null
		);

		$this->assertNotNull(actual: $result);
		$this->assertSame(expected: 'uuid-vandaag', actual: $result['dashboard']->getUuid());
		$this->assertSame(expected: Dashboard::SOURCE_DEFAULT, actual: $result['source']);
	}//end testLastUsedDashboardDoesNotWinOverTheStartPage()

	/**
	 * REQ-DASH-018 stale-pref: saved UUID is no longer visible — the
	 * resolver MUST silently delete the pref, log a warning, and continue
	 * down the chain (lands on step 2 in this fixture).
	 *
	 * @return void
	 */
	public function testStalePreferenceIsClearedAndChainContinues(): void {
		$groupDefault = $this->makeDashboard(
			uuid: 'uuid-group-default',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: 'marketing',
			isDefault: 1
		);
		$this->stubVisible('alice', [
			['dashboard' => $groupDefault, 'source' => Dashboard::SOURCE_GROUP],
		]);

		// The start dashboard (default key) is stale; the last-used key is
		// not read by the chain at all.
		$this->config
			->method('getUserValue')
			->willReturnCallback(function ($uid, $app, $key, $default) {
				if ($key === DashboardService::ACTIVE_DASHBOARD_UUID_PREF_KEY) {
					return '';
				}
				if ($key === DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY) {
					return 'stale-uuid';
				}
				return $default;
			});

		$this->config
			->expects($this->once())
			->method('deleteUserValue')
			->with('alice', Application::APP_ID, DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY);

		$this->logger
			->expects($this->once())
			->method('warning')
			->with(
				$this->stringContains(string: 'stale default_dashboard_uuid'),
				$this->callback(function ($context) {
					return ($context['uuid'] ?? null) === 'stale-uuid'
						&& ($context['user'] ?? null) === 'alice';
				})
			);

		$result = $this->service->resolveActiveDashboard(
			userId: 'alice',
			primaryGroupId: 'marketing'
		);

		$this->assertNotNull($result);
		$this->assertSame('uuid-group-default', $result['dashboard']->getUuid());
		$this->assertSame(Dashboard::SOURCE_GROUP, $result['source']);
	}//end testStalePreferenceIsClearedAndChainContinues()

	/**
	 * REQ-DASH-018 step 2 wins step 3: a primary-group default beats the
	 * default-group default.
	 *
	 * @return void
	 */
	public function testStep2GroupDefaultBeatsDefaultGroupDefault(): void {
		$groupDefault = $this->makeDashboard(
			uuid: 'uuid-engineering',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: 'engineering',
			isDefault: 1
		);
		$defaultGroupDefault = $this->makeDashboard(
			uuid: 'uuid-default',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: Dashboard::DEFAULT_GROUP_ID,
			isDefault: 1
		);

		$this->stubVisible('bob', [
			['dashboard' => $groupDefault,        'source' => Dashboard::SOURCE_GROUP],
			['dashboard' => $defaultGroupDefault, 'source' => Dashboard::SOURCE_DEFAULT],
		]);

		$this->config->method('getUserValue')->willReturn('');

		$result = $this->service->resolveActiveDashboard(
			userId: 'bob',
			primaryGroupId: 'engineering'
		);

		$this->assertNotNull($result);
		$this->assertSame('uuid-engineering', $result['dashboard']->getUuid());
		$this->assertSame(Dashboard::SOURCE_GROUP, $result['source']);
	}//end testStep2GroupDefaultBeatsDefaultGroupDefault()

	/**
	 * REQ-DASH-018 step 3: when the primary group has no group-default
	 * but the default group does, the default-group default is picked.
	 *
	 * @return void
	 */
	public function testStep3FallsThroughToDefaultGroupDefault(): void {
		$defaultGroupDefault = $this->makeDashboard(
			uuid: 'uuid-default',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: Dashboard::DEFAULT_GROUP_ID,
			isDefault: 1
		);

		$this->stubVisible('carol', [
			['dashboard' => $defaultGroupDefault, 'source' => Dashboard::SOURCE_DEFAULT],
		]);

		$this->config->method('getUserValue')->willReturn('');

		$result = $this->service->resolveActiveDashboard(
			userId: 'carol',
			primaryGroupId: 'support'
		);

		$this->assertNotNull($result);
		$this->assertSame('uuid-default', $result['dashboard']->getUuid());
		$this->assertSame(Dashboard::SOURCE_DEFAULT, $result['source']);
	}//end testStep3FallsThroughToDefaultGroupDefault()

	/**
	 * REQ-DASH-018 step 4: with no defaults set, the first group-shared
	 * row in the user's primary group wins.
	 *
	 * @return void
	 */
	public function testStep4FirstGroupSharedInPrimaryGroup(): void {
		$first = $this->makeDashboard(
			uuid: 'uuid-eng-first',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: 'engineering'
		);
		$second = $this->makeDashboard(
			uuid: 'uuid-eng-second',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: 'engineering'
		);
		$defaultRow = $this->makeDashboard(
			uuid: 'uuid-default-fallback',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: Dashboard::DEFAULT_GROUP_ID
		);

		$this->stubVisible('alice', [
			['dashboard' => $first,      'source' => Dashboard::SOURCE_GROUP],
			['dashboard' => $second,     'source' => Dashboard::SOURCE_GROUP],
			['dashboard' => $defaultRow, 'source' => Dashboard::SOURCE_DEFAULT],
		]);

		$this->config->method('getUserValue')->willReturn('');

		$result = $this->service->resolveActiveDashboard(
			userId: 'alice',
			primaryGroupId: 'engineering'
		);

		$this->assertNotNull($result);
		$this->assertSame('uuid-eng-first', $result['dashboard']->getUuid());
		$this->assertSame(Dashboard::SOURCE_GROUP, $result['source']);
	}//end testStep4FirstGroupSharedInPrimaryGroup()

	/**
	 * REQ-DASH-018 step 5: nothing in the primary group, no defaults
	 * anywhere — the first default-group dashboard wins.
	 *
	 * @return void
	 */
	public function testStep5FirstDefaultGroupDashboard(): void {
		$defaultRow = $this->makeDashboard(
			uuid: 'uuid-default-first',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: Dashboard::DEFAULT_GROUP_ID
		);

		$this->stubVisible('alice', [
			['dashboard' => $defaultRow, 'source' => Dashboard::SOURCE_DEFAULT],
		]);

		$this->config->method('getUserValue')->willReturn('');

		$result = $this->service->resolveActiveDashboard(
			userId: 'alice',
			primaryGroupId: 'orphan'
		);

		$this->assertNotNull($result);
		$this->assertSame('uuid-default-first', $result['dashboard']->getUuid());
		$this->assertSame(Dashboard::SOURCE_DEFAULT, $result['source']);
	}//end testStep5FirstDefaultGroupDashboard()

	/**
	 * REQ-DASH-018 step 6: only personal dashboards exist — pick the
	 * first one.
	 *
	 * @return void
	 */
	public function testStep6FirstPersonalDashboard(): void {
		$personal = $this->makeDashboard(
			uuid: 'uuid-mine',
			type: Dashboard::TYPE_USER,
			groupId: null,
			isDefault: 0,
			userId: 'alice'
		);

		$this->stubVisible('alice', [
			['dashboard' => $personal, 'source' => Dashboard::SOURCE_USER],
		]);

		$this->config->method('getUserValue')->willReturn('');

		$result = $this->service->resolveActiveDashboard(
			userId: 'alice',
			primaryGroupId: null
		);

		$this->assertNotNull($result);
		$this->assertSame('uuid-mine', $result['dashboard']->getUuid());
		$this->assertSame(Dashboard::SOURCE_USER, $result['source']);
	}//end testStep6FirstPersonalDashboard()

	/**
	 * REQ-DASH-018 step 7: no dashboards anywhere — null triggers the
	 * empty-state UI.
	 *
	 * @return void
	 */
	public function testStep7EmptyStateReturnsNull(): void {
		$this->stubVisible('alice', []);
		$this->config->method('getUserValue')->willReturn('');

		$result = $this->service->resolveActiveDashboard(
			userId: 'alice',
			primaryGroupId: null
		);

		$this->assertNull($result);
	}//end testStep7EmptyStateReturnsNull()

	/**
	 * REQ-DASH-018 — REQ-DASH-019 cross-cut: alice's saved pref points to
	 * a dashboard whose group she no longer belongs to. The visible-list
	 * therefore omits it; the resolver MUST silently clear the pref and
	 * fall through.
	 *
	 * @return void
	 */
	public function testCrossGroupPreferenceInvalidated(): void {
		// Visible list has only her current group's dashboards.
		$current = $this->makeDashboard(
			uuid: 'uuid-current',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: 'marketing'
		);
		$this->stubVisible('alice', [
			['dashboard' => $current, 'source' => Dashboard::SOURCE_GROUP],
		]);

		// The chosen start dashboard sits in a group she left.
		$this->config
			->method('getUserValue')
			->willReturnCallback(function ($uid, $app, $key, $default) {
				if ($key === DashboardService::ACTIVE_DASHBOARD_UUID_PREF_KEY) {
					return '';
				}
				if ($key === DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY) {
					return 'uuid-old-engineering';
				}
				return $default;
			});

		$this->config
			->expects($this->once())
			->method('deleteUserValue');
		$this->logger
			->expects($this->once())
			->method('warning');

		$result = $this->service->resolveActiveDashboard(
			userId: 'alice',
			primaryGroupId: 'marketing'
		);

		$this->assertNotNull($result);
		$this->assertSame('uuid-current', $result['dashboard']->getUuid());
	}//end testCrossGroupPreferenceInvalidated()

	/**
	 * REQ-DASH-018: stale-pref clear runs at most once per resolve call —
	 * the resolver pre-fetches the visible list once and indexes it once;
	 * the deleteUserValue call must never be issued more than once.
	 *
	 * @return void
	 */
	public function testStalePrefDeletedExactlyOncePerResolve(): void {
		$this->stubVisible('alice', []);
		// Only the start-dashboard key holds a (stale) value.
		$this->config
			->method('getUserValue')
			->willReturnCallback(function ($uid, $app, $key, $default) {
				if ($key === DashboardService::ACTIVE_DASHBOARD_UUID_PREF_KEY) {
					return '';
				}
				if ($key === DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY) {
					return 'stale';
				}
				return $default;
			});

		$this->config
			->expects($this->once())
			->method('deleteUserValue');

		$this->service->resolveActiveDashboard(
			userId: 'alice',
			primaryGroupId: null
		);
	}//end testStalePrefDeletedExactlyOncePerResolve()

	/**
	 * REQ-DASH-019: setActivePreference accepts arbitrary strings without
	 * validating against the dashboard table — the resolver's stale-pref
	 * path handles invalid UUIDs on next render.
	 *
	 * @return void
	 */
	public function testSetActivePreferenceAcceptsAnyUuid(): void {
		$this->config
			->expects($this->once())
			->method('setUserValue')
			->with(
				'alice',
				Application::APP_ID,
				DashboardService::ACTIVE_DASHBOARD_UUID_PREF_KEY,
				'does-not-exist'
			);
		$this->config->expects($this->never())->method('deleteUserValue');
		$this->dashboardMapper->expects($this->never())->method('findByUuid');

		$this->service->setActivePreference(
			userId: 'alice',
			uuid: 'does-not-exist'
		);
	}//end testSetActivePreferenceAcceptsAnyUuid()

	/**
	 * REQ-DASH-019: an empty-string UUID clears the preference (delete,
	 * not write of empty string) so the resolver falls through the chain
	 * from step 2 on the next read.
	 *
	 * @return void
	 */
	public function testSetActivePreferenceEmptyStringClears(): void {
		$this->config
			->expects($this->once())
			->method('deleteUserValue')
			->with(
				'alice',
				Application::APP_ID,
				DashboardService::ACTIVE_DASHBOARD_UUID_PREF_KEY
			);
		$this->config->expects($this->never())->method('setUserValue');

		$this->service->setActivePreference(
			userId: 'alice',
			uuid: ''
		);
	}//end testSetActivePreferenceEmptyStringClears()

	/**
	 * REQ-DASH-018 regression: getEffectiveDashboard (the API view
	 * resolver behind `GET /api/dashboard`) MUST honour the chosen
	 * start dashboard against the full visible set — including a
	 * group/default (showcase) dashboard whose `user_id` is NULL — so the
	 * view matches the landing URL that resolveActiveDashboard() produces.
	 * Previously it only consulted the legacy `is_active` column, 404'ing
	 * for showcase dashboards and leaving the view blank.
	 *
	 * @return void
	 */
	public function testGetEffectiveDashboardHonoursStartDashboardForGroupDashboard(): void {
		$showcase = $this->makeDashboard(
			uuid: 'uuid-showcase',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: Dashboard::DEFAULT_GROUP_ID
		);
		// The resolver loads placements by numeric id; give the showcase a
		// concrete id so the typed `findByDashboardId(int)` mock is satisfied.
		$showcase->setId(4242);
		$this->stubVisible('alice', [
			['dashboard' => $showcase, 'source' => Dashboard::SOURCE_DEFAULT],
		]);

		$this->config
			->method('getUserValue')
			->willReturnCallback(function ($uid, $app, $key, $default) {
				if ($key === DashboardService::ACTIVE_DASHBOARD_UUID_PREF_KEY) {
					return '';
				}
				if ($key === DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY) {
					return 'uuid-showcase';
				}
				return $default;
			});

		$expected = [
			'dashboard' => $showcase,
			'placements' => [],
			'permissionLevel' => 'view',
		];
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->dashResolver
			->method('buildResult')
			->with(dashboard: $showcase, placements: [])
			->willReturn($expected);

		// Must resolve via the preference, never fall through to the
		// personal-only legacy `is_active` lookup.
		$this->dashResolver->expects($this->never())->method('tryGetActiveDashboard');

		$result = $this->service->getEffectiveDashboard(userId: 'alice');

		$this->assertSame($expected, $result);
	}//end testGetEffectiveDashboardHonoursStartDashboardForGroupDashboard()

	/**
	 * Given the caller's visible list, the start dashboard resolves from
	 * it and the visible dashboards are not read again.
	 *
	 * @return void
	 */
	public function testGetEffectiveDashboardResolvesTheStartDashboardFromAGivenVisibleList(): void {
		$showcase = $this->makeDashboard(
			uuid: 'uuid-showcase',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: Dashboard::DEFAULT_GROUP_ID
		);
		$showcase->setId(4242);
		$this->dashboardMapper->expects($this->never())->method('findVisibleToUser');
		$this->stubPrefs(default: 'uuid-showcase', active: '');

		$expected = [
			'dashboard' => $showcase,
			'placements' => [],
			'permissionLevel' => 'view',
		];
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->dashResolver
			->method('buildResult')
			->with(dashboard: $showcase, placements: [])
			->willReturn($expected);

		$result = $this->service->getEffectiveDashboard(
			userId: 'alice',
			visible: [['dashboard' => $showcase, 'source' => Dashboard::SOURCE_DEFAULT]]
		);

		$this->assertSame(expected: $expected, actual: $result);
	}//end testGetEffectiveDashboardResolvesTheStartDashboardFromAGivenVisibleList()

	/**
	 * Without a chosen start dashboard, the group rung resolves the start
	 * page from the given visible list too, without reading it again.
	 *
	 * @return void
	 */
	public function testGetEffectiveDashboardResolvesTheGroupRungFromAGivenVisibleList(): void {
		$vandaag = $this->makeDashboard(
			uuid: 'uuid-vandaag',
			type: Dashboard::TYPE_GROUP_SHARED,
			groupId: Dashboard::DEFAULT_GROUP_ID,
			isDefault: 1
		);
		$vandaag->setId(4243);
		$this->dashboardMapper->expects($this->never())->method('findVisibleToUser');
		$this->stubPrefs(default: '', active: '');
		$expected = [
			'dashboard' => $vandaag,
			'placements' => [],
			'permissionLevel' => 'view',
		];
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->dashResolver->method('buildResult')->willReturn($expected);

		$result = $this->service->getEffectiveDashboard(
			userId: 'admin',
			visible: [['dashboard' => $vandaag, 'source' => Dashboard::SOURCE_DEFAULT]]
		);

		$this->assertSame(expected: 'uuid-vandaag', actual: $result['dashboard']->getUuid());
	}//end testGetEffectiveDashboardResolvesTheGroupRungFromAGivenVisibleList()

	/**
	 * Wire both preference keys.
	 *
	 * @param string $default The pinned default UUID.
	 * @param string $active  The last-used UUID.
	 *
	 * @return void
	 */
	private function stubPrefs(string $default, string $active): void {
		$this->config
			->method('getUserValue')
			->willReturnCallback(function ($uid, $app, $key, $fallback) use ($default, $active) {
				if ($key === DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY) {
					return $default;
				}
				if ($key === DashboardService::ACTIVE_DASHBOARD_UUID_PREF_KEY) {
					return $active;
				}
				return $fallback;
			});
	}//end stubPrefs()

	/**
	 * Run the private effective-dashboard chain.
	 *
	 * @return array|null
	 */
	private function resolveEffective(): ?array {
		return (new \ReflectionMethod(DashboardService::class, 'resolveEffectiveDashboard'))->invoke($this->service, 'alice');
	}//end resolveEffective()

	/**
	 * The pinned default beats the last-used preference when both are visible.
	 *
	 * @return void
	 */
	public function testEffectiveDashboardPinnedDefaultBeatsLastUsed(): void {
		$pinned = $this->makeDashboard(uuid: 'uuid-pin', type: Dashboard::TYPE_USER, groupId: null, userId: 'alice');
		$pinned->setId(1);
		$last = $this->makeDashboard(uuid: 'uuid-last', type: Dashboard::TYPE_USER, groupId: null, userId: 'alice');
		$last->setId(2);
		$this->stubVisible('alice', [
			['dashboard' => $last, 'source' => Dashboard::SOURCE_USER],
			['dashboard' => $pinned, 'source' => Dashboard::SOURCE_USER],
		]);
		$this->stubPrefs(default: 'uuid-pin', active: 'uuid-last');
		$this->placementMapper->expects($this->once())->method('findByDashboardId')->with(1)->willReturn([]);
		$this->dashResolver->method('buildResult')->willReturnCallback(
			static fn (Dashboard $dashboard, array $placements): array => ['built' => $dashboard->getUuid()]
		);
		$this->dashResolver->expects($this->never())->method('tryGetActiveDashboard');

		$this->assertSame(['built' => 'uuid-pin'], $this->resolveEffective());
	}//end testEffectiveDashboardPinnedDefaultBeatsLastUsed()

	/**
	 * An invisible start dashboard does NOT fall back to a visible
	 * last-used preference: `GET /api/dashboard` follows the page chain
	 * and goes on to the next rung (REQ-DASH-018).
	 *
	 * @spec openspec/specs/dashboards/spec.md#requirement-req-dash-018-active-dashboard-resolution-chain-multi-scope
	 *
	 * @return void
	 */
	public function testEffectiveDashboardIgnoresTheLastUsedPreference(): void {
		$last = $this->makeDashboard(uuid: 'uuid-last', type: Dashboard::TYPE_GROUP_SHARED, groupId: 'staff');
		$last->setId(2);
		$this->stubVisible(userId: 'alice', visible: [['dashboard' => $last, 'source' => Dashboard::SOURCE_GROUP]]);
		$this->stubPrefs(default: 'uuid-gone', active: 'uuid-last');
		$this->dashResolver->expects($this->never())->method('buildResult');
		$this->dashResolver->expects($this->never())->method('tryGetActiveDashboard');

		$this->assertNull(actual: $this->resolveEffective());
	}//end testEffectiveDashboardIgnoresTheLastUsedPreference()

	/**
	 * The spec's scenario "The start page wins over the last-used
	 * dashboard", on the API side: Pieter opened his own dashboard last
	 * (its `is_active` row), yet `GET /api/dashboard` answers Vandaag, as
	 * the page shell does. Before, the grid opened the last-used dashboard
	 * while the shell drew Vandaag.
	 *
	 * @spec openspec/specs/dashboards/spec.md#requirement-req-dash-018-active-dashboard-resolution-chain-multi-scope
	 *
	 * @return void
	 */
	public function testEffectiveDashboardStartPageBeatsTheLastUsedOwnDashboard(): void {
		$own = $this->makeDashboard(uuid: 'uuid-team', type: Dashboard::TYPE_USER, groupId: null, userId: 'alice');
		$own->setId(1);
		$own->setIsActive(1);
		$vandaag = $this->makeDashboard(uuid: 'uuid-vandaag', type: Dashboard::TYPE_GROUP_SHARED, groupId: Dashboard::DEFAULT_GROUP_ID, isDefault: 1);
		$vandaag->setId(2);
		$this->stubVisible(userId: 'alice', visible: [
			['dashboard' => $own, 'source' => Dashboard::SOURCE_USER],
			['dashboard' => $vandaag, 'source' => Dashboard::SOURCE_DEFAULT],
		]);
		$this->stubPrefs(default: '', active: 'uuid-team');
		$this->stubBuild();
		$this->dashResolver->expects($this->never())->method('tryGetActiveDashboard');

		$this->assertSame(expected: ['built' => 'uuid-vandaag'], actual: $this->resolveEffective());
		$this->assertSame(
			expected: 'uuid-vandaag',
			actual: (string)$this->service->resolveActiveDashboard(userId: 'alice', primaryGroupId: null)['dashboard']->getUuid(),
			message: 'Premise: the page shell opens the same dashboard.'
		);
	}//end testEffectiveDashboardStartPageBeatsTheLastUsedOwnDashboard()

	/**
	 * Step 2 on the API side: the primary group's default dashboard beats
	 * both the `default` group's and the user's own dashboard.
	 *
	 * @spec openspec/specs/dashboards/spec.md#requirement-req-dash-018-active-dashboard-resolution-chain-multi-scope
	 *
	 * @return void
	 */
	public function testEffectiveDashboardPrimaryGroupDefaultWins(): void {
		$own = $this->makeDashboard(uuid: 'uuid-own', type: Dashboard::TYPE_USER, groupId: null, userId: 'alice');
		$own->setId(1);
		$everyone = $this->makeDashboard(uuid: 'uuid-everyone', type: Dashboard::TYPE_GROUP_SHARED, groupId: Dashboard::DEFAULT_GROUP_ID, isDefault: 1);
		$everyone->setId(2);
		$engineering = $this->makeDashboard(uuid: 'uuid-eng', type: Dashboard::TYPE_GROUP_SHARED, groupId: 'engineering', isDefault: 1);
		$engineering->setId(3);
		$this->stubVisible(userId: 'alice', visible: [
			['dashboard' => $own, 'source' => Dashboard::SOURCE_USER],
			['dashboard' => $everyone, 'source' => Dashboard::SOURCE_DEFAULT],
			['dashboard' => $engineering, 'source' => Dashboard::SOURCE_GROUP],
		]);
		$this->adminTemplateService->method('resolvePrimaryGroup')->with(userId: 'alice')->willReturn('engineering');
		$this->stubPrefs(default: '', active: '');
		$this->stubBuild();

		$this->assertSame(expected: ['built' => 'uuid-eng'], actual: $this->resolveEffective());
	}//end testEffectiveDashboardPrimaryGroupDefaultWins()

	/**
	 * Step 6 on the API side: without any group dashboard the user's first
	 * personal dashboard opens, not the `is_active` (last-used) one.
	 *
	 * @spec openspec/specs/dashboards/spec.md#requirement-req-dash-018-active-dashboard-resolution-chain-multi-scope
	 *
	 * @return void
	 */
	public function testEffectiveDashboardFirstPersonalDashboardWithoutGroupDashboards(): void {
		$first = $this->makeDashboard(uuid: 'uuid-first', type: Dashboard::TYPE_USER, groupId: null, userId: 'alice');
		$first->setId(1);
		$last = $this->makeDashboard(uuid: 'uuid-last', type: Dashboard::TYPE_USER, groupId: null, userId: 'alice');
		$last->setId(2);
		$last->setIsActive(1);
		$this->stubVisible(userId: 'alice', visible: [
			['dashboard' => $first, 'source' => Dashboard::SOURCE_USER],
			['dashboard' => $last, 'source' => Dashboard::SOURCE_USER],
		]);
		$this->stubPrefs(default: '', active: 'uuid-last');
		$this->stubBuild();
		$this->dashResolver->expects($this->never())->method('tryGetActiveDashboard');
		$this->dashResolver->expects($this->never())->method('tryActivateExistingDashboard');

		$this->assertSame(expected: ['built' => 'uuid-first'], actual: $this->resolveEffective());
	}//end testEffectiveDashboardFirstPersonalDashboardWithoutGroupDashboards()

	/**
	 * Invisible preferences clear nothing on the API read and fall through
	 * to activating an owned dashboard outside the visible set.
	 *
	 * @return void
	 */
	public function testEffectiveDashboardInvisiblePrefsFallThroughToAnOwnedDashboard(): void {
		$this->stubVisible(userId: 'alice', visible: []);
		$this->stubPrefs(default: 'uuid-gone', active: 'uuid-also-gone');
		$this->config->expects($this->never())->method('deleteUserValue');
		$this->dashResolver->expects($this->never())->method('tryGetActiveDashboard');
		$this->dashResolver->method('tryActivateExistingDashboard')->with(userId: 'alice')->willReturn(['activated' => true]);

		$this->assertSame(expected: ['activated' => true], actual: $this->resolveEffective());
	}//end testEffectiveDashboardInvisiblePrefsFallThroughToAnOwnedDashboard()

	/**
	 * Without preferences or any visible dashboard an existing dashboard is activated.
	 *
	 * @return void
	 */
	public function testEffectiveDashboardWithoutPrefsActivatesAnExistingDashboard(): void {
		$this->stubVisible(userId: 'alice', visible: []);
		$this->stubPrefs(default: '', active: '');
		$this->dashResolver->method('tryActivateExistingDashboard')->with(userId: 'alice')->willReturn(['activated' => true]);

		$this->assertSame(expected: ['activated' => true], actual: $this->resolveEffective());
	}//end testEffectiveDashboardWithoutPrefsActivatesAnExistingDashboard()

	/**
	 * Build results as `['built' => <uuid>]`, placements empty.
	 *
	 * @return void
	 */
	private function stubBuild(): void {
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$this->dashResolver->method('buildResult')->willReturnCallback(
			static fn (Dashboard $dashboard, array $placements): array => ['built' => $dashboard->getUuid()]
		);
	}//end stubBuild()

}//end class
