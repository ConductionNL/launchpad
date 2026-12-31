<?php

/**
 * WorkspaceInitialStateTest
 *
 * Covers the workspace initial state filled from the page controller's reads.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Controller;

use OCA\LaunchPad\Controller\PageDashboards;
use OCA\LaunchPad\Controller\PageSettingsSources;
use OCA\LaunchPad\Controller\PageSources;
use OCA\LaunchPad\Controller\ShellBootReads;
use OCA\LaunchPad\Controller\ViewerApps;
use OCA\LaunchPad\Controller\WorkspaceInitialState;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\InitialStateBuilder;
use OCA\LaunchPad\Service\PublicStartPage;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCA\LaunchPad\Service\SearchShortcutService;
use OCA\LaunchPad\Service\WidgetService;
use OCP\AppFramework\Services\IInitialState;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The dashboard reads and the reader's reads both land in the initial state.
 */
#[CoversClass(WorkspaceInitialState::class)]
#[UsesClass(InitialStateBuilder::class)]
#[UsesClass(PageSources::class)]
#[UsesClass(PageSettingsSources::class)]
#[UsesClass(PageDashboards::class)]
#[UsesClass(ShellBootReads::class)]
#[UsesClass(ViewerApps::class)]
#[UsesClass(\OCA\LaunchPad\Controller\MoreMenuFirstLoad::class)]
class WorkspaceInitialStateTest extends TestCase {
	/**
	 * Everything provided to the initial state, by key.
	 *
	 * @var array<string, mixed>
	 */
	private array $provided = [];

	/**
	 * Build the filler over a recording initial state.
	 *
	 * @return WorkspaceInitialState The filler under test.
	 */
	private function makeFiller(): WorkspaceInitialState {
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			function (string $key, mixed $value): void {
				$this->provided[$key] = $value;
			}
		);
		$dashboardService = $this->createMock(DashboardService::class);
		$dashboardService->method('getAllowUserDashboards')->willReturn(false);
		$shortcuts = $this->createMock(SearchShortcutService::class);
		$shortcuts->method('getShortcuts')->willReturn([['key' => 'g']]);

		return new WorkspaceInitialState(
			sources: new PageSources(
				initialState: $initialState,
				widgetService: $this->createMock(WidgetService::class),
				dashboards: new PageDashboards(dashboardService: $dashboardService),
				adminTemplateService: $this->createMock(AdminTemplateService::class)
			),
			userSession: $this->createMock(IUserSession::class),
			settings: new PageSettingsSources(
				roleFeaturePerm: $this->createMock(RoleFeaturePermissionService::class),
				treeService: $this->createMock(DashboardTreeService::class),
				logger: $this->createMock(LoggerInterface::class),
				adminSettingsService: $this->createMock(AdminSettingsService::class),
				publicStartPage: $this->createMock(PublicStartPage::class),
				urlGenerator: $this->createMock(IURLGenerator::class),
				searchShortcuts: $shortcuts
			),
			userId: 'ann'
		);
	}//end makeFiller()

	/**
	 * The reads a signed-in reader's page resolved.
	 *
	 * @return array<string, mixed>
	 */
	private function read(): array {
		return [
			'settings'       => ['pinnedCommunities' => ['t1'], 'filterTelemetryEnabled' => true],
			'widgets'        => [['id' => 'clock']],
			'allowedWidgets' => ['clock'],
			'routingGroup'   => ['id' => 'staff', 'name' => 'Staff'],
			'isAdmin'        => true,
			'activeState'    => ['activeDashboardId' => '7', 'dashboardSource' => 'group', 'deepLinkPath' => 'home'],
			'descriptors'    => ['group' => [['id' => 7]], 'user' => []],
			'visible'        => [],
			'active'         => null,
			'bootReads'      => null,
		];
	}//end read()

	/**
	 * The first-paint inputs of that page.
	 *
	 * @return array<string, mixed>
	 */
	private function inputs(): array {
		return [
			'customCss' => '.a{}',
			'apps'      => ['mail'],
			'timezone'  => 'Europe/Amsterdam',
			'firstLoad' => null,
			'apiReads'  => null,
		];
	}//end inputs()

	/**
	 * The dashboard part carries the widgets, group, admin flag and dashboards.
	 *
	 * @return void
	 */
	public function testTheDashboardReadsLandInTheInitialState(): void {
		$this->makeFiller()->apply(inputs: $this->inputs(), read: $this->read());

		self::assertSame([['id' => 'clock']], $this->provided['widgets']);
		self::assertSame('staff', $this->provided['primaryGroup']);
		self::assertSame('Staff', $this->provided['primaryGroupName']);
		self::assertTrue($this->provided['isAdmin']);
		self::assertSame('7', $this->provided['activeDashboardId']);
		self::assertSame('group', $this->provided['dashboardSource']);
		self::assertSame([['id' => 7]], $this->provided['groupDashboards']);
		self::assertSame('home', $this->provided['deepLinkPath']);
		self::assertSame(['t1'], $this->provided['pinnedCommunities']);
	}//end testTheDashboardReadsLandInTheInitialState()

	/**
	 * The reader part carries the custom CSS, apps, timezone and shortcuts.
	 *
	 * @return void
	 */
	public function testTheReaderReadsLandInTheInitialState(): void {
		$this->makeFiller()->apply(inputs: $this->inputs(), read: $this->read());

		self::assertSame('.a{}', $this->provided['customCss']);
		self::assertSame(['mail'], $this->provided['integrationApps']);
		self::assertSame('Europe/Amsterdam', $this->provided['userTimezone']);
		self::assertSame([['key' => 'g']], $this->provided['searchShortcuts']);
	}//end testTheReaderReadsLandInTheInitialState()
}//end class
