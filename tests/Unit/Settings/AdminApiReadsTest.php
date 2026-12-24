<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the admin settings page carries for the API reads it makes as it mounts.
 *
 * @spec openspec/changes/archive/2026-12-12-admin-page-carries-its-first-reads/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace Unit\Settings;

use OCA\LaunchPad\Controller\AdminController;
use OCA\LaunchPad\Controller\AdminOrgNavigationController;
use OCA\LaunchPad\Controller\DashboardApiController;
use OCA\LaunchPad\Controller\PreferencesController;
use OCA\LaunchPad\Settings\AdminApiReads;
use OCA\LaunchPad\Settings\AdminPageAccess;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for {@see AdminApiReads}.
 */
#[CoversClass(\OCA\LaunchPad\Settings\AdminApiReads::class)]
#[CoversClass(\OCA\LaunchPad\Controller\CarriedApiRead::class)]
class AdminApiReadsTest extends TestCase {
	/** @var AdminController&MockObject */
	private AdminController $admin;

	/** @var AdminOrgNavigationController&MockObject */
	private AdminOrgNavigationController $orgNavigation;

	/** @var DashboardApiController&MockObject */
	private DashboardApiController $dashboards;

	/** @var PreferencesController&MockObject */
	private PreferencesController $preferences;

	/** @var AdminPageAccess&MockObject */
	private AdminPageAccess $access;

	/** @var list<string> The controllers the container was asked for. */
	private array $built = [];

	/**
	 * The controller actions, as doubles that answer 200.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->admin = $this->createMock(originalClassName: AdminController::class);
		$this->admin->method('getSettings')->willReturn(new JSONResponse(['status' => 'success', 'data' => ['allowUserDashboards' => true]]));
		$this->admin->method('getWizardState')->willReturn(new JSONResponse(['status' => 'success', 'data' => ['complete' => true]]));
		$this->admin->method('getFooterSettings')->willReturn(new JSONResponse(['status' => 'success', 'data' => ['contact' => '']]));
		$this->orgNavigation = $this->createMock(originalClassName: AdminOrgNavigationController::class);
		$this->orgNavigation->method('getOrgNavigation')->willReturn(new JSONResponse(['dashboardUuid' => 'd-1'], Http::STATUS_GONE));
		$this->dashboards = $this->createMock(originalClassName: DashboardApiController::class);
		$this->dashboards->method('listGroup')->willReturnCallback(
			static fn (string $groupId): JSONResponse => new JSONResponse(['group' => $groupId])
		);
		$this->preferences = $this->createMock(originalClassName: PreferencesController::class);
		$this->preferences->method('getPreference')->willReturnCallback(
			static fn (string $key): JSONResponse => new JSONResponse(['value' => (['admin-walkthrough-completed-version' => '1.2.0'][$key] ?? null)])
		);
		$this->access = $this->createMock(originalClassName: AdminPageAccess::class);
	}//end setUp()

	/**
	 * The builder under test, over a container that hands out the doubles.
	 *
	 * @return AdminApiReads The builder.
	 */
	private function reads(): AdminApiReads {
		$controllers = [
			AdminController::class => $this->admin,
			AdminOrgNavigationController::class => $this->orgNavigation,
			DashboardApiController::class => $this->dashboards,
			PreferencesController::class => $this->preferences,
		];
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($controllers): object {
				$this->built[] = $id;
				return $controllers[$id];
			}
		);

