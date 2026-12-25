<?php

/**
 * ShippedTemplatePlatform
 *
 * The dashboard widget manager and the group manager of the shipped template service.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-templates/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\Dashboard\IManager;
use OCP\IGroupManager;

/**
 * The dashboard widget manager and the group manager of the shipped template service.
 *
 * @spec openspec/specs/admin-templates/spec.md
 */
class ShippedTemplatePlatform {
	/**
	 * Constructor.
	 *
	 * @param IManager                     $dashboardMgr   Nextcloud's dashboard widget registry.
	 * @param IGroupManager                $groupManager   Checks that a named group exists.
	 * @param DashboardWidgetRegistry|null $widgetRegistry Lists the widgets without loading them.
	 */
	public function __construct(
		public readonly IManager $dashboardMgr,
		public readonly IGroupManager $groupManager,
		private readonly ?DashboardWidgetRegistry $widgetRegistry=null,
	) {
	}//end __construct()

	/**
	 * The ids of the dashboard widgets registered for the current user.
	 *
	 * Read without `IManager::getWidgets()` where possible: that call runs
	 * load() on every widget, and load() adds each widget's script to the
	 * page being rendered. The workspace page reaches this through the
	 * setup status of its first load, so every widget's script (and the
	 * recommendations widget's own request) landed on a page that renders
	 * no Nextcloud dashboard.
	 *
	 * @return array<string, true> The registered widget ids, as keys.
	 *
	 * @spec openspec/specs/admin-templates/spec.md
	 */
	public function registeredWidgetIds(): array {
		$widgets = $this->widgetRegistry?->widgetsWithoutLoading() ?? $this->dashboardMgr->getWidgets();

		$ids = [];
		foreach ($widgets as $widget) {
			$ids[$widget->getId()] = true;
		}

		return $ids;
	}//end registeredWidgetIds()
}//end class
