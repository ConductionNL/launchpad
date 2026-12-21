<?php

/**
 * RoleFeaturePermissionService
 *
 * Stateless service that resolves the effective allowed-widget set for a
 * LaunchPad user based on their Nextcloud group memberships, the configured
 * `group_order` priority, and any RoleFeaturePermission rows. Implements
 * the multi-group resolution algorithm from
 * `openspec/changes/role-based-content/design.md` (REQ-RFP-001 ..
 * REQ-RFP-010).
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

use DateTime;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\RoleFeaturePermission;
use OCA\LaunchPad\Db\RoleFeaturePermissionMapper;
use OCA\LaunchPad\Db\RoleLayoutDefault;
use OCA\LaunchPad\Db\RoleLayoutDefaultMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Service for the role-based-content / role-feature-permissions feature.
 *
 * Owns CRUD over the `RoleFeaturePermission` and `RoleLayoutDefault`
 * tables and exposes the per-user widget allow-list resolver consumed
 * by `WidgetApiController` and `PageController`.
 *
 * @spec openspec/changes/role-based-content/tasks.md#task-1
 * @spec openspec/changes/role-based-content/tasks.md#task-2
 *
 * -----------------------------------------------------------------------
 * DEDUPLICATION AUDIT (Task 1 — openspec/changes/role-based-content)
 * -----------------------------------------------------------------------
 * Searched `openspec/specs/` for prior widget-level role filtering:
 *   • `permissions` spec (PermissionService) — governs per-dashboard edit
 *     rights (view_only / add_only / full). Orthogonal to widget visibility.
 *   • `admin-templates` spec (AdminTemplateService) — distributes full
 *     dashboard copies to groups. Does NOT restrict which widgets a user
 *     can add from the card library. Orthogonal.
 *   → No overlap found.
 *
 * Searched `lib/Service/` for `getAllowedWidgetIds`, `widgetPermission`,
 * `roleFilter`:
 *   → Zero matches. No existing service duplicates this capability.
 *
 * Searched `openregister/lib/Service/` for the same symbols:
 *   → `AuthorizationService` and `PropertyRbacHandler` provide general
 *     object-level RBAC. Neither performs widget-scoped filtering per
 *     group — this is domain-specific to LaunchPad.
 *
 * Verified `@conduction/nextcloud-vue`:
 *   → No role-filtered picker component exists in the shared library.
 *     `CnFormDialog` auto-generates from schema but does not filter by
 *     group membership. No overlap.
 *
 * Conclusion: widget-scoped role filtering is genuinely novel in this
 * codebase. Implementation proceeds without risk of duplicate logic.
 * -----------------------------------------------------------------------
 *
 * All public methods are stateless — no per-request memoisation. Caller
 * concerns (controllers, other services) inject this directly.
 */
