<?php

/**
 * Portal-only user: no workspace, no dashboard creation (REQ-DASH-041)
 *
 * A user who signs in to a portal only and opens /apps/launchpad by its
 * address gets the plain not-available page (no empty workspace with a
 * "Create my first dashboard" button and the tour), and the create
 * permission refuses them.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-8
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\PageController;
use OCA\LaunchPad\Controller\PageDashboards;
use OCA\LaunchPad\Controller\PageSettingsSources;
use OCA\LaunchPad\Controller\PageSources;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AccessPolicies;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\PortalUserPolicy;
use OCA\LaunchPad\Service\PublicStartPage;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCA\LaunchPad\Service\RoleService;
use OCA\LaunchPad\Service\SearchShortcutService;
use OCA\LaunchPad\Service\WidgetService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the portal-only refusals of the page and the create permission.
 */
class PortalOnlyNoWorkspaceTest extends TestCase {

	/**
	 * A portal policy that answers the given verdict.
	 *
	 * @param bool $portalOnly Whether the user is portal-only.
	 *
	 * @return PortalUserPolicy The policy.
	 */
	private function policy(bool $portalOnly): PortalUserPolicy {
		$policy = $this->createMock(originalClassName: PortalUserPolicy::class);
		$policy->method('isPortalOnly')->willReturn($portalOnly);

		return $policy;
	}//end policy()

	/**
	 * A page controller for user `resident` with the given portal policy.
	 *
	 * @param PortalUserPolicy $policy    The portal policy.
	 * @param DashboardService $dashboards The dashboard service.
	 *
	 * @return PageController The controller.
	 */
	private function controller(PortalUserPolicy $policy, DashboardService $dashboards): PageController {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('resident');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new class(
			request: $this->createMock(originalClassName: IRequest::class),
			sources: new PageSources(
				initialState: $this->createMock(originalClassName: IInitialState::class),
				widgetService: $this->createMock(originalClassName: WidgetService::class),
				dashboards: new PageDashboards(dashboardService: $dashboards),
				adminTemplateService: $this->createMock(originalClassName: AdminTemplateService::class)
			),
			userSession: $session,
			settings: new PageSettingsSources(
				roleFeaturePerm: $this->createMock(originalClassName: RoleFeaturePermissionService::class),
				treeService: $this->createMock(originalClassName: DashboardTreeService::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				adminSettingsService: $this->createMock(originalClassName: AdminSettingsService::class),
				publicStartPage: $this->createMock(originalClassName: PublicStartPage::class),
				urlGenerator: $this->createMock(originalClassName: IURLGenerator::class),
				searchShortcuts: $this->createMock(originalClassName: SearchShortcutService::class),
			),
			portalUsers: $policy
		) extends PageController {
			/**
			 * Nextcloud's asset registry is not loaded in a unit test.
			 *
			 * @param string $script The script.
			 *
			 * @return void
			 */
			protected function addAssets(string $script): void {
			}
		};
	}//end controller()

	/**
	 * A portal-only user opening the app by its address gets the
	 * not-available page, and no dashboard is read for them.
	 *
	 * @return void
	 */
	public function testAPortalOnlyUserGetsTheNotAvailablePage(): void {
		$dashboards = $this->createMock(originalClassName: DashboardService::class);
		$dashboards->expects($this->never())->method('getVisibleToUser');

		$response = $this->controller(policy: $this->policy(portalOnly: true), dashboards: $dashboards)->index();

		$this->assertSame(expected: 'not-available', actual: $response->getTemplateName());
		$this->assertSame(expected: TemplateResponse::RENDER_AS_USER, actual: $response->getRenderAs());
	}//end testAPortalOnlyUserGetsTheNotAvailablePage()

	/**
	 * A permission service with the given portal policy, where the role
	 * would otherwise allow creating.
	 *
	 * @param PortalUserPolicy|null $policy The portal policy.
	 *
	 * @return PermissionService The service.
	 */
	private function permissions(?PortalUserPolicy $policy): PermissionService {
		$roles = $this->createMock(originalClassName: RoleService::class);
		$roles->method('isViewer')->willReturn(false);
		$roles->method('isEditorOrHigher')->willReturn(true);

		return new PermissionService(
			dashboardMapper: $this->createMock(originalClassName: DashboardMapper::class),
			placementMapper: $this->createMock(originalClassName: WidgetPlacementMapper::class),
			settingMapper: $this->createMock(originalClassName: AdminSettingMapper::class),
			shareService: $this->createMock(originalClassName: DashboardShareService::class),
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			adminTemplateService: $this->createMock(originalClassName: AdminTemplateService::class),
			roleService: $roles,
			policies: new AccessPolicies(portalUsers: $policy),
		);
	}//end permissions()

	/**
	 * A portal-only user may create no dashboard; anyone else keeps what
	 * their role gives them.
	 *
	 * @return void
	 */
	public function testAPortalOnlyUserMayCreateNoDashboard(): void {
		$this->assertFalse(condition: $this->permissions(policy: $this->policy(portalOnly: true))->canCreateDashboard(userId: 'resident'));
		$this->assertTrue(condition: $this->permissions(policy: $this->policy(portalOnly: false))->canCreateDashboard(userId: 'staff'));
		$this->assertTrue(condition: $this->permissions(policy: null)->canCreateDashboard(userId: 'staff'));
	}//end testAPortalOnlyUserMayCreateNoDashboard()
}//end class
