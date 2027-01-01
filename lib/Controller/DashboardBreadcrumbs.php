<?php

/**
 * DashboardBreadcrumbs
 *
 * The breadcrumbs of a child dashboard as a viewer may see them.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboards/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;

/**
 * Hides the ancestors of a dashboard that the viewer may not see.
 *
 * @spec openspec/specs/dashboards/spec.md
 */
class DashboardBreadcrumbs {

	/**
	 * Constructor.
	 *
	 * @param DashboardTreeService $tree       Computes the trail of a dashboard.
	 * @param DashboardService     $dashboards Lists the dashboards a user may see.
	 */
	public function __construct(
		private readonly DashboardTreeService $tree,
		private readonly DashboardService $dashboards,
	) {
	}//end __construct()

	/**
	 * The breadcrumbs of a child dashboard, root to leaf. An ancestor the
	 * viewer may not see keeps its place but loses its uuid, name and slug,
	 * so the trail never leaks a hidden dashboard's name. A top-level
	 * dashboard has none.
	 *
	 * @param Dashboard $dashboard The dashboard being read.
	 * @param string $userId The reader.
	 *
	 * @return array<int, array<string, mixed>> The crumbs.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	public function visibleTo(Dashboard $dashboard, string $userId): array {
		$parent = $dashboard->getParentUuid();
		if ($parent === null || $parent === '') {
			return [];
		}

		$visible = $this->visibleUuids(userId: $userId);

		$crumbs = [];
		foreach ($this->tree->computeBreadcrumbs(uuid: (string)$dashboard->getUuid()) as $crumb) {
			$crumbs[] = self::crumbFor(crumb: $crumb, visible: $visible);
		}

		return $crumbs;
	}//end visibleTo()

	/**
	 * The UUIDs of every dashboard visible to a user, keyed for `isset()`.
	 *
	 * @param string $userId The viewing user.
	 *
	 * @return array<string, true> The visible UUIDs.
	 */
	private function visibleUuids(string $userId): array {
		$visible = [];
		foreach ($this->dashboards->getVisibleToUser(userId: $userId) as $entry) {
			$visible[(string)$entry['dashboard']->getUuid()] = true;
		}

		return $visible;
	}//end visibleUuids()

	/**
	 * One breadcrumb as the viewer may see it: as is when its dashboard is
	 * visible, otherwise a hidden placeholder.
	 *
	 * @param array<string, mixed> $crumb   The breadcrumb.
	 * @param array<string, true>  $visible The visible UUIDs.
	 *
	 * @return array<string, mixed> The breadcrumb to answer with.
	 */
	private static function crumbFor(array $crumb, array $visible): array {
		if (isset($visible[(string)($crumb['uuid'] ?? '')]) === true) {
			return $crumb + ['hidden' => false];
		}

		return ['uuid' => null, 'name' => null, 'slug' => null, 'hidden' => true];
	}//end crumbFor()
}//end class
