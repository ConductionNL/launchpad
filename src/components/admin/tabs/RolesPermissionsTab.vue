<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="roles-permissions-tab"
		data-test="roles-permissions-tab"
		data-testid="admin-roles-section">
		<ActionAuthMatrix />
		<DashboardAdminsSection />
		<RoleLayoutDefaultsSection data-testid="admin-layout-defaults-section" />
		<RolePermissionsSection />
		<AnnouncementManagersRow />
	</div>
</template>

<script>
import ActionAuthMatrix from '../ActionAuthMatrix.vue'
import AnnouncementManagersRow from '../AnnouncementManagersRow.vue'
import DashboardAdminsSection from '../DashboardAdminsSection.vue'
import RoleLayoutDefaultsSection from '../RoleLayoutDefaultsSection.vue'
import RolePermissionsSection from '../RolePermissionsSection.vue'

/**
 * RolesPermissionsTab — Beheer ▸ Roles & Permissions tab, laid out as board
 * LpAdminRoles: four cards in the drawn order. First "Who may do what" (the
 * ADR-023 action matrix), then "Dashboard admins" (who holds the
 * Dashboard Admin role, with Remove; #3461), then "Starting layout per role" (the role-based
 * layout defaults), then "Allowed widgets per group" (the role-feature
 * permissions), and last the groups delegated the announcements setting
 * (announcements-managed-in-settings D1).
 *
 * @spec openspec/specs/admin-roles/screens.md
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/tasks.md#task-3
 */
export default {
	name: 'RolesPermissionsTab',

	components: {
		RolePermissionsSection,
		RoleLayoutDefaultsSection,
		ActionAuthMatrix,
		AnnouncementManagersRow,
		DashboardAdminsSection,
	},
}
</script>

<style scoped>
/* Board LpAdminRoles: white cards, 12 px radius, 20/22 px padding, 20 px apart. */
.roles-permissions-tab {
	display: flex;
	flex-direction: column;
	gap: 20px;
}

.roles-permissions-tab > .launchpad-admin__section {
	display: flex;
	flex-direction: column;
	gap: 6px;
	margin: 0;
	padding: 20px 22px;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: 12px;
}

.roles-permissions-tab > .launchpad-admin__section :deep(h2) {
	margin: 0;
	font-size: 17px;
	font-weight: 700;
	line-height: 1.3;
}

.roles-permissions-tab > .launchpad-admin__section :deep(.launchpad-admin__hint) {
	margin: 0;
	font-size: 14px;
	line-height: 1.5;
}
</style>
