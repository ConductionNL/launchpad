<?php

/**
 * DashboardTreeService
 *
 * Builds and validates the dashboard hierarchy added by REQ-DASH-023..030.
 * Owns cycle detection, depth enforcement, slug uniqueness, path
 * resolution, breadcrumb computation, and the cascade-delete walker.
 *
 * Per the design doc, the service uses adjacency-list traversal — at the
 * pinned depth cap of 5 (root + 4 descendants) a cycle/depth check is at
 * most 4 ancestor reads and a path resolve at most 5 child reads.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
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

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;

/**
 * Service that owns the dashboard tree contract.
 *
 * @spec openspec/specs/dashboards/spec.md
 */
class DashboardTreeService {
	/**
	 * Error message returned when a parent UUID does not resolve.
	 *
	 * @var string
	 */
	public const ERR_PARENT_NOT_FOUND = 'Parent dashboard not found';

	/**
	 * Error message returned when a parent assignment would create a
	 * cycle (REQ-DASH-028).
	 *
	 * @var string
	 */
	public const ERR_CYCLE_DETECTED = 'Setting this parent would create a cycle';

	/**
	 * Error message returned when an assignment would exceed the depth
	 * cap of {@see Dashboard::MAX_DEPTH} (REQ-DASH-028).
	 *
	 * @var string
	 */
	public const ERR_MAX_DEPTH = 'Cannot exceed maximum tree depth of 5 levels';

	/**
	 * Error message returned when a slug collides with an existing
	 * sibling (REQ-DASH-024).
	 *
	 * @var string
	 */
	public const ERR_SLUG_TAKEN = 'Slug must be unique among siblings';

