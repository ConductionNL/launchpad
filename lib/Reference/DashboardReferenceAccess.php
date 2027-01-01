<?php

/**
 * DashboardReferenceAccess
 *
 * Reads the one dashboard a link names and answers whether the viewer
 * may see it.
 *
 * @category  Reference
 * @package   OCA\LaunchPad\Reference
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Reference;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\PublicShareMapper;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * One dashboard read per link, then the same rules the visible-dashboards
 * list applies: portal-only users and unpublished dashboards are filtered
 * by DashboardService, ownership, group reach and shares by
 * PermissionService.
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
 */
class DashboardReferenceAccess {
	/**
	 * Constructor.
	 *
	 * @param DashboardMapper   $dashboards   Reads the dashboard.
	 * @param DashboardService  $visibility   Portal-only and publication rules.
	 * @param PermissionService $permissions  Owner, group and share access.
	 * @param PublicShareMapper $publicShares The dashboard's public links.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboards,
		private readonly DashboardService $visibility,
		private readonly PermissionService $permissions,
		private readonly PublicShareMapper $publicShares,
	) {
	}//end __construct()

	/**
	 * The dashboard when the user may see it, otherwise null. A missing
	 * dashboard and a hidden one give the same null.
	 *
	 * @param string      $key    The dashboard uuid or numeric id.
	 * @param string|null $userId The viewer, null when nobody is signed in.
	 *
	 * @return Dashboard|null The readable dashboard.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function findReadable(string $key, ?string $userId): ?Dashboard {
		if ($userId === null || $userId === '') {
			return null;
		}

		$dashboard = $this->find(key: $key);
		if ($dashboard === null || $this->mayRead(dashboard: $dashboard, userId: $userId) === false) {
			return null;
		}

		return $dashboard;
	}//end findReadable()

	/**
	 * The dashboard when anyone may open it through an active public link
	 * without a password, otherwise null.
	 *
	 * @param string $key The dashboard uuid or numeric id.
	 *
	 * @return Dashboard|null The public dashboard.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-003-public-pages-resolve-only-public-dashboards
	 */
	public function findPublic(string $key): ?Dashboard {
		$dashboard = $this->find(key: $key);
		if ($dashboard === null) {
			return null;
		}

		foreach ($this->publicShares->findActiveByDashboardUuid(dashboardUuid: (string)$dashboard->getUuid()) as $share) {
			if ((string)$share->getPasswordHash() === '') {
				return $dashboard;
			}
		}

		return null;
	}//end findPublic()

	/**
	 * Read the dashboard by numeric id or by uuid.
	 *
	 * @param string $key The dashboard uuid or numeric id.
	 *
	 * @return Dashboard|null The dashboard, null when it does not exist.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	private function find(string $key): ?Dashboard {
		try {
			if (ctype_digit(text: $key) === true) {
				return $this->dashboards->find(id: (int)$key);
			}

			return $this->dashboards->findByUuid(uuid: $key);
		} catch (DoesNotExistException | MultipleObjectsReturnedException) {
			return null;
		}
	}//end find()

	/**
	 * Whether the user sees this dashboard in their visible set.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string    $userId    The viewer.
	 *
	 * @return bool True when the user may open it.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	private function mayRead(Dashboard $dashboard, string $userId): bool {
		return $this->visibility->passesVisibilityFilters(dashboard: $dashboard, userId: $userId) === true
			&& $this->permissions->resolveAccessLevel(userId: $userId, dashboard: $dashboard) !== null;
	}//end mayRead()
}//end class
