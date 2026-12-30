<?php

/**
 * DashboardTreeQueries
 *
 * The parent/child lookups of the dashboard tree: children of a parent,
 * a child by slug, ancestors and descendants.
 *
 * @category  Database
 * @package   OCA\LaunchPad\Db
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

namespace OCA\LaunchPad\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Tree queries over the `launchpad_dashboards` table, for DashboardMapper.
 *
 * Needs the mapper's `db`, `getTableName()`, `findEntities()`, `findByUuid()`
 * and the ColumnMatchQueries trait's `countWhere()`.
 *
 * @spec openspec/specs/dashboards/spec.md
 * @SuppressWarnings(PHPMD.StaticAccess) Entity::fromRow is Nextcloud's static row hydrator.
 */
trait DashboardTreeQueries {
	/**
	 * Find direct children of a parent dashboard (REQ-DASH-026, REQ-DASH-029).
	 *
	 * Returns rows ordered by `sort_order` ASC, then `name` ASC for tie
	 * breaking. Pass `null` for `$parentUuid` to fetch root dashboards
	 * (`parent_uuid IS NULL`). The query is user-agnostic — caller is
	 * responsible for filtering visible-to-user results in the service
	 * layer.
	 *
	 * @param string|null $parentUuid The parent UUID (null ⇒ root).
	 *
	 * @return Dashboard[] The direct children, ordered for tree display.
	 * @spec   openspec/specs/dashboards/spec.md
	 */
	public function findByParent(?string $parentUuid): array {
		$qb = $this->selectUnderParent(parentUuid: $parentUuid);

		$qb->orderBy(sort: 'sort_order', order: 'ASC')
			->addOrderBy(sort: 'name', order: 'ASC');

		return $this->findEntities(query: $qb);
	}//end findByParent()

	/**
	 * Find a single child by `(parent_uuid, slug)` (REQ-DASH-024,
	 * REQ-DASH-027).
	 *
	 * Used by the path resolver to walk the tree segment by segment.
	 * Returns `null` when no row matches — the resolver translates that
	 * into a 404 to the caller. Slug comparison is case-insensitive
	 * (slugs are stored lowercase by `SlugGenerator::slugify()` but
	 * `LOWER(slug)` keeps stale rows uppercased pre-migration matching
	 * predictably).
	 *
	 * @param string|null $parentUuid The parent UUID, or null for root.
	 * @param string $slug The slug to look up (case folded).
	 *
	 * @return Dashboard|null The matching child, or null when not found.
	 * @spec   openspec/specs/dashboards/spec.md
	 */
	public function findChildBySlug(
		?string $parentUuid,
		string $slug,
	): ?Dashboard {
		$qb = $this->selectUnderParent(parentUuid: $parentUuid);

		$qb->andWhere(
			$qb->expr()->eq(
				x: $qb->func()->lower('slug'),
				y: $qb->createNamedParameter(value: strtolower($slug))
			)
		)->setMaxResults(maxResults: 1);

		return $this->firstDashboard(qb: $qb);
	}//end findChildBySlug()

	/**
	 * The first dashboard a query returns.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return Dashboard|null The dashboard, or null when no row matches.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function firstDashboard(IQueryBuilder $qb): ?Dashboard {
		$cursor = $qb->executeQuery();
		$row = $cursor->fetch();
		$cursor->closeCursor();

		if ($row === false) {
			return null;
		}

		return Dashboard::fromRow($row);
	}//end firstDashboard()

	/**
	 * `SELECT *` limited to the children of a parent (or the roots for NULL).
	 *
	 * @param string|null $parentUuid The parent UUID, or null for root.
	 *
	 * @return IQueryBuilder The query, ready for more conditions.
	 */
	private function selectUnderParent(?string $parentUuid): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(from: $this->getTableName());

		if ($parentUuid === null) {
			$qb->where($qb->expr()->isNull(x: 'parent_uuid'));
		}

		if ($parentUuid !== null) {
			$qb->where(
				$qb->expr()->eq(
					x: 'parent_uuid',
					y: $qb->createNamedParameter(value: $parentUuid)
				)
			);
		}

		return $qb;
	}//end selectUnderParent()

	/**
	 * Count direct children of a parent dashboard.
	 *
	 * Used by the cascade-delete guard (REQ-DASH-030) to populate the
	 * 409 response body without materialising every child entity.
	 *
	 * @param string $parentUuid The parent UUID.
	 *
	 * @return int The number of direct children.
	 * @spec   openspec/specs/dashboards/spec.md
	 */
	public function countChildrenByParent(string $parentUuid): int {
		return $this->countWhere(match: ['parent_uuid' => $parentUuid]);
	}//end countChildrenByParent()

	/**
	 * Walk the ancestor chain upward from a child dashboard (REQ-DASH-025).
	 *
	 * Returns the ancestor entities in **root-first** order (so the
	 * caller can append the child itself to build a breadcrumb list
	 * without re-sorting). The walk hard-stops at
	 * {@see Dashboard::MAX_DEPTH} hops to defend against pre-existing
	 * malformed cycles surviving from before the cycle guard shipped.
	 *
	 * @param string $uuid The child dashboard UUID.
	 *
	 * @return Dashboard[] The ancestor entities ordered root → parent
	 *                     (the child itself is NOT included).
	 * @spec   openspec/specs/dashboards/spec.md
	 */
	public function findAncestors(string $uuid): array {
		$ancestors = [];
		$cursor = $uuid;

		for ($i = 0; $i < Dashboard::MAX_DEPTH; $i++) {
			try {
				$current = $this->findByUuid(uuid: $cursor);
			} catch (DoesNotExistException) {
				break;
			}

			$parent = $current->getParentUuid();
			if ($parent === null || $parent === '') {
				break;
			}

			try {
				$parentEntity = $this->findByUuid(uuid: $parent);
			} catch (DoesNotExistException) {
				break;
			}

			// Prepend so the final list is root-first.
			array_unshift($ancestors, $parentEntity);
			$cursor = $parent;
		}//end for

		return $ancestors;
	}//end findAncestors()

	/**
	 * Walk every descendant of an ancestor dashboard.
	 *
	 * Implements iterative breadth-first traversal capped at
	 * {@see Dashboard::MAX_DEPTH} hops below the ancestor. Used by the
	 * cascade-delete path (REQ-DASH-030) and by the cycle-detection
	 * guard (REQ-DASH-028) when the proposed parent is the dashboard
	 * itself or a known descendant.
	 *
	 * @param string $ancestorUuid The ancestor dashboard UUID.
	 *
	 * @return Dashboard[] Every descendant dashboard, breadth-first.
	 * @spec   openspec/specs/dashboards/spec.md
	 */
	public function findDescendants(string $ancestorUuid): array {
		$descendants = [];
		$frontier = [$ancestorUuid];

		// Cap iterations at MAX_DEPTH as a belt-and-braces guard against
		// pre-existing malformed cycles surviving from before the cycle
		// guard shipped — the for limit is the explicit defence.
		for ($depth = 0; $depth < Dashboard::MAX_DEPTH; $depth++) {
			if (count($frontier) === 0) {
				break;
			}

			$next = [];
			foreach ($frontier as $parentUuid) {
				$children = $this->findByParent(parentUuid: $parentUuid);
				foreach ($children as $child) {
					$descendants[] = $child;
					$childUuid = $child->getUuid();
					if ($childUuid !== null && $childUuid !== '') {
						$next[] = $childUuid;
					}
				}
			}

			$frontier = $next;
		}

		return $descendants;
	}//end findDescendants()
}//end trait
