<?php

/**
 * Which placement of an announcement counts: the template's, the user's own copy or a shared one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Picks among the placements that share an announcement key.
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-003-record-an-idempotent-acknowledgement-receipt
 */
class PlacementChoice {

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper $dashboardMapper Dashboard lookups.
	 * @param UserDashboards  $userDashboards  The dashboards shared with a user.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-003-record-an-idempotent-acknowledgement-receipt
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly UserDashboards $userDashboards,
	) {
	}//end __construct()

	/**
	 * A dashboard by id, or null when the row has gone missing.
	 *
	 * @param int $id The dashboard id.
	 *
	 * @return Dashboard|null The dashboard or null.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-003-record-an-idempotent-acknowledgement-receipt
	 */
	public function findDashboard(int $id): ?Dashboard {
		try {
			return $this->dashboardMapper->find(id: $id);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end findDashboard()

	/**
	 * Pick the blueprint placement — the one on the admin template — from
	 * the set sharing an announcement key. Falls back to the first
	 * placement when none sits on a template (e.g. a single-user
	 * dashboard that never came from a template).
	 *
	 * @param WidgetPlacement[] $placements The placements sharing the key.
	 *
	 * @return WidgetPlacement The blueprint placement.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-003-record-an-idempotent-acknowledgement-receipt
	 */
	public function blueprint(array $placements): WidgetPlacement {
		return $this->templatePlacement(placements: $placements) ?? $placements[0];
	}//end blueprint()

	/**
	 * The placement that sits on an admin template, or null.
	 *
	 * @param WidgetPlacement[] $placements The placements sharing the key.
	 *
	 * @return WidgetPlacement|null The template placement.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-003-record-an-idempotent-acknowledgement-receipt
	 */
	public function templatePlacement(array $placements): ?WidgetPlacement {
		foreach ($placements as $placement) {
			$dashboard = $this->findDashboard(id: (int)$placement->getDashboardId());
			if ($dashboard !== null
				&& $dashboard->getType() === Dashboard::TYPE_ADMIN_TEMPLATE
			) {
				return $placement;
			}
		}

		return null;
	}//end templatePlacement()

	/**
	 * The placement on a dashboard the user owns, or null.
	 *
	 * @param WidgetPlacement[] $placements The placements sharing the key.
	 * @param string            $userId     The user.
	 *
	 * @return WidgetPlacement|null The user's copy.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-003-record-an-idempotent-acknowledgement-receipt
	 */
	public function ownCopy(array $placements, string $userId): ?WidgetPlacement {
		foreach ($placements as $placement) {
			if ($this->findDashboard(id: (int)$placement->getDashboardId())?->getUserId() === $userId) {
				return $placement;
			}
		}

		return null;
	}//end ownCopy()

	/**
	 * The placement on a personal dashboard shared with the user, or null.
	 *
	 * @param WidgetPlacement[] $placements The placements sharing the key.
	 * @param string            $userId     The share recipient.
	 *
	 * @return WidgetPlacement|null The shared placement.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-003-record-an-idempotent-acknowledgement-receipt
	 */
	public function sharedCopy(array $placements, string $userId): ?WidgetPlacement {
		$sharedIds = array_map(
			callback: static fn (Dashboard $dashboard): int => (int)$dashboard->getId(),
			array: $this->userDashboards->sharedWith(userId: $userId)
		);
		foreach ($placements as $placement) {
			if (in_array(needle: (int)$placement->getDashboardId(), haystack: $sharedIds, strict: true) === true) {
				return $placement;
			}
		}

		return null;
	}//end sharedCopy()
}//end class
