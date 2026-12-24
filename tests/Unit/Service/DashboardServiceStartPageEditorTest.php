<?php

/**
 * DashboardService start page editor test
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

use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardBuilders;
use OCA\LaunchPad\Service\DashboardFactory;
use OCA\LaunchPad\Service\DashboardOutlets;
use OCA\LaunchPad\Service\DashboardPlatform;
use OCA\LaunchPad\Service\DashboardResolver;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardStores;
use OCA\LaunchPad\Service\DashboardStructure;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\FooterService;
use OCA\LaunchPad\Service\PersonalLayerService;
use OCA\LaunchPad\Service\RoleService;
use OCA\LaunchPad\Service\StartPageWidgetSeeds;
use OCA\LaunchPad\Service\TemplateService;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Who sets up the organisation's start page opens it editable: a Nextcloud
 * administrator or a holder of Launchpad's admin role (#3445).
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
#[CoversClass(\OCA\LaunchPad\Service\DashboardService::class)]
#[CoversClass(\OCA\LaunchPad\Service\StartPageWidgetSeeds::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardBuilders::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardLimits::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardOutlets::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardPlatform::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardStores::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardStructure::class)]
class DashboardServiceStartPageEditorTest extends TestCase {

	/**
	 * Nextcloud administrators and Launchpad admins edit the start page;
	 * anyone else, and no user at all, does not.
	 *
	 * @return void
	 */
	public function testAdministratorsAndLaunchpadAdminsEditTheStartPage(): void {
		$service = $this->service(withRoles: true);

		$this->assertTrue(condition: $service->mayEditStartPage(userId: 'admin'));
		$this->assertTrue(condition: $service->mayEditStartPage(userId: 'lpadmin'));
		$this->assertFalse(condition: $service->mayEditStartPage(userId: 'alice'));
		$this->assertFalse(condition: $service->mayEditStartPage(userId: ''));
	}//end testAdministratorsAndLaunchpadAdminsEditTheStartPage()

	/**
	 * Without the role service only Nextcloud administrators edit it.
	 *
	 * @return void
	 */
	public function testWithoutTheRoleServiceOnlyAdministratorsEdit(): void {
		$service = $this->service(withRoles: false);

		$this->assertTrue(condition: $service->mayEditStartPage(userId: 'admin'));
		$this->assertFalse(condition: $service->mayEditStartPage(userId: 'lpadmin'));
	}//end testWithoutTheRoleServiceOnlyAdministratorsEdit()

	/**
	 * The start page is the `default` group's dashboard with the slug
	 * `start`; another slug or group is not.
	 *
	 * @return void
	 */
	public function testTheStartPageIsTheDefaultGroupsStartSlug(): void {
		$this->assertTrue(condition: StartPageWidgetSeeds::isStartPage(dashboard: $this->dashboard(slug: 'start', groupId: 'default')));
		$this->assertFalse(condition: StartPageWidgetSeeds::isStartPage(dashboard: $this->dashboard(slug: 'start', groupId: 'sales')));
		$this->assertFalse(condition: StartPageWidgetSeeds::isStartPage(dashboard: $this->dashboard(slug: 'news', groupId: 'default')));
	}//end testTheStartPageIsTheDefaultGroupsStartSlug()

	/**
	 * A dashboard with the given slug and group.
	 *
	 * @param string $slug    The slug.
	 * @param string $groupId The group.
	 *
	 * @return Dashboard
	 */
	private function dashboard(string $slug, string $groupId): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setSlug($slug);
		$dashboard->setGroupId($groupId);

		return $dashboard;
	}//end dashboard()

	/**
	 * The service, where `admin` is a Nextcloud administrator and `lpadmin`
	 * holds Launchpad's admin role.
	 *
	 * @param bool $withRoles Whether the role service is wired.
	 *
	 * @return DashboardService
	 */
	private function service(bool $withRoles): DashboardService {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => $userId === 'admin');
		$roles = null;
		if ($withRoles === true) {
			$roles = $this->createMock(RoleService::class);
			$roles->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => $userId === 'lpadmin');
		}

		return new DashboardService(
			stores: new DashboardStores(
				dashboardMapper: $this->createMock(DashboardMapper::class),
				placementMapper: $this->createMock(WidgetPlacementMapper::class),
				settingMapper: $this->createMock(AdminSettingMapper::class)
			),
			builders: new DashboardBuilders(
				templateService: $this->createMock(TemplateService::class),
				dashboardFactory: new DashboardFactory(),
				dashResolver: $this->createMock(DashboardResolver::class),
				adminTemplateService: $this->createMock(AdminTemplateService::class)
			),
			structure: new DashboardStructure(
				treeService: $this->createMock(DashboardTreeService::class),
				personalLayers: $this->createMock(PersonalLayerService::class),
				footerService: $this->createMock(FooterService::class)
			),
			platform: new DashboardPlatform(
				groupManager: $groups,
				db: $this->createMock(IDBConnection::class),
				config: $this->createMock(IConfig::class),
				l10nFactory: $this->createMock(IFactory::class),
				roles: $roles
			),
			outlets: new DashboardOutlets(
				logger: $this->createMock(LoggerInterface::class)
			)
		);
	}//end service()
}//end class
