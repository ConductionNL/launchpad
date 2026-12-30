<?php

/**
 * RoleLayoutDefaults
 *
 * Writes the RoleLayoutDefault rows and seeds a new dashboard from the
 * rows of the user's primary group. Split out of RoleFeaturePermissionService.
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

use Closure;
use DateTime;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\RoleLayoutDefault;
use OCA\LaunchPad\Db\RoleLayoutDefaultMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Upserts, resolves and applies the role layout defaults of a user.
 *
 * @spec openspec/specs/admin-roles/spec.md
 * @spec openspec/specs/role-feature-permissions/spec.md#req-rfp-002-role-based-default-dashboard-layout
 */
class RoleLayoutDefaults {
	use RequiresRowName;

	/**
	 * Constructor.
	 *
	 * @param RoleLayoutDefaultMapper $defaultMapper   Layout default mapper.
	 * @param WidgetPlacementMapper   $placementMapper Widget placement mapper.
	 * @param AdminSettingsService    $adminSettings   Admin settings reader.
	 * @param Closure                 $groupIds        Takes a user id, returns the user's group ids.
	 */
	public function __construct(
		private readonly RoleLayoutDefaultMapper $defaultMapper,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly AdminSettingsService $adminSettings,
		private readonly Closure $groupIds,
	) {
	}//end __construct()

	/**
	 * Upsert a RoleLayoutDefault row keyed by `(groupId, widgetId)`.
	 *
	 * @param array $data The submitted layout default data.
	 *
	 * @return RoleLayoutDefault The persisted row.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function save(array $data): RoleLayoutDefault {
		$groupId = (string)($data['groupId'] ?? '');
		$widgetId = (string)($data['widgetId'] ?? '');
		if ($groupId === '' || $widgetId === '') {
			throw new InvalidArgumentException(
				message: 'groupId and widgetId are required'
			);
		}

		$entity = $this->resolveLayoutDefaultEntity(
			groupId: $groupId,
			widgetId: $widgetId
		);
		$this->requireNameForNewRow(isNew: ($entity->getId() === null), data: $data);

		$this->applyLayoutDefaultCopy(entity: $entity, data: $data);
		$this->applyLayoutDefaultGeometry(entity: $entity, data: $data);
		$this->applyLayoutDefaultOrdering(entity: $entity, data: $data);

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setUpdatedAt((new DateTime())->format(format: 'c'));

		// Same upsert semantics as above — null-on-insert tolerated.
		// @phpstan-ignore-next-line identical.alwaysFalse — null on insert, ok.
		if ($entity->getId() === null) {
			return $this->defaultMapper->insert(entity: $entity);
		}

		return $this->defaultMapper->update(entity: $entity);
	}//end save()

	/**
	 * Load the existing layout default for a `(groupId, widgetId)` pair,
	 * or mint a fresh one.
	 *
	 * A miss is the insert half of the upsert: the new entity is stamped
	 * with `createdAt` and both key columns so the caller only has to
	 * apply the submitted fields.
	 *
	 * @param string $groupId The group key.
	 * @param string $widgetId The widget key.
	 *
	 * @return RoleLayoutDefault The existing or freshly minted row.
	 */
	private function resolveLayoutDefaultEntity(
		string $groupId,
		string $widgetId,
	): RoleLayoutDefault {
		try {
			return $this->defaultMapper->findByGroupAndWidget(
				groupId: $groupId,
				widgetId: $widgetId
			);
		} catch (DoesNotExistException $e) {
			$entity = new RoleLayoutDefault();
			$now = (new DateTime())->format(format: 'c');
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setCreatedAt($now);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setGroupId($groupId);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setWidgetId($widgetId);
			return $entity;
		}
	}//end resolveLayoutDefaultEntity()

	/**
	 * Apply the human-facing name/description fields when submitted.
	 *
	 * Both use `array_key_exists` so an omitted key leaves the stored
	 * value alone while an explicit null clears the description.
	 *
	 * @param RoleLayoutDefault $entity The row being upserted.
	 * @param array $data The submitted layout default data.
	 *
	 * @return void
	 */
	private function applyLayoutDefaultCopy(
		RoleLayoutDefault $entity,
		array $data,
	): void {
		if (array_key_exists(key: 'name', array: $data) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setName((string)$data['name']);
		}

		if (array_key_exists(key: 'description', array: $data) === true) {
			$description = null;
			if ($data['description'] !== null) {
				$description = (string)$data['description'];
			}

			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setDescription($description);
		}
	}//end applyLayoutDefaultCopy()

	/**
	 * Apply the grid geometry fields when submitted.
	 *
	 * Width and height are floored at 1 — a zero or negative span would
	 * make the widget unrenderable on the grid.
	 *
	 * @param RoleLayoutDefault $entity The row being upserted.
	 * @param array $data The submitted layout default data.
	 *
	 * @return void
	 */
	private function applyLayoutDefaultGeometry(
		RoleLayoutDefault $entity,
		array $data,
	): void {
		if (array_key_exists(key: 'gridX', array: $data) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setGridX((int)$data['gridX']);
		}

		if (array_key_exists(key: 'gridY', array: $data) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setGridY((int)$data['gridY']);
		}

		if (array_key_exists(key: 'gridWidth', array: $data) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setGridWidth(max(1, (int)$data['gridWidth']));
		}

		if (array_key_exists(key: 'gridHeight', array: $data) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setGridHeight(max(1, (int)$data['gridHeight']));
		}
	}//end applyLayoutDefaultGeometry()

