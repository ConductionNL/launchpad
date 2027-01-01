<?php

/**
 * DashboardParentGuard
 *
 * The two checks that guard a dashboard re-parenting (REQ-DASH-028): the new
 * parent is not a descendant of the moving dashboard, and the moved subtree
 * stays within the depth cap. DashboardTreeService::validateParent() asks it.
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
 * @spec openspec/specs/dashboards/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;

/**
 * Cycle and depth checks for a dashboard move.
 *
 * @spec openspec/specs/dashboards/spec.md
 */
class DashboardParentGuard {

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper $dashboardMapper The dashboard mapper.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
	) {
	}//end __construct()

	/**
	 * Whether a UUID is missing or empty.
	 *
	 * @param string|null $uuid The UUID.
	 *
	 * @return bool True when null or empty.
	 */
	private function isBlank(string|null $uuid): bool {
		return $uuid === null || $uuid === '';
	}//end isBlank()

	/**
	 * Reject a parent that is a descendant of the moving dashboard
	 * (REQ-DASH-028).
	 *
	 * Walks the proposed parent's ancestor chain — if `$movingUuid`
	 * appears, the assignment would create a cycle. Also rejects the
	 * pathological case where the proposed parent is itself a known
	 * descendant of the moving dashboard.
	 *
	 * @param string|null $movingUuid The dashboard being re-parented.
	 * @param Dashboard $parent The proposed parent entity.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the parent is a descendant.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function assertNotDescendant(
		string|null $movingUuid,
		Dashboard $parent,
	): void {
		$parentUuid = $parent->getUuid();
		if ($this->isBlank(uuid: $movingUuid) === true || $this->isBlank(uuid: $parentUuid) === true) {
			return;
		}

		// Walk parent's ancestor chain — the moving uuid MUST NOT appear.
		$ancestors = $this->dashboardMapper->findAncestors(uuid: (string)$parentUuid);
		if ($this->containsUuid(dashboards: $ancestors, uuid: (string)$movingUuid) === true) {
			throw new InvalidArgumentException(message: DashboardTreeService::ERR_CYCLE_DETECTED);
		}

		// Also walk the moving dashboard's descendants — if the proposed
		// parent appears there, the assignment is a cycle on the other
		// side of the chain.
		$descendants = $this->dashboardMapper->findDescendants(ancestorUuid: (string)$movingUuid);
		if ($this->containsUuid(dashboards: $descendants, uuid: (string)$parentUuid) === true) {
			throw new InvalidArgumentException(message: DashboardTreeService::ERR_CYCLE_DETECTED);
		}
	}//end assertNotDescendant()

	/**
	 * Whether one of the dashboards has the UUID.
	 *
	 * @param Dashboard[] $dashboards The dashboards.
	 * @param string      $uuid       The UUID to look for.
	 *
	 * @return bool True when found.
	 */
	private function containsUuid(array $dashboards, string $uuid): bool {
		foreach ($dashboards as $dashboard) {
			if ($dashboard->getUuid() === $uuid) {
				return true;
			}
		}

		return false;
	}//end containsUuid()

	/**
	 * Reject a parent assignment that would push the resulting tree
	 * past {@see Dashboard::MAX_DEPTH} levels (REQ-DASH-028).
	 *
	 * The depth-after-attach is `parentDepth + 1 + movingSubtreeDepth`.
	 * `parentDepth` counts ancestors above the proposed parent;
	 * `movingSubtreeDepth` counts the deepest descendant under the
	 * dashboard being moved (0 when no descendants exist or no UUID
	 * supplied).
	 *
	 * @param string|null $movingUuid The dashboard being re-parented.
	 * @param Dashboard $parent The proposed parent entity.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the cap would be exceeded.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function assertDepthWithinCap(
		string|null $movingUuid,
		Dashboard $parent,
	): void {
		$parentUuid = $parent->getUuid();
		if ($this->isBlank(uuid: $parentUuid) === true) {
			return;
		}

		$parentDepth = (count(
			$this->dashboardMapper->findAncestors(
				uuid: (string)$parentUuid
			)
		) + 1);

		// Layout once the move lands:
		// parentDepth (ancestors of parent + parent itself)
		// + 1 (the moving dashboard slotted as child)
		// + movingSubtreeDepth (deepest descendant below the moving row).
		$finalDepth = ($parentDepth + 1 + $this->movingSubtreeDepth(movingUuid: $movingUuid));

		if ($finalDepth > Dashboard::MAX_DEPTH) {
			throw new InvalidArgumentException(
				message: DashboardTreeService::ERR_MAX_DEPTH
			);
		}
	}//end assertDepthWithinCap()

	/**
	 * The depth of the subtree below the moving dashboard; 0 on create.
	 *
	 * @param string|null $movingUuid The dashboard being re-parented, or null.
	 *
	 * @return int The subtree depth.
	 */
	private function movingSubtreeDepth(string|null $movingUuid): int {
		if ($this->isBlank(uuid: $movingUuid) === true) {
			return 0;
		}

		return $this->measureSubtreeDepth(rootUuid: (string)$movingUuid);
	}//end movingSubtreeDepth()

	/**
	 * Measure the depth of the subtree rooted at `$rootUuid`.
	 *
	 * Returns 0 when the root has no children, 1 when it has children
	 * but no grandchildren, etc.
	 *
	 * @param string $rootUuid The subtree root UUID.
	 *
	 * @return int The maximum descendant depth (0 when no descendants).
	 */
	private function measureSubtreeDepth(string $rootUuid): int {
		$maxDepth = 0;
		$frontier = [['uuid' => $rootUuid, 'depth' => 0]];

		while ($frontier !== []) {
			$next = [];
			foreach ($frontier as $entry) {
				foreach ($this->childEntries(entry: $entry) as $childEntry) {
					$maxDepth = max($maxDepth, $childEntry['depth']);
					if ($childEntry['depth'] < Dashboard::MAX_DEPTH) {
						$next[] = $childEntry;
					}
				}
			}

			$frontier = $next;
		}

		return $maxDepth;
	}//end measureSubtreeDepth()

	/**
	 * The frontier entries of the children of one entry: their UUID and
	 * depth. Children without a UUID are left out.
	 *
	 * @param array{uuid: string, depth: int} $entry The parent entry.
	 *
	 * @return list<array{uuid: string, depth: int}> The child entries.
	 */
	private function childEntries(array $entry): array {
		$entries = [];
		foreach ($this->dashboardMapper->findByParent(parentUuid: $entry['uuid']) as $child) {
			$childUuid = $child->getUuid();
			if ($this->isBlank(uuid: $childUuid) === false) {
				$entries[] = ['uuid' => (string)$childUuid, 'depth' => ($entry['depth'] + 1)];
			}
		}

		return $entries;
	}//end childEntries()
}//end class