	/**
	 * Error message returned when a delete would cascade into children
	 * but the caller did not supply `?cascade=true` (REQ-DASH-030).
	 *
	 * @var string
	 */
	public const ERR_HAS_CHILDREN = 'Dashboard has children. Use ?cascade=true to delete the subtree.';

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper $dashboardMapper The dashboard mapper.
	 * @param WidgetPlacementMapper $placementMapper The placement mapper
	 *                                               (used by the cascade
	 *                                               walker —
	 *                                               REQ-DASH-005 cascade
	 *                                               is reused).
	 * @param IDBConnection $db DB connection used by
	 *                          the cascade-delete
	 *                          transaction
	 *                          (REQ-DASH-030).
	 * @param IEventDispatcher|null $eventDispatcher Event dispatcher for
	 *                                               DashboardDeletedEvent.
	 *                                               Nullable for
	 *                                               backwards- compat
	 *                                               with existing test
	 *                                               doubles.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly IDBConnection $db,
		private readonly ?IEventDispatcher $eventDispatcher = null,
	) {
	}//end __construct()

	/**
	 * Validate that a proposed parent assignment is acceptable.
	 *
	 * Combines cycle prevention (REQ-DASH-028 — `$newParentUuid` MUST NOT
	 * be the dashboard itself or any of its descendants) and depth
	 * enforcement (the resulting depth MUST NOT exceed
	 * {@see Dashboard::MAX_DEPTH}). Pass `null` for `$movingUuid` when
	 * creating a new dashboard (no descendants exist yet).
	 *
	 * @param string|null $movingUuid The dashboard being re-parented,
	 *                                or NULL on create.
	 * @param string|null $newParentUuid The proposed parent UUID, or NULL
	 *                                   for a root-level placement.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the parent does not exist,
	 *                                  the assignment would create a
	 *                                  cycle, or the resulting depth
	 *                                  exceeds the cap.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function validateParent(
		string|null $movingUuid,
		string|null $newParentUuid,
	): void {
		if (self::isBlank(uuid: $newParentUuid) === true) {
			// Root-level placement is always legal.
			return;
		}

		if ($movingUuid !== null && $movingUuid === $newParentUuid) {
			// Self-parent is the trivial cycle case.
			throw new InvalidArgumentException(
				message: self::ERR_CYCLE_DETECTED
			);
		}

		$parent = $this->findParent(parentUuid: (string)$newParentUuid);

		$guard = new DashboardParentGuard(dashboardMapper: $this->dashboardMapper);
		$guard->assertNotDescendant(
			movingUuid: $movingUuid,
			parent: $parent
		);

		$guard->assertDepthWithinCap(
			movingUuid: $movingUuid,
			parent: $parent
		);
	}//end validateParent()

	/**
	 * The proposed parent dashboard.
	 *
	 * @param string $parentUuid The proposed parent UUID.
	 *
	 * @return Dashboard The parent.
	 *
	 * @throws InvalidArgumentException When no dashboard has that UUID.
	 */
	private function findParent(string $parentUuid): Dashboard {
		try {
			return $this->dashboardMapper->findByUuid(
				uuid: $parentUuid
			);
		} catch (DoesNotExistException) {
			throw new InvalidArgumentException(
				message: self::ERR_PARENT_NOT_FOUND
			);
		}
	}//end findParent()

	/**
	 * Whether a UUID is missing: null or empty.
	 *
	 * @param string|null $uuid The UUID.
	 *
	 * @return bool True when null or empty.
	 */
	private static function isBlank(string|null $uuid): bool {
		return $uuid === null || $uuid === '';
	}//end isBlank()

	/**
	 * Validate that a slug is unique within its parent scope.
	 *
	 * REQ-DASH-024 — siblings sharing the same `parent_uuid` MUST have
	 * distinct slugs. The check is a single mapper query — the unique
	 * index on `(parent_uuid, slug)` is the cross-driver fallback.
	 *
	 * @param string|null $parentUuid The parent UUID (NULL for root).
	 * @param string $slug The proposed slug.
	 * @param string|null $excludeUuid UUID to exclude from the check
	 *                                 (used on update to allow the row
	 *                                 to keep its current slug).
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the slug is already in use.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function validateSlugUnique(
		?string $parentUuid,
		string $slug,
		?string $excludeUuid = null,
	): void {
		$existing = $this->dashboardMapper->findChildBySlug(
			parentUuid: $parentUuid,
			slug: $slug
		);

		if ($existing === null) {
			return;
		}

		if ($excludeUuid !== null && $existing->getUuid() === $excludeUuid) {
			return;
		}

		throw new InvalidArgumentException(
			message: self::ERR_SLUG_TAKEN
		);
	}//end validateSlugUnique()

	/**
	 * Compute the slash-joined slug path from root to the given UUID
	 * (REQ-DASH-025).
	 *
	 * Returns `/marketing/campaigns/q1` for a 3-deep dashboard. Empty
	 * segments (rows with NULL slug) are skipped — the caller can detect
	 * unaddressable rows by comparing depth in {@see self::computeBreadcrumbs()}
	 * against the path segments.
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return string The leading-slash path.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function computePath(string $uuid): string {
		$breadcrumbs = $this->computeBreadcrumbs(uuid: $uuid);

		$segments = [];
		foreach ($breadcrumbs as $crumb) {
			$slug = ($crumb['slug'] ?? null);
			if (is_string($slug) === true && $slug !== '') {
				$segments[] = $slug;
			}
		}

		if ($segments === []) {
			return '';
		}

		return '/' . implode('/', $segments);
	}//end computePath()

	/**
	 * Compute the breadcrumbs for a dashboard (REQ-DASH-025).
	 *
	 * Returns an ordered list root → leaf where each entry is
	 * `{uuid, name, slug}`. The leaf is the dashboard itself; an empty
	 * array means the UUID does not resolve.
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return array<int, array{uuid: ?string, name: ?string, slug: ?string}>
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function computeBreadcrumbs(string $uuid): array {
		try {
			$leaf = $this->dashboardMapper->findByUuid(uuid: $uuid);
		} catch (DoesNotExistException) {
			return [];
		}

		$crumbs = [];
		foreach ($this->dashboardMapper->findAncestors(uuid: $uuid) as $ancestor) {
			$crumbs[] = [
				'uuid' => $ancestor->getUuid(),
				'name' => $ancestor->getName(),
				'slug' => $ancestor->getSlug(),
			];
		}

		$crumbs[] = [
			'uuid' => $leaf->getUuid(),
			'name' => $leaf->getName(),
			'slug' => $leaf->getSlug(),
		];

		return $crumbs;
	}//end computeBreadcrumbs()

	/**
	 * Resolve a slug-chain path to a dashboard (REQ-DASH-027).
	 *
	 * Walks the segments left-to-right starting at root. Trailing slash
	 * is ignored; comparison is case-insensitive (the mapper folds the
	 * query side, the caller folds the slug side). Returns `null` when
	 * any segment fails to resolve.
	 *
	 * @param string $path The slash-joined slug chain (with or without
	 *                     leading/trailing slash).
	 *
	 * @return Dashboard|null The dashboard at the path, or NULL on miss.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function resolvePath(string $path): ?Dashboard {
		$segments = $this->splitPath(path: $path);
		if ($segments === []) {
			return null;
		}

		$cursor = null;
		$cursorUuid = null;
		foreach ($segments as $segment) {
			$cursor = $this->dashboardMapper->findChildBySlug(
				parentUuid: $cursorUuid,
				slug: $segment
			);

			if ($cursor === null) {
				return null;
			}

			$cursorUuid = $cursor->getUuid();
		}

		return $cursor;
	}//end resolvePath()

	/**
	 * Build a nested tree from the given root parent UUID.
	 *
	 * Used by the `/api/dashboards/tree` endpoint (REQ-DASH-026). Each
	 * node is `{uuid, name, slug, sortOrder, children}`. Children are
	 * sorted by the mapper (`sort_order` ASC, `name` ASC) so the tree
	 * matches REQ-DASH-029 ordering.
	 *
	 * Pass `null` for `$parentUuid` to build the full visible-roots tree.
	 *
	 * @param string|null $parentUuid The parent UUID (NULL ⇒ roots).
	 * @param int $depth Internal recursion depth — capped at
	 *                   {@see Dashboard::MAX_DEPTH} as a
	 *                   belt-and-braces guard against
	 *                   pre-existing malformed cycles.
	 *
	 * @return array<int, array{uuid: ?string, name: ?string, slug: ?string, sortOrder: int, children: array}>
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function buildTree(
		string|null $parentUuid,
		int $depth = 0,
	): array {
		if ($depth >= Dashboard::MAX_DEPTH) {
			return [];
		}

		$nodes = [];
		$children = $this->dashboardMapper->findByParent(
			parentUuid: $parentUuid
		);

		foreach ($children as $child) {
			$nodes[] = self::treeNode(
				child: $child,
				children: $this->childTree(child: $child, depth: $depth)
			);
		}

		return $nodes;
	}//end buildTree()

	/**
	 * The subtree below a child at the given depth; none for a child
	 * without a UUID.
	 *
	 * @param Dashboard $child The child dashboard.
	 * @param int       $depth The depth of the child's level.
	 *
	 * @return array<int, array{uuid: ?string, name: ?string, slug: ?string, sortOrder: int, children: array}>
	 */
	private function childTree(Dashboard $child, int $depth): array {
		$childUuid = $child->getUuid();
		if (self::isBlank(uuid: $childUuid) === true) {
			return [];
		}

		return $this->buildTree(
			parentUuid: $childUuid,
			depth: ($depth + 1)
		);
	}//end childTree()

	/**
	 * One tree node: the dashboard's identity and its children.
	 *
	 * @param Dashboard $child    The dashboard.
	 * @param array     $children The nodes below it.
	 *
	 * @return array{uuid: ?string, name: ?string, slug: ?string, sortOrder: int, children: array}
	 */
	private static function treeNode(Dashboard $child, array $children): array {
		return [
			'uuid' => $child->getUuid(),
			'name' => $child->getName(),
			'slug' => $child->getSlug(),
			'sortOrder' => (int)$child->getSortOrder(),
			'children' => $children,
		];
	}//end treeNode()

	/**
	 * Build the full tree of root-level dashboards.
	 *
	 * @return array<int, array{uuid: ?string, name: ?string, slug: ?string, sortOrder: int, children: array}>
	 *
	 * @deprecated Use getFilteredTree() for user-facing endpoints to avoid
	 *             cross-user enumeration (C1 fix, REQ-PERM-001). Kept for
	 *             admin-only internal usage.
	 * @spec       openspec/specs/dashboards/spec.md
	 */
	public function getFullTree(): array {
		return $this->buildTree(parentUuid: null);
	}//end getFullTree()

	/**
	 * Build a nested tree limited to the caller's visible dashboards.
	 *
	 * C1 fix (REQ-DASH-026 + REQ-PERM-001): every node is included ONLY
	 * when its UUID appears in `$visibleUuids`. Nodes the caller cannot
	 * see are omitted; their children are also omitted (a hidden parent
	 * means the full sub-tree is inaccessible).
	 *
	 * @param array<string, bool> $visibleUuids Map of UUID ⇒ true for dashboards
	 *                                          the caller may see (from
	 *                                          DashboardService::getVisibleToUser).
	 *
	 * @return array<int, array{uuid: ?string, name: ?string, slug: ?string, sortOrder: int, children: array}>
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function getFilteredTree(array $visibleUuids): array {
		return $this->buildFilteredTree(
			level: new TreeLevel(parentUuid: null, depth: 0),
			visibleUuids: $visibleUuids
		);
	}//end getFilteredTree()

	/**
	 * Internal recursive helper for getFilteredTree().
	 *
	 * @param TreeLevel           $level        The parent and depth of this level.
	 * @param array<string, bool> $visibleUuids Allowed UUID map.
	 *
	 * @return array<int, array{uuid: ?string, name: ?string, slug: ?string, sortOrder: int, children: array}>
	 */
	private function buildFilteredTree(TreeLevel $level, array $visibleUuids): array {
		if ($level->isBeyondCap() === true) {
			return [];
		}

		$nodes = [];
		foreach ($this->dashboardMapper->findByParent(parentUuid: $level->parentUuid) as $child) {
			$childUuid = (string)$child->getUuid();

			// Skip nodes the caller cannot see.
			if ($childUuid === '' || isset($visibleUuids[$childUuid]) === false) {
				continue;
			}

			$nodes[] = self::treeNode(
				child: $child,
				children: $this->buildFilteredTree(level: $level->below(childUuid: $childUuid), visibleUuids: $visibleUuids)
			);
		}

		return $nodes;
	}//end buildFilteredTree()

	/**
	 * Cascade-delete a dashboard subtree (REQ-DASH-030).
	 *
	 * Hands the walk to DashboardSubtreeDeleter: the dashboard plus every
	 * descendant, with their widget placements, in a single transaction.
	 *
	 * @param Dashboard $dashboard The root of the subtree to delete.
	 *
	 * @return int The total number of dashboards removed (root + descendants).
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function deleteSubtree(Dashboard $dashboard): int {
		$deleter = new DashboardSubtreeDeleter(
			dashboardMapper: $this->dashboardMapper,
			placementMapper: $this->placementMapper,
			db: $this->db,
			eventDispatcher: $this->eventDispatcher
		);

		return $deleter->deleteSubtree(dashboard: $dashboard);
	}//end deleteSubtree()

	/**
	 * Split a slug-chain path into its segments.
	 *
	 * Strips the leading and trailing slashes, lowercases each segment,
	 * and discards empty fragments (so `//foo//bar//` becomes
	 * `['foo', 'bar']`).
	 *
	 * @param string $path The slash-joined slug chain.
	 *
	 * @return array<int, string> The segments (possibly empty).
	 */
	private function splitPath(string $path): array {
		$trimmed = trim($path, '/');
		if ($trimmed === '') {
			return [];
		}

		$segments = [];
		foreach (explode('/', $trimmed) as $part) {
			$part = strtolower(trim($part));
			if ($part !== '') {
				$segments[] = $part;
			}
		}

		return $segments;
	}//end splitPath()
}//end class