class RoleFeaturePermissionService {
	/**
	 * Constructor.
	 *
	 * @param RoleFeaturePermissionMapper $permissionMapper Permission mapper.
	 * @param RoleLayoutDefaultMapper $defaultMapper Layout default mapper.
	 * @param WidgetPlacementMapper $placementMapper Widget placement mapper.
	 * @param AdminSettingsService $adminSettings Admin settings reader.
	 * @param AdminTemplateService $adminTemplateService Routing resolver — single
	 *                                                   source of truth for
	 *                                                   `IGroupManager::getUserGroupIds`
	 *                                                   (REQ-TMPL-013).
	 * @param IUserManager $userManager Nextcloud user manager.
	 * @param IGroupManager $groupManager Group manager for the admin
	 *                                    break-glass bypass (mirrors
	 *                                    ActionAuthService /
	 *                                    PermissionService).
	 */
	public function __construct(
		private readonly RoleFeaturePermissionMapper $permissionMapper,
		private readonly RoleLayoutDefaultMapper $defaultMapper,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly AdminSettingsService $adminSettings,
		private readonly AdminTemplateService $adminTemplateService,
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The allow-lists resolved in this request, by user; a saved or deleted
	 * permission row clears them. One Workspace render asks for the same
	 * user's list from more than one place.
	 *
	 * @var array<string, array{0: array|null}>
	 */
	private array $allowedByUser = [];

	/**
	 * List all RoleFeaturePermission rows for the admin UI.
	 *
	 * @return RoleFeaturePermission[] All rows.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function listPermissions(): array {
		return $this->permissionMapper->findAll();
	}//end listPermissions()

	/**
	 * List all RoleLayoutDefault rows for the admin UI.
	 *
	 * @return RoleLayoutDefault[] All rows.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function listLayoutDefaults(): array {
		return $this->defaultMapper->findAll();
	}//end listLayoutDefaults()

	/**
	 * Upsert a RoleFeaturePermission row keyed by `groupId`.
	 *
	 * @param array $data The submitted permission data.
	 *
	 * @return RoleFeaturePermission The persisted row.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function savePermission(array $data): RoleFeaturePermission {
		$groupId = (string)($data['groupId'] ?? '');
		if ($groupId === '') {
			throw new InvalidArgumentException(message: 'groupId is required');
		}

		$this->allowedByUser = [];
		$entity = $this->resolvePermissionEntity(groupId: $groupId);
		$this->requireNameForNewRow(isNew: ($entity->getId() === null), data: $data);

		$this->applyPermissionCopy(entity: $entity, data: $data);
		$this->applyPermissionWidgetLists(entity: $entity, data: $data);

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setUpdatedAt((new DateTime())->format(format: 'c'));

		// Entity::getId() can return null when the row hasn't been
		// persisted yet (REQ-RFP-007 — upsert semantics). PHPStan's
		// PHPDoc says `int` but the runtime allows null until insert.
		// @phpstan-ignore-next-line identical.alwaysFalse — null on insert, ok.
		if ($entity->getId() === null) {
			return $this->permissionMapper->insert(entity: $entity);
		}

		return $this->permissionMapper->update(entity: $entity);
	}//end savePermission()

	/**
	 * Load the existing permission row for a group, or mint a fresh one.
	 *
	 * A miss is the insert half of the upsert (REQ-RFP-007): the new
	 * entity is stamped with `createdAt` and the group key so the caller
	 * only has to apply the submitted fields.
	 *
	 * @param string $groupId The group key.
	 *
	 * @return RoleFeaturePermission The existing or freshly minted row.
	 */
	private function resolvePermissionEntity(string $groupId): RoleFeaturePermission {
		try {
			return $this->permissionMapper->findByGroupId(groupId: $groupId);
		} catch (DoesNotExistException $e) {
			$entity = new RoleFeaturePermission();
			$now = (new DateTime())->format(format: 'c');
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setCreatedAt($now);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setGroupId($groupId);
			return $entity;
		}
	}//end resolvePermissionEntity()

	/**
	 * Apply the human-facing name/description fields when submitted.
	 *
	 * Both use `array_key_exists` so an omitted key leaves the stored
	 * value alone while an explicit null clears the description.
	 *
	 * @param RoleFeaturePermission $entity The row being upserted.
	 * @param array $data The submitted permission data.
	 *
	 * @return void
	 */
	private function applyPermissionCopy(
		RoleFeaturePermission $entity,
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
	}//end applyPermissionCopy()

	/**
	 * Apply the JSON-encoded widget allow/deny lists and priority weights.
	 *
	 * The two widget lists are re-indexed with `array_values()` so they
	 * always encode as a JSON array; `priorityWeights` is a keyed map and
	 * is encoded as-is.
	 *
	 * @param RoleFeaturePermission $entity The row being upserted.
	 * @param array $data The submitted permission data.
	 *
	 * @return void
	 */
	private function applyPermissionWidgetLists(
		RoleFeaturePermission $entity,
		array $data,
	): void {
		if (array_key_exists(key: 'allowedWidgets', array: $data) === true) {
			$allowed = self::normaliseArrayPayload(data: $data, key: 'allowedWidgets');
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setAllowedWidgets(json_encode(value: array_values(array: $allowed)));
		}

		if (array_key_exists(key: 'deniedWidgets', array: $data) === true) {
			$denied = self::normaliseArrayPayload(data: $data, key: 'deniedWidgets');
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setDeniedWidgets(json_encode(value: array_values(array: $denied)));
		}

		if (array_key_exists(key: 'priorityWeights', array: $data) === true) {
			$weights = self::normaliseArrayPayload(data: $data, key: 'priorityWeights');
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setPriorityWeights(json_encode(value: $weights));
		}
	}//end applyPermissionWidgetLists()

	/**
	 * Read an array-typed payload key, defaulting a non-array to `[]`.
	 *
	 * Clients occasionally submit a scalar or null for a list field; the
	 * empty array keeps the JSON column well-formed instead of storing
	 * `"null"` or a coerced scalar.
	 *
	 * @param array $data The submitted data.
	 * @param string $key The key to read.
	 *
	 * @return array The array value, or [] when the value is not an array.
	 */
	private static function normaliseArrayPayload(array $data, string $key): array {
		if (is_array(value: $data[$key]) === true) {
			return $data[$key];
		}

		return [];
	}//end normaliseArrayPayload()

	/**
	 * Delete a RoleFeaturePermission row by id.
	 *
	 * @param int $id The row id.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When the row does not exist.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function deletePermission(int $id): void {
		$this->allowedByUser = [];
		$entity = $this->permissionMapper->find(id: $id);
		$this->permissionMapper->delete(entity: $entity);
	}//end deletePermission()

	/**
	 * Upsert a RoleLayoutDefault row keyed by `(groupId, widgetId)`.
	 *
	 * @param array $data The submitted layout default data.
	 *
	 * @return RoleLayoutDefault The persisted row.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function saveLayoutDefault(array $data): RoleLayoutDefault {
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
	}//end saveLayoutDefault()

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
	public function deleteLayoutDefault(int $id): void {
		$entity = $this->defaultMapper->find(id: $id);
		$this->defaultMapper->delete(entity: $entity);
	}//end deleteLayoutDefault()

	/**
	 * Resolve the effective allowed-widget ID list for a user.
	 *
	 * Returns `null` (= no restriction, REQ-RFP-009) when none of the user's
	 * groups are mapped AND no `default` RoleFeaturePermission exists.
	 *
	 * Algorithm (REQ-RFP-005):
	 * 1. Walk the configured `group_order` array.
	 * 2. The FIRST group that matches BOTH the user's group memberships AND
	 *    has a RoleFeaturePermission row provides the BASE allowed set.
	 * 3. ALL subsequent groups that match the user widen the allowed set
	 *    via union.
	 * 4. ANY group's `deniedWidgets` removes those widget IDs from the
	 *    final set (deny-wins).
	 * 5. If no `group_order` group matched, fall back to the row whose
	 *    groupId == 'default' (REQ-RFP-009).
	 *
	 * @param string $userId The user's UID.
	 *
	 * @return array|null Sorted list of allowed widget IDs, or null.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function getAllowedWidgetIds(string $userId): ?array {
		$this->allowedByUser[$userId] ??= [$this->resolveAllowedWidgetIds(userId: $userId)];

		return $this->allowedByUser[$userId][0];
	}//end getAllowedWidgetIds()

	/**
	 * The allow-list behind {@see self::getAllowedWidgetIds()}, read from
	 * the permission rows.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return array|null Sorted list of allowed widget IDs, or null.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	private function resolveAllowedWidgetIds(string $userId): ?array {
		// Admin break-glass: Nextcloud admins are never restricted by the
		// role-feature-permission allow-list (mirrors the admin short-circuit
		// in ActionAuthService::requireAction and PermissionService::
		// resolveAccessLevel). Returning null signals "no restriction" so an
		// admin can always add any widget to their own dashboard.
		if ($this->groupManager->isAdmin(userId: $userId) === true) {
			return null;
		}

		$userGroups = $this->groupIdsForUser(userId: $userId);
		if ($userGroups === []) {
			return $this->fallbackAllowedWidgets();
		}

		$resolved = $this->resolveGroupOrderWidgets(userGroups: $userGroups);
		if ($resolved === null) {
			// No group_order match — try the explicit 'default' row.
			return $this->fallbackAllowedWidgets();
		}

		$effective = array_values(
			array: array_diff($resolved['allowed'], $resolved['denied'])
		);
		sort(array: $effective);
		return $effective;
	}//end resolveAllowedWidgetIds()

	/**
	 * Walk the configured `group_order` and fold the matching user's
	 * RoleFeaturePermission rows into a base + union allow-set with a
	 * deny-wins overlay (REQ-RFP-005). Returns `null` when none of the
	 * user's `group_order` groups have a permission row, so the caller can
	 * fall back to the explicit `default` row.
	 *
	 * @param array $userGroups The user's group IDs.
	 *
	 * @return array{allowed: array, denied: array}|null The folded allow/deny
	 *                                                   sets, or null on no match.
	 */
	private function resolveGroupOrderWidgets(array $userGroups): ?array {
		$rows = $this->rowsInGroupOrder(userGroups: $userGroups);
		if ($rows === []) {
			return null;
		}

		// The first matching group sets the allow list; later ones extend it.
		$allowed = $rows[0]->getAllowedWidgetsDecoded();
		$denied  = $this->mergeUnique(first: [], second: $rows[0]->getDeniedWidgetsDecoded());
		foreach (array_slice($rows, 1) as $row) {
			$allowed = $this->mergeUnique(first: $allowed, second: $row->getAllowedWidgetsDecoded());
			$denied  = $this->mergeUnique(first: $denied, second: $row->getDeniedWidgetsDecoded());
		}

		return [
			'allowed' => $allowed,
			'denied' => $denied,
		];
	}//end resolveGroupOrderWidgets()

	/**
	 * The permission rows of the groups the user belongs to, in the admin's group order.
	 *
	 * @param array<int, string> $userGroups The user's group ids.
	 *
	 * @return list<RoleFeaturePermission> The matching rows, first match first.
	 */
	private function rowsInGroupOrder(array $userGroups): array {
		$byGid = $this->permissionsByGroupId(userGroups: $userGroups);
		$rows  = [];
		foreach ($this->adminSettings->getGroupOrder() as $gid) {
			$matchesUser = in_array(needle: $gid, haystack: $userGroups, strict: true);
			if ($matchesUser === false || array_key_exists(key: $gid, array: $byGid) === false) {
				continue;
			}

			$rows[] = $byGid[$gid];
		}

		return $rows;
	}//end rowsInGroupOrder()

	/**
	 * Fetch the permission rows of the user's groups (one query), keyed by group ID.
	 *
	 * @param array $userGroups The user's group IDs.
	 *
	 * @return array The rows keyed by group ID.
	 */
	private function permissionsByGroupId(array $userGroups): array {
		$byGid = [];
		foreach ($this->permissionMapper->findByGroupIds(groupIds: $userGroups) as $row) {
			$byGid[$row->getGroupId()] = $row;
		}

		return $byGid;
	}//end permissionsByGroupId()

	/**
	 * Merge two lists into one list without duplicates.
	 *
	 * @param array $first  The first list.
	 * @param array $second The second list.
	 *
	 * @return array The reindexed union.
	 */
	private function mergeUnique(array $first, array $second): array {
		return array_values(array: array_unique(array: array_merge($first, $second)));
	}//end mergeUnique()

	/**
	 * Check whether a specific widget is allowed for the given user.
	 *
	 * Returns `true` when the role configuration imposes no restriction on
	 * the user (i.e. `getAllowedWidgetIds()` returns `null`), or when the
	 * widget ID is explicitly included in the allowed set.
	 *
	 * @param string $userId The user's UID.
	 * @param string $widgetId The widget identifier to check.
	 *
	 * @return bool True when the widget is accessible to the user.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function isWidgetAllowed(string $userId, string $widgetId): bool {
		// Admin break-glass — admins may add any widget regardless of role
		// configuration (mirrors ActionAuthService / PermissionService).
		if ($this->groupManager->isAdmin(userId: $userId) === true) {
			return true;
		}

		$allowed = $this->getAllowedWidgetIds(userId: $userId);
		if ($allowed === null) {
			return true;
		}

		// REQ-TTL-003: every dashboard has its title, whatever the role; the
		// active filters show only what the reader set.
		return in_array(needle: $widgetId, haystack: [...$allowed, ...WidgetPlacement::ROLE_EXEMPT_WIDGET_IDS], strict: true);
	}//end isWidgetAllowed()

	/**
	 * Mark the placements whose widget the user's role does not permit as
	 * hidden (`isVisible` 0), keeping them, so a placement made under an
	 * earlier role comes back when the role does (REQ-RFP-003, REQ-RFP-004).
	 *
	 * A tile placement (`tile-<uniqid>`) counts as the `tile` widget type.
	 *
	 * @param array<int, array<string, mixed>> $placements The serialised placements.
	 * @param string                           $userId     The user the dashboard renders for.
	 *
	 * @return array<int, array<string, mixed>> The placements, the unpermitted ones hidden.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md
	 */
	public function hideUnpermittedPlacements(array $placements, string $userId): array {
		$allowed = $this->getAllowedWidgetIds(userId: $userId);
		if ($allowed === null) {
			return $placements;
		}

		// REQ-TTL-003: no role hides the title widget, nor the active filters.
		$allowed = [...$allowed, ...WidgetPlacement::ROLE_EXEMPT_WIDGET_IDS];
		foreach ($placements as $index => $placement) {
			$widgetId = (string)($placement['widgetId'] ?? '');
			if (str_starts_with(haystack: $widgetId, needle: 'tile-') === true) {
				$widgetId = 'tile';
			}

			if ($widgetId !== '' && in_array(needle: $widgetId, haystack: $allowed, strict: true) === false) {
				$placements[$index]['isVisible'] = 0;
			}
		}

		return $placements;
	}//end hideUnpermittedPlacements()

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
	public function hasRoleLayoutDefaultsFor(string $userId): bool {
		return ($this->resolveLayoutDefaultsFor(userId: $userId) !== []);
	}//end hasRoleLayoutDefaultsFor()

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
		$userGroups = $this->groupIdsForUser(userId: $userId);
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
	public function seedLayoutFromRoleDefaults(string $userId, Dashboard $dashboard): int {
		$existing = $this->placementMapper->findByDashboardId(
			dashboardId: $dashboard->getId()
		);
		$firstRow = $this->firstFreeRow(existing: $existing);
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
			$placement = $this->seededPlacement(dashboardId: $dashboard->getId(), default: $default, firstRow: $firstRow, now: $now);
			$this->placementMapper->insert(entity: $placement);
			$created++;
		}//end foreach

		return $created;
	}//end seedLayoutFromRoleDefaults()

