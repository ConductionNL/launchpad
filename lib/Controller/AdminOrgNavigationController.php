<?php

/**
 * AdminOrgNavigationController
 *
 * The former organisation menu endpoints. The menu is a Menu widget on a
 * dashboard now (menu-widget, REQ-MENU-013), so for one release
 * `GET /api/admin/org-navigation` and `PUT /api/admin/org-navigation`
 * answer 410 Gone with the dashboard the menu went to; then the routes go.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Service\OrgMenuMigration;
use OCA\LaunchPad\Service\RequestGuard;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The organisation menu endpoints that answer 410 Gone for one release.
 *
 * @spec openspec/changes/menu-widget/specs/navigation-editor-org/spec.md#requirement-req-onav-002-admin-read-api-with-group-filtering
 */
class AdminOrgNavigationController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest         $request    Inbound request.
	 * @param OrgMenuMigration $migration  What the migration to the Menu widget recorded.
	 * @param DashboardMapper  $dashboards The dashboard the menu went to, for its name.
	 * @param RequestGuard     $guard      The sign-in, action and administrator checks.
	 */
	public function __construct(
		IRequest $request,
		private readonly OrgMenuMigration $migration,
		private readonly DashboardMapper $dashboards,
		private readonly RequestGuard $guard,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The former tree read: 410 Gone with the dashboard the menu went to.
	 *
	 * @return JSONResponse 410 with `dashboardUuid`, `dashboardName` and `dashboardSlug`, or the refusal.
	 *
	 * @spec openspec/changes/menu-widget/specs/navigation-editor-org/spec.md#requirement-req-onav-002-admin-read-api-with-group-filtering
	 */
	#[NoAdminRequired]
	public function getOrgNavigation(): JSONResponse {
		return $this->guard->actionRefusal(action: 'admin-org-navigation.get-org-navigation') ?? $this->gone();
	}//end getOrgNavigation()

	/**
	 * The former tree write: 410 Gone with the dashboard the menu went to.
	 *
	 * @return JSONResponse 410 with `dashboardUuid`, `dashboardName` and `dashboardSlug`, or the refusal.
	 *
	 * @spec openspec/changes/menu-widget/specs/navigation-editor-org/spec.md#requirement-req-onav-003-admin-write-api-with-validation
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function updateOrgNavigation(): JSONResponse {
		return $this->guard->refusal() ?? $this->gone();
	}//end updateOrgNavigation()

	/**
	 * The 410 answer, naming the dashboard the migration placed the menu on
	 * ('' when nothing was migrated or the dashboard is gone).
	 *
	 * @return JSONResponse The 410 response.
	 */
	private function gone(): JSONResponse {
		$uuid = $this->migration->recorded()['dashboardUuid'];
		$name = '';
		$slug = '';
		if ($uuid !== '') {
			try {
				$dashboard = $this->dashboards->findByUuid(uuid: $uuid);
				$name      = (string) $dashboard->getName();
				$slug      = (string) $dashboard->getSlug();
			} catch (DoesNotExistException) {
				$uuid = '';
			}
		}

		return new JSONResponse(
			data: [
				'error'         => 'The organisation menu is now a Menu widget on a dashboard.',
				'dashboardUuid' => $uuid,
				'dashboardName' => $name,
				'dashboardSlug' => $slug,
			],
			statusCode: Http::STATUS_GONE
		);
	}//end gone()
}//end class
