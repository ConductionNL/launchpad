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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\RoleFeaturePermission;
use OCA\LaunchPad\Db\RoleFeaturePermissionMapper;
use OCA\LaunchPad\Db\RoleLayoutDefault;
use OCA\LaunchPad\Db\RoleLayoutDefaultMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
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
		$this->allowedByUser = [];
		return $this->permissions()->save(data: $data);
	}//end savePermission()

	/**
	 * Delete a RoleFeaturePermission row by id.
	 *
	 * @param int $id The row id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function deletePermission(int $id): void {
		$this->allowedByUser = [];
		$this->permissions()->delete(id: $id);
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
		return $this->layouts()->save(data: $data);
	}//end saveLayoutDefault()

	/**
	 * Delete a RoleLayoutDefault row by id.
	 *
	 * @param int $id The row id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function deleteLayoutDefault(int $id): void {
		$this->layouts()->delete(id: $id);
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
			return $this->permissions()->fallbackAllowedWidgets();
		}

		$resolved = $this->resolveGroupOrderWidgets(userGroups: $userGroups);
		if ($resolved === null) {
			// No group_order match — try the explicit 'default' row.
			return $this->permissions()->fallbackAllowedWidgets();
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
		$union   = static fn (array $first, array $second): array => array_values(array: array_unique(array: array_merge($first, $second)));
		$denied  = $union(first: [], second: $rows[0]->getDeniedWidgetsDecoded());
		foreach (array_slice($rows, 1) as $row) {
			$allowed = $union(first: $allowed, second: $row->getAllowedWidgetsDecoded());
			$denied  = $union(first: $denied, second: $row->getDeniedWidgetsDecoded());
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
		$byGid = [];
		foreach ($this->permissionMapper->findByGroupIds(groupIds: $userGroups) as $row) {
			$byGid[$row->getGroupId()] = $row;
		}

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
		return in_array(needle: $widgetId, haystack: $this->permissions()->withExemptWidgets(allowed: $allowed), strict: true);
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
		$allowed = $this->permissions()->withExemptWidgets(allowed: $allowed);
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
		return $this->layouts()->hasDefaultsFor(userId: $userId);
	}//end hasRoleLayoutDefaultsFor()

	/**
	 * Seed the default layout for a freshly created dashboard from the
	 * RoleLayoutDefault rows attached to the user's primary group.
	 *
	 * No-op when the dashboard already has placements (REQ-RFP-002 scenario 3,
	 * never overwrite personal customisations).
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
		return $this->layouts()->seed(userId: $userId, dashboard: $dashboard);
	}//end seedLayoutFromRoleDefaults()

	/**
	 * The layout default writer and seeder over this service's mappers and group lookup.
	 *
	 * @return RoleLayoutDefaults The layout defaults.
	 */
	private function layouts(): RoleLayoutDefaults {
		return new RoleLayoutDefaults(
			defaultMapper: $this->defaultMapper,
			placementMapper: $this->placementMapper,
			adminSettings: $this->adminSettings,
			groupIds: $this->groupIdsForUser(...),
		);
	}//end layouts()

	/**
	 * The permission writer over this service's mapper.
	 *
	 * @return RolePermissions The permissions.
	 */
	private function permissions(): RolePermissions {
		return new RolePermissions(permissionMapper: $this->permissionMapper);
	}//end permissions()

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
}//end class