	/**
	 * The first grid row below a dashboard's existing placements.
	 *
	 * @param array<int, WidgetPlacement> $existing The dashboard's placements.
	 *
	 * @return int|null The row, or null when the user already holds a placement besides the title.
	 */
	private function firstFreeRow(array $existing): ?int {
		$firstRow = 0;
		foreach ($existing as $placement) {
			if ($placement->isTitleWidget() === false) {
				return null;
			}

			$firstRow = max($firstRow, (int) $placement->getGridY() + (int) $placement->getGridHeight());
		}

		return $firstRow;
	}//end firstFreeRow()

	/**
	 * A user placement seeded from one role layout default, pushed down by the title rows.
	 *
	 * @param int             $dashboardId The dashboard being seeded.
	 * @param RoleLayoutDefault $default     The role default.
	 * @param int             $firstRow    The first free grid row.
	 * @param string          $now         The creation time.
	 *
	 * @return WidgetPlacement The unsaved placement.
	 */
	private function seededPlacement(int $dashboardId, RoleLayoutDefault $default, int $firstRow, string $now): WidgetPlacement {
			$placement = new WidgetPlacement();
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setDashboardId($dashboardId);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setWidgetId($default->getWidgetId());
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setGridX($default->getGridX());
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setGridY($default->getGridY() + $firstRow);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setGridWidth($default->getGridWidth());
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setGridHeight($default->getGridHeight());
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setSortOrder($default->getSortOrder());
			// REQ-RFP-002: isCompulsory is part of the layout the admin
			// defined, and it was dropped here, so a compulsory role widget
			// seeded as removable. The scenario names it explicitly.
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setIsCompulsory($default->getIsCompulsory());
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setShowTitle(1);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setIsVisible(1);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setCreatedAt($now);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setUpdatedAt($now);

		return $placement;
	}//end seededPlacement()

