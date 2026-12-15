<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="launchpad-admin__section dashboard-admins"
		data-testid="admin-dashboard-admins">
		<h2>{{ t('launchpad', 'Dashboard admins') }}</h2>
		<p class="launchpad-admin__hint">
			{{
				t(
					'launchpad',
					'These groups and people have the Dashboard Admin role. The setup wizard gives it to a group.',
				)
			}}
		</p>
		<p v-if="loading" class="launchpad-admin__hint">
			{{ t('launchpad', 'Loading…') }}
		</p>
		<p
			v-else-if="loadError"
			class="launchpad-admin__hint"
			role="alert"
			data-testid="dashboard-admins-error">
			{{ loadError }}
		</p>
		<ul
			v-else-if="admins.length > 0"
			class="dashboard-admins__list"
			data-testid="dashboard-admins-list">
			<li v-for="row in admins" :key="row.id" class="dashboard-admins__row">
				<span class="dashboard-admins__name">{{ nameOf(row) }}</span>
				<NcButton
					variant="tertiary"
					:aria-label="
						t('launchpad', 'Remove {name} as dashboard admin', {
							name: nameOf(row),
						})
					"
					data-testid="dashboard-admins-remove"
					@click="target = row">
					{{ t('launchpad', 'Remove') }}
				</NcButton>
			</li>
		</ul>
		<p v-else class="launchpad-admin__hint" data-testid="dashboard-admins-none">
			{{ t('launchpad', 'No one has the Dashboard Admin role yet.') }}
		</p>

		<CnConfirmDialog
			v-if="target !== null"
			:dialogTitle="t('launchpad', 'Remove dashboard admin')"
			:message="
				t('launchpad', 'Remove the Dashboard Admin role from {name}?', {
					name: nameOf(target),
				})
			"
			:confirmLabel="t('launchpad', 'Remove')"
			variant="error"
			@confirm="onRemoveConfirm"
			@close="target = null" />
	</div>
</template>

<script>
import { CnConfirmDialog, NcButton } from '@conduction/nextcloud-vue'
import { showError } from '@nextcloud/dialogs'
import { api } from '../../services/api.js'
import { logger } from '../../utils/logger.js'

/**
 * DashboardAdminsSection — the "Dashboard admins" card of the Roles tab
 * (#3461): every group or person that holds the Dashboard Admin role, the
 * role the setup wizard's Roles step gives, with Remove behind a confirm.
 *
 * @spec openspec/specs/admin-roles/spec.md
 */
export default {
	name: 'DashboardAdminsSection',

	components: { CnConfirmDialog, NcButton },

	data() {
		return {
			loading: true,
			loadError: '',
			admins: [],
			// The assignment the confirm dialog asks about.
			target: null,
		}
	},

	/** @spec openspec/specs/admin-roles/spec.md */
	created() {
		this.load()
	},

	methods: {
		/**
		 * Read the role assignments and keep the admin ones.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		async load() {
			this.loading = true
			this.loadError = ''
			try {
				const { data } = await api.listAdminRoles()
				this.admins = (Array.isArray(data) ? data : []).filter(
					(row) => row?.role === 'admin',
				)
			} catch (error) {
				logger.error('Failed to load the dashboard admins', error)
				this.loadError = this.t(
					'launchpad',
					'The dashboard admins could not be loaded.',
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * The group or user the assignment names.
		 *
		 * @param {object} row The role assignment.
		 * @return {string} Its group id or user id.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		nameOf(row) {
			return row?.groupId || row?.userId || ''
		},

		/**
		 * Remove the confirmed assignment.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		async onRemoveConfirm() {
			const row = this.target
			this.target = null
			if (!row) {
				return
			}
			try {
				await api.deleteAdminRole(row.id)
				this.admins = this.admins.filter((item) => item.id !== row.id)
			} catch (error) {
				logger.error('Failed to remove the dashboard admin', error)
				showError(
					this.t(
						'launchpad',
						'The admin role could not be removed. Try again.',
					),
				)
			}
		},
	},
}
</script>

<style scoped>
.dashboard-admins__list {
	margin: 4px 0 0;
	padding: 0;
	list-style: none;
}

.dashboard-admins__row {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	padding: 4px 0;
	border-bottom: 1px solid var(--color-border);
}

.dashboard-admins__row:last-child {
	border-bottom: none;
}
</style>
