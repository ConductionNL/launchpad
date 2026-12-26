<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DashboardLimits;
use OCA\LaunchPad\Service\PortalUserPolicy;
use OCA\LaunchPad\Service\DashboardOutlets;
use OCA\LaunchPad\Service\DashboardPlatform;
use OCA\LaunchPad\Service\DashboardStructure;
use OCA\LaunchPad\Service\DashboardBuilders;
use OCA\LaunchPad\Service\DashboardStores;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardFactory;
use OCA\LaunchPad\Service\DashboardResolver;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\FooterService;
use OCA\LaunchPad\Service\PersonalLayerService;
use OCA\LaunchPad\Service\TemplateService;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * REQ-DASH-040: an admin template is never served as a live dashboard, from
 * EITHER chain: the page shell (`resolveActiveDashboard`) and
 * `GET /api/dashboard` (`getEffectiveDashboard`). An organisation or group
 * default is a normal group-shared dashboard, so what the page opens is what
 * the dashboard list shows. Every case asks both chains and holds the answers
 * against each other.
 *
 * The resolver is the real DashboardResolver.
 *
 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/dashboards/spec.md#requirement-req-dash-040-one-resolution-order-for-the-page-and-the-api
 */
class DashboardServiceNoTemplateRungTest extends TestCase {
	private const USER = 'sanne';

	/** @var array<int, Dashboard> Personal dashboards the user owns. */
	private array $owned = [];

	/** @var array<int, array{dashboard: Dashboard, source: string}> Group dashboards the user can see. */
	private array $groupDashboards = [];

	private ?Dashboard $template = null;

	private bool $allowPersonal = true;

	private string $primaryGroup = 'behandelaars';

	/** @var array<string, string> The user's preferences. */
	private array $prefs = [];

	private int $copiesMade = 0;

	private bool $portalOnly = false;

	private DashboardService $service;

	protected function setUp(): void {
		parent::setUp();

		$dashboardMapper = $this->createMock(DashboardMapper::class);
		$dashboardMapper->method('findByUserId')->willReturnCallback(fn (): array => $this->owned);
		$dashboardMapper->method('find')->willReturnCallback(
			function (int $id): Dashboard {
				if ($this->template !== null && $this->template->getId() === $id) {
					return $this->template;
				}
				throw new \OCP\AppFramework\Db\DoesNotExistException('none');
			}
		);
		$dashboardMapper->method('findVisibleToUser')->willReturnCallback(
			fn (): array => array_merge(
				array_map(
					static fn (Dashboard $d): array => ['dashboard' => $d, 'source' => Dashboard::SOURCE_USER],
					$this->owned
				),
				$this->groupDashboards
			)
		);
		$dashboardMapper->method('findActiveByUserId')->willReturnCallback(
			function (): Dashboard {
				foreach ($this->owned as $dashboard) {
					if ($dashboard->getIsActive() === 1) {
						return $dashboard;
					}
				}
				throw new \OCP\AppFramework\Db\DoesNotExistException('none');
			}
		);

		$placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$placementMapper->method('findByDashboardId')->willReturn([]);

		$settingMapper = $this->createMock(AdminSettingMapper::class);
		$settingMapper->method('getValue')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => $key === 'allow_user_dashboards'
				? $this->allowPersonal
				: $default
		);

		$templateService = $this->createMock(TemplateService::class);
		$templateService->method('createDashboardFromTemplate')->willReturnCallback(
			function (string $userId, Dashboard $template): Dashboard {
				$this->copiesMade++;
				$copy = new Dashboard();
				$copy->setId(100 + $this->copiesMade);
				$copy->setUuid('copy-' . $this->copiesMade);
				$copy->setType(Dashboard::TYPE_USER);
				$copy->setUserId($userId);
				$copy->setBasedOnTemplate($template->getId());
				$copy->setPermissionLevel($template->getPermissionLevel());
				$copy->setIsActive(1);
				$this->owned[] = $copy;
				return $copy;
			}
		);