	/**
	 * Apply the ordering and compulsory-placement fields when submitted.
	 *
	 * `isCompulsory` is normalised to the canonical 0/1 column value so
	 * any truthy shape the client sends lands consistently.
	 *
	 * @param RoleLayoutDefault $entity The row being upserted.
	 * @param array $data The submitted layout default data.
	 *
	 * @return void
	 */
	private function applyLayoutDefaultOrdering(
		RoleLayoutDefault $entity,
		array $data,
	): void {
		if (array_key_exists(key: 'sortOrder', array: $data) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setSortOrder((int)$data['sortOrder']);
		}

		if (array_key_exists(key: 'isCompulsory', array: $data) === true) {
			$isCompulsory = 0;
			if ((bool)$data['isCompulsory'] === true) {
				$isCompulsory = 1;
			}

			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setIsCompulsory($isCompulsory);
		}
	}//end applyLayoutDefaultOrdering()

	/**
	 * Whether this user has RoleLayoutDefault rows to be seeded from.
	 *
	 * Resolved exactly as {@see self::seedLayoutFromRoleDefaults()} resolves
	 * them, so the two cannot disagree: the first group of `group_order` the
	 * user belongs to that has defaults wins, and a group outside
	 * `group_order` seeds nothing.
	 *
	 * Read by DashboardService before it falls back to the instance-wide
	 * default dashboard, so a user who has a role layout gets it.
	 *
	 * @param string $userId The user.
	 *
	 * @return bool True when at least one RoleLayoutDefault applies.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md#req-rfp-002-role-based-default-dashboard-layout
	 */
	public function hasDefaultsFor(string $userId): bool {
		return ($this->resolveLayoutDefaultsFor(userId: $userId) !== []);
	}//end hasDefaultsFor()


	/**
	 * The RoleLayoutDefault rows that apply to this user, in seeding order.
	 *
	 * @param string $userId The user.
	 *
	 * @return array<int, \OCA\LaunchPad\Db\RoleLayoutDefault> The rows, or an empty array.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md#req-rfp-002-role-based-default-dashboard-layout
	 */
	private function resolveLayoutDefaultsFor(string $userId): array {
		$userGroups = ($this->groupIds)($userId);
		if ($userGroups === []) {
			return [];
		}

		foreach ($this->adminSettings->getGroupOrder() as $gid) {
			if (in_array(needle: $gid, haystack: $userGroups, strict: true) === false) {
				continue;
			}

			$defaults = $this->defaultMapper->findByGroupId(groupId: $gid);
			if (count(value: $defaults) > 0) {
				return $defaults;
			}
		}

		return [];
	}//end resolveLayoutDefaultsFor()

	/**
	 * Seed the default layout for a freshly created dashboard from the
	 * RoleLayoutDefault rows attached to the user's primary group.
	 *
	 * No-op when the dashboard already has placements (REQ-RFP-002 scenario 3
	 * — never overwrite personal customisations). The title widget every new
	 * dashboard gets (REQ-TTL-002) does not count: the defaults go under it.
	 *
	 * Resolves the user's primary group by walking `group_order` and taking
	 * the first match that has at least one RoleLayoutDefault row.
	 *
	 * @param string $userId The user's UID.
	 * @param Dashboard $dashboard The dashboard to seed (must already exist).
	 *
	 * @return int The number of placements created (0 when no-op).
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 * @spec openspec/specs/role-feature-permissions/spec.md#req-rfp-002-role-based-default-dashboard-layout
	 */
	public function seed(string $userId, Dashboard $dashboard): int {
		$existing = $this->placementMapper->findByDashboardId(
			dashboardId: $dashboard->getId()
		);
		$firstRow = (new SeededPlacements())->firstFreeRow(existing: $existing);
		if ($firstRow === null) {
			return 0;
		}

		$defaults = $this->resolveLayoutDefaultsFor(userId: $userId);
		if ($defaults === []) {
			return 0;
		}

		$created = 0;
		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');
		foreach ($defaults as $default) {
			$placement = (new SeededPlacements())->placement(dashboardId: $dashboard->getId(), default: $default, firstRow: $firstRow, now: $now);
			$this->placementMapper->insert(entity: $placement);
			$created++;
		}//end foreach

		return $created;
	}//end seed()

	/**
	 * Delete a RoleLayoutDefault row by id.
	 *
	 * @param int $id The row id.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When the row does not exist.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function delete(int $id): void {
		$entity = $this->defaultMapper->find(id: $id);
		$this->defaultMapper->delete(entity: $entity);
	}//end delete()
}//end class