	/**
	 * Look up `default` RoleFeaturePermission row when no user-group match
	 * occurred. Returns null when there is no `default` row.
	 *
	 * @return array|null The allowed widget list from the default row.
	 */
	private function fallbackAllowedWidgets(): ?array {
		try {
			$row = $this->permissionMapper->findByGroupId(
				groupId: RoleFeaturePermission::GROUP_DEFAULT
			);
		} catch (DoesNotExistException $e) {
			return null;
		}

		$allowed = $row->getAllowedWidgetsDecoded();
		$denied = $row->getDeniedWidgetsDecoded();
		$eff = array_values(array: array_diff($allowed, $denied));
		sort(array: $eff);
		return $eff;
	}//end fallbackAllowedWidgets()

	/**
	 * Pull the list of group IDs a user belongs to. Wraps `IGroupManager`.
	 *
	 * @param string $userId The user UID.
	 *
	 * @return array The user's group IDs (may be empty).
	 */
	private function groupIdsForUser(string $userId): array {
		// REQ-TMPL-013: the routing resolver invariant requires every
		// `getUserGroupIds(...)` call to live inside AdminTemplateService.
		// Delegating here keeps the role-feature-permission resolver
		// honest with the grep guard while still letting the service
		// make a per-user group-membership decision.
		$user = $this->userManager->get(uid: $userId);
		if ($user === null) {
			return [];
		}

		return $this->adminTemplateService->getUserGroupIdsFor(userId: $userId);
	}//end groupIdsForUser()
	/**
	 * Refuse a new row that carries no `name`.
	 *
	 * `name` is NOT NULL with no default in both tables, and the spec lists it
	 * as required. The copy helpers set it only when the payload carries it, so
	 * a new row without it used to reach the database with the column missing
	 * and fail there with SQLSTATE 23502, which the API reported as a bare
	 * "Operation failed". An existing row keeps its stored name, and an empty
	 * string is still accepted, as the admin editors send one.
	 *
	 * @param bool                 $isNew Whether the save will INSERT.
	 * @param array<string, mixed> $data  The request payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a new row carries no name.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md
	 */
	private function requireNameForNewRow(bool $isNew, array $data): void {
		if ($isNew === true && array_key_exists(key: 'name', array: $data) === false) {
			throw new InvalidArgumentException(message: 'name is required');
		}
	}//end requireNameForNewRow()
}//end class