		$adminTemplateService = $this->createMock(AdminTemplateService::class);
		$adminTemplateService->method('getUserGroupIdsFor')->willReturnCallback(fn (): array => [$this->primaryGroup]);
		$adminTemplateService->method('resolvePrimaryGroup')->willReturnCallback(fn (): string => $this->primaryGroup);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn ($uid, $app, $key, $default = ''): string => $this->prefs[$key] ?? (string)$default
		);
		$config->method('setUserValue')->willReturnCallback(
			function ($uid, $app, $key, $value): void {
				$this->prefs[$key] = (string)$value;
			}
		);

		$portal = $this->createMock(PortalUserPolicy::class);
		$portal->method('isPortalOnly')->willReturnCallback(fn (): bool => $this->portalOnly);

		$this->service = new DashboardService(
			stores: new DashboardStores(
				dashboardMapper: $dashboardMapper,
				placementMapper: $placementMapper,
				settingMapper: $settingMapper
			),
			builders: new DashboardBuilders(
				templateService: $templateService,
				dashboardFactory: new DashboardFactory(),
				dashResolver: new DashboardResolver(
					dashboardMapper: $dashboardMapper,
					placementMapper: $placementMapper,
					permissions: $this->createMock(PermissionService::class),
				),
				adminTemplateService: $adminTemplateService
			),
			structure: new DashboardStructure(
				treeService: $this->createMock(DashboardTreeService::class),
				personalLayers: $this->createMock(PersonalLayerService::class),
				footerService: $this->createMock(FooterService::class)
			),
			platform: new DashboardPlatform(
				groupManager: $this->createMock(IGroupManager::class),
				db: $this->createMock(IDBConnection::class),
				config: $config,
				l10nFactory: $this->createMock(IFactory::class)
			),
			outlets: new DashboardOutlets(
				logger: $this->createMock(LoggerInterface::class)
			),
			limits: new DashboardLimits(portalUsers: $portal)
		);
	}

	private function template(array $targetGroups): Dashboard {
		$template = new Dashboard();
		$template->setId(2);
		$template->setUuid('template-uuid');
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$template->setPermissionLevel(Dashboard::PERMISSION_ADD_ONLY);
		$template->setTargetGroupsArray($targetGroups);
		if ($targetGroups === []) {
			$template->setIsDefault(1);
		}
		return $template;
	}

	private function groupDashboard(string $uuid, string $groupId, int $isDefault): array {
		$dashboard = new Dashboard();
		$dashboard->setId(crc32($uuid) % 1000 + 500);
		$dashboard->setUuid($uuid);
		$dashboard->setType(Dashboard::TYPE_GROUP_SHARED);
		$dashboard->setGroupId($groupId);
		$dashboard->setIsDefault($isDefault);
		$source = Dashboard::SOURCE_GROUP;
		if ($groupId === Dashboard::DEFAULT_GROUP_ID) {
			$source = Dashboard::SOURCE_DEFAULT;
		}
		return ['dashboard' => $dashboard, 'source' => $source];
	}

	/** The dashboard everyone starts on, as SeedDefaultDashboard leaves it. */
	private function seedEveryoneDashboard(): void {
		$this->groupDashboards[] = $this->groupDashboard('seeded-everyone', Dashboard::DEFAULT_GROUP_ID, 1);
	}

	/**
	 * Ask the page shell, then the API, as one page load does.
	 *
	 * @return array{page: ?string, api: ?string, apiPermission: ?string}
	 */
	private function openLaunchpad(): array {
		$page = $this->service->resolveActiveDashboard(userId: self::USER, primaryGroupId: $this->primaryGroup);
		$api = $this->service->getEffectiveDashboard(userId: self::USER);

		return [
			'page' => $page === null ? null : (string)$page['dashboard']->getUuid(),
			'pageSource' => $page['source'] ?? null,
			'api' => $api === null ? null : (string)$api['dashboard']->getUuid(),
			'apiPermission' => $api['permissionLevel'] ?? null,
		];
	}

	/**
	 * A template that targets the user's group is not served: the group
	 * dashboard everyone shares opens, on the page and in the API alike.
	 */
	public function testAGroupTemplateIsNotServedTheSharedDashboardIs(): void {
		$this->seedEveryoneDashboard();
		$this->template = $this->template(['behandelaars']);

		$first = $this->openLaunchpad();

		self::assertSame('seeded-everyone', $first['page']);
		self::assertSame('seeded-everyone', $first['api'], 'the grid must load the dashboard the page chose');
		self::assertSame(0, $this->copiesMade, 'a read never copies a template');
		self::assertArrayNotHasKey(key: DashboardService::DEFAULT_DASHBOARD_UUID_PREF_KEY, array: $this->prefs);
	}

	/**
	 * The default template is not served either; the organisation default is.
	 */
	public function testTheDefaultTemplateIsNotServed(): void {
		$this->seedEveryoneDashboard();
		$this->template = $this->template([]);

		$first = $this->openLaunchpad();

		self::assertSame('seeded-everyone', $first['page']);
		self::assertSame('seeded-everyone', $first['api']);
		self::assertSame(0, $this->copiesMade);
	}

	/**
	 * The group default beats the organisation default, on both chains.
	 */
	public function testTheGroupDefaultBeatsTheOrganisationDefault(): void {
		$this->seedEveryoneDashboard();
		$this->groupDashboards[] = $this->groupDashboard('vandaag', 'behandelaars', 1);
		$this->template = $this->template([]);

		$first = $this->openLaunchpad();

		self::assertSame('vandaag', $first['page']);
		self::assertSame('vandaag', $first['api']);
	}

	/**
	 * With personal dashboards off the template is not shown view only either.
	 */
	public function testWithPersonalDashboardsOffNoTemplateIsShown(): void {
		$this->allowPersonal = false;
		$this->template = $this->template(['behandelaars']);

		$first = $this->openLaunchpad();

		self::assertNull($first['page']);
		self::assertNull($first['api']);
	}

	/**
	 * A user's own dashboard still opens when there is no shared one.
	 */
	public function testAnOwnedDashboardOpensWithoutASharedOne(): void {
		$own = new Dashboard();
		$own->setId(9);
		$own->setUuid('own');
		$own->setType(Dashboard::TYPE_USER);
		$own->setUserId(self::USER);
		$own->setIsActive(1);
		$this->owned[] = $own;
		$this->template = $this->template(['behandelaars']);

		$first = $this->openLaunchpad();

		self::assertSame('own', $first['page']);
		self::assertSame('own', $first['api']);
		self::assertSame(0, $this->copiesMade);
	}

	/**
	 * Without a configured group order the user's primary group is the
	 * sentinel; their group's default still beats the organisation default.
	 */
	public function testWithoutAGroupOrderTheGroupDefaultStillBeatsTheOrganisationDefault(): void {
		$this->primaryGroup = Dashboard::DEFAULT_GROUP_ID;
		$this->seedEveryoneDashboard();
		$this->groupDashboards[] = $this->groupDashboard('vandaag', 'behandelaars', 1);

		$first = $this->openLaunchpad();

		self::assertSame('vandaag', $first['page']);
		self::assertSame('vandaag', $first['api']);
	}

	/**
	 * A group dashboard that is not its group's default does not beat the
	 * organisation default.
	 */
	public function testANonDefaultGroupDashboardDoesNotBeatTheOrganisationDefault(): void {
		$this->primaryGroup = Dashboard::DEFAULT_GROUP_ID;
		$this->seedEveryoneDashboard();
		$this->groupDashboards[] = $this->groupDashboard('extra', 'behandelaars', 0);

		$first = $this->openLaunchpad();

		self::assertSame('seeded-everyone', $first['page']);
		self::assertSame('seeded-everyone', $first['api']);
	}

	/**
	 * REQ-DASH-041: a portal-only user gets no dashboard and no organisation
	 * default, from either chain.
	 */
	public function testAPortalOnlyUserGetsNoDashboard(): void {
		$this->seedEveryoneDashboard();
		$this->portalOnly = true;

		$first = $this->openLaunchpad();

		self::assertNull($first['page']);
		self::assertNull($first['api']);
	}

	/**
	 * REQ-DASH-041: the dashboard list offers a portal-only user nothing
	 * either, so the organisation default cannot be opened from the switcher.
	 */
	public function testAPortalOnlyUserIsOfferedNoDashboardInTheList(): void {
		$this->seedEveryoneDashboard();
		self::assertNotSame([], $this->service->getVisibleToUser(userId: self::USER));

		$this->portalOnly = true;

		self::assertSame([], $this->service->getVisibleToUser(userId: self::USER));
	}

	/**
	 * The default badge goes on what /apps/launchpad opens: the group
	 * default here, and nothing for a portal-only user.
	 */
	public function testTheStartUuidIsWhatThePageOpens(): void {
		$this->seedEveryoneDashboard();
		$this->groupDashboards[] = $this->groupDashboard('vandaag', 'behandelaars', 1);

		self::assertSame('vandaag', $this->service->getStartUuid(userId: self::USER));
		$this->portalOnly = true;
		self::assertSame('', $this->service->getStartUuid(userId: self::USER));
	}
}