		return new AdminApiReads(container: $container, access: $this->access, logger: new NullLogger());
	}//end reads()

	/**
	 * The paths of the carried reads.
	 *
	 * @param array $reads The reads.
	 *
	 * @return list<string> Their paths.
	 */
	private static function paths(array $reads): array {
		return array_map(static fn (array $read): string => $read['path'], $reads);
	}//end paths()

	/**
	 * A viewer who holds the admin setting: all five reads are carried, with
	 * the endpoint's answer.
	 *
	 * @return void
	 */
	public function testAnAdministratorCarriesEveryFirstRead(): void {
		$this->access->method('allows')->willReturn(true);

		$reads = $this->reads()->firstLoad(configuredGroups: []);

		$this->assertSame(
			expected: [
				'/api/admin/settings',
				'/api/admin/setup-wizard/state',
				'/api/admin/footer-settings',
				'/api/admin/org-navigation',
				'/api/dashboards/group/default',
				'/api/preferences/admin-walkthrough-completed-version',
				'/api/preferences/admin-walkthrough-paused-version',
			],
			actual: self::paths(reads: $reads)
		);
		$this->assertSame(expected: ['status' => 'success', 'data' => ['allowUserDashboards' => true]], actual: $reads[0]['data']);
		$this->assertSame(expected: [], actual: $reads[0]['params']);
		$this->assertArrayNotHasKey(key: 'status', array: $reads[0]);
		// The former organisation menu's 410 travels with its answer.
		$this->assertSame(expected: Http::STATUS_GONE, actual: $reads[3]['status']);
		$this->assertSame(expected: ['dashboardUuid' => 'd-1'], actual: $reads[3]['data']);
		$this->assertSame(expected: ['value' => '1.2.0'], actual: $reads[5]['data']);
		$this->assertSame(expected: ['value' => null], actual: $reads[6]['data']);
	}//end testAnAdministratorCarriesEveryFirstRead()

	/**
	 * A viewer without the admin setting (an announcements delegate) carries
	 * neither the settings nor the wizard state: AdminController is not even
	 * built, as the route's `#[AuthorizedAdminSetting]` refuses before it.
	 *
	 * @return void
	 */
	public function testWithoutTheAdminSettingTheSettingsAndWizardStayOut(): void {
		$this->access->method('allows')->willReturn(false);
		$this->admin->expects($this->never())->method('getSettings');
		$this->admin->expects($this->never())->method('getWizardState');
		$this->admin->expects($this->never())->method('getFooterSettings');

		$reads = $this->reads()->firstLoad(configuredGroups: []);

		$this->assertNotContains(needle: '/api/admin/settings', haystack: self::paths(reads: $reads));
		$this->assertNotContains(needle: '/api/admin/setup-wizard/state', haystack: self::paths(reads: $reads));
		$this->assertNotContains(needle: AdminController::class, haystack: $this->built);
	}//end testWithoutTheAdminSettingTheSettingsAndWizardStayOut()

	/**
	 * A read the action refuses or that throws is left out, so the browser
	 * asks and meets the same answer.
	 *
	 * @return void
	 */
	public function testARefusedOrFailingReadIsLeftOut(): void {
		$this->access->method('allows')->willReturn(true);
		$this->admin = $this->createMock(originalClassName: AdminController::class);
		$this->admin->method('getSettings')->willThrowException(new RuntimeException('down'));
		$this->admin->method('getWizardState')->willReturn(new JSONResponse(['error' => 'Admin required'], Http::STATUS_FORBIDDEN));
		$this->orgNavigation = $this->createMock(originalClassName: AdminOrgNavigationController::class);
		$this->orgNavigation->method('getOrgNavigation')->willReturn(new JSONResponse(['message' => 'refused'], Http::STATUS_FORBIDDEN));

		$paths = self::paths(reads: $this->reads()->firstLoad(configuredGroups: []));

		$this->assertNotContains(needle: '/api/admin/settings', haystack: $paths);
		$this->assertNotContains(needle: '/api/admin/setup-wizard/state', haystack: $paths);
		$this->assertNotContains(needle: '/api/admin/org-navigation', haystack: $paths);
		$this->assertContains(needle: '/api/dashboards/group/default', haystack: $paths);
	}//end testARefusedOrFailingReadIsLeftOut()

	/**
	 * The group dashboards are read for the groups the page lists.
	 *
	 * @return void
	 */
	public function testTheCuratedGroupsAreReadWithDefaultFirst(): void {
		$this->access->method('allows')->willReturn(false);

		$paths = self::paths(reads: $this->reads()->firstLoad(configuredGroups: ['staff', 'sales team']));

		$this->assertSame(
			expected: ['/api/dashboards/group/default', '/api/dashboards/group/staff', '/api/dashboards/group/sales%20team'],
			actual: array_values(array_filter($paths, static fn (string $path): bool => str_starts_with($path, '/api/dashboards/group/')))
		);
	}//end testTheCuratedGroupsAreReadWithDefaultFirst()

	/**
	 * The page's group order: default first when missing, kept where it is otherwise.
	 *
	 * @return void
	 */
	public function testGroupIdsFollowThePage(): void {
		$this->assertSame(expected: ['default'], actual: AdminApiReads::groupIds(configured: []));
		$this->assertSame(expected: ['default', 'staff'], actual: AdminApiReads::groupIds(configured: ['staff']));
		$this->assertSame(expected: ['staff', 'default'], actual: AdminApiReads::groupIds(configured: ['staff', 'default']));
	}//end testGroupIdsFollowThePage()
}//end class
