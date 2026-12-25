<?php

/**
 * DashboardService default grid columns test.
 *
 * A new dashboard takes the administrator's default grid columns when the
 * create names none (REQ-ASET-006).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/admin-settings/spec.md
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
use OCA\LaunchPad\Service\TemplateService;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The grid columns DashboardService hands the factory.
 */
class DashboardServiceDefaultGridColumnsTest extends TestCase {

	/**
	 * The grid columns the factory is asked for, given the stored default and the create options.
	 *
	 * @param mixed                $stored  The stored admin default.
	 * @param array<string, mixed> $options The create options.
	 *
	 * @return int|null The column count the factory received.
	 */
	private function columnsFor(mixed $stored, array $options = []): ?int {
		$settings = $this->createMock(AdminSettingMapper::class);
		$settings->method('getValue')->willReturn($stored);

		$received = null;
		$factory = $this->createMock(DashboardFactory::class);
		$factory->method('create')->willReturnCallback(
			static function (?string $userId, string $name, array $factoryOptions) use (&$received): Dashboard {
				$received = $factoryOptions['gridColumns'] ?? null;
				$dashboard = new Dashboard();
				$dashboard->setId(1);
				return $dashboard;
			}
		);
		$mapper = $this->createMock(DashboardMapper::class);
		$mapper->method('insert')->willReturnArgument(0);

		$service = new DashboardService(
			stores: new DashboardStores(
				dashboardMapper: $mapper,
				placementMapper: $this->createMock(WidgetPlacementMapper::class),
				settingMapper: $settings
			),
			builders: new DashboardBuilders(
				templateService: $this->createMock(TemplateService::class),
				dashboardFactory: $factory,
				dashResolver: $this->createMock(DashboardResolver::class),
				adminTemplateService: $this->createMock(AdminTemplateService::class)
			),
			structure: new DashboardStructure(
				treeService: $this->createMock(DashboardTreeService::class),
				personalLayers: $this->createMock(PersonalLayerService::class),
				footerService: $this->createMock(FooterService::class)
			),
			platform: new DashboardPlatform(
				groupManager: $this->createMock(IGroupManager::class),
				db: $this->createMock(IDBConnection::class),
				config: $this->createMock(IConfig::class),
				l10nFactory: $this->createMock(IFactory::class)
			),
			outlets: new DashboardOutlets(logger: $this->createMock(LoggerInterface::class))
		);
		$service->createDashboard(userId: 'alice', name: 'My Dashboard', options: $options);

		return $received;
	}//end columnsFor()

	/**
	 * The administrator's default applies when the create names no count.
	 *
	 * @return void
	 */
	public function testTheAdministratorsDefaultApplies(): void {
		$this->assertSame(expected: 8, actual: $this->columnsFor(stored: 8));
		$this->assertSame(expected: 6, actual: $this->columnsFor(stored: '6'));
	}//end testTheAdministratorsDefaultApplies()

	/**
	 * An explicit count wins over the default.
	 *
	 * @return void
	 */
	public function testAnExplicitCountWins(): void {
		$this->assertSame(expected: 12, actual: $this->columnsFor(stored: 8, options: ['gridColumns' => 12]));
	}//end testAnExplicitCountWins()

	/**
	 * An unset or unoffered default falls back to 12.
	 *
	 * @return void
	 */
	public function testAnUnusableDefaultFallsBackToTwelve(): void {
		$this->assertSame(expected: 12, actual: $this->columnsFor(stored: null));
		$this->assertSame(expected: 12, actual: $this->columnsFor(stored: 7));
	}//end testAnUnusableDefaultFallsBackToTwelve()
}//end class
