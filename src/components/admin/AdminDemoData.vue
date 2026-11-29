<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- Board LpBeheerDemogegevens (REQ-ADM-037): the showcases are rows of
	     one table in one card: name, language, what is in it, a status pill
	     and Install, or View and Remove. -->
	<CnSettingsSection
		:name="t('launchpad', 'Demo data showcases')"
		:description="t('launchpad', 'Install bundled example dashboards to give users a working starting point. Each showcase is created as a group-shared dashboard visible to all users; you can uninstall it at any time.')"
		class="launchpad-demo-showcases"
		data-testid="admin-demo-showcases">
		<div v-if="loading" class="launchpad-demo-showcases__loading">
			{{ t('launchpad', 'Loading showcases…') }}
		</div>

		<div v-else-if="loadError" class="launchpad-demo-showcases__error">
			{{ loadError }}
		</div>

		<template v-else>
			<NcNoteCard
				v-if="actionError"
				type="error"
				class="launchpad-demo-showcases__action-error"
				data-test="showcase-action-error">
				{{ actionError }}
			</NcNoteCard>

			<table class="launchpad-demo-showcases__table">
				<thead>
					<tr>
						<th v-for="column in columns" :key="column" scope="col">
							{{ column }}
						</th>
						<th scope="col">
							<span class="hidden-visually">{{ t('launchpad', 'Actions') }}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="showcase in showcases"
						:key="showcase.id"
						class="launchpad-demo-showcases__row"
						:data-test="'showcase-card-' + showcase.id">
						<td class="launchpad-demo-showcases__title">
							{{ showcase.name }}
						</td>
						<td>{{ String(showcase.language || '').toUpperCase() }}</td>
						<td class="launchpad-demo-showcases__desc">
							{{ showcase.description }}
							<span
								v-if="warnings[showcase.id]"
								class="launchpad-demo-showcases__warning">
								{{
									t(
										'launchpad',
										'Installed but skipped widgets: {list}',
										{ list: warnings[showcase.id].join(', ') },
									)
								}}
							</span>
						</td>
						<td>
							<span
								class="launchpad-demo-showcases__pill"
								:class="{ 'launchpad-demo-showcases__pill--on': showcase.isInstalled }">
								{{ showcase.isInstalled ? t('launchpad', 'Installed') : t('launchpad', 'Not installed') }}
							</span>
						</td>
						<td class="launchpad-demo-showcases__actions">
							<NcButton
								v-if="!showcase.isInstalled"
								variant="secondary"
								:disabled="busy[showcase.id]"
								:data-test="'showcase-install-' + showcase.id"
								@click="install(showcase)">
								{{
									busy[showcase.id]
										? t('launchpad', 'Installing…')
										: t('launchpad', 'Install')
								}}
							</NcButton>
							<template v-else>
								<NcButton
									v-if="showcase.installedDashboardUuid"
									variant="secondary"
									:data-test="'showcase-view-' + showcase.id"
									@click="view(showcase)">
									{{ t('launchpad', 'View') }}
								</NcButton>
								<NcButton
									variant="secondary"
									class="launchpad-demo-showcases__remove"
									:disabled="busy[showcase.id]"
									:data-test="'showcase-uninstall-' + showcase.id"
									@click="confirmUninstall(showcase)">
									{{
										busy[showcase.id]
											? t('launchpad', 'Uninstalling…')
											: t('launchpad', 'Remove')
									}}
								</NcButton>
							</template>
						</td>
					</tr>
				</tbody>
			</table>
			<p class="launchpad-demo-showcases__hint">
				{{ t('launchpad', 'Install creates the dashboards and their widgets. Remove asks first and only takes away what the showcase made.') }}
			</p>
		</template>

		<CnConfirmDialog
			v-if="uninstallTarget !== null"
			:dialogTitle="t('launchpad', 'Remove showcase dashboard')"
			:message="
				t(
					'launchpad',
					'Remove the {name} showcase dashboard for all users? You can reinstall it later.',
					{ name: uninstallTarget.name },
				)
			"
			:confirmLabel="t('launchpad', 'Remove')"
			variant="error"
			@confirm="onUninstallConfirm"
			@close="uninstallTarget = null" />
	</CnSettingsSection>
</template>

<script>
import { CnConfirmDialog, CnSettingsSection, NcButton } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { NcNoteCard } from '@nextcloud/vue'
import { api } from '../../services/api.js'

export default {
	name: 'AdminDemoData',

	components: {
		NcButton,
		CnConfirmDialog,
		CnSettingsSection,
		NcNoteCard,
	},

	data() {
		return {
			loading: false,
			// Blocks the card grid — when the list itself fails to load
			// there is nothing to show.
			loadError: '',
			// Shown as a dismissible note card above the grid so a failed
			// install/uninstall does not hide the cards and retrying stays
			// possible.
			actionError: '',
			showcases: [],
			// The showcase the uninstall confirmation is open for, or null.
			uninstallTarget: null,
			busy: {},
			warnings: {},
		}
	},

	computed: {
		/**
		 * @return {Array<string>} The table's column headings, as the board draws them.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		columns() {
			return [
				this.t('launchpad', 'Showcase'),
				this.t('launchpad', 'Language'),
				this.t('launchpad', 'What is in it'),
				this.t('launchpad', 'Status'),
			]
		},
	},

	mounted() {
		this.fetch()
	},

	methods: {
		/** @spec openspec/specs/demo-data-showcases/spec.md */
		async fetch() {
			this.loading = true
			this.loadError = ''
			try {
				const response = await api.listDemoShowcases()
				this.showcases = response.data || []
			} catch {
				this.loadError = this.t(
					'launchpad',
					'Could not load demo showcases. Please try again.',
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Install a showcase, marking its row busy for the duration.
		 *
		 * @param {object} showcase The showcase to install.
		 * @spec openspec/specs/demo-data-showcases/spec.md
		 */
		async install(showcase) {
			this.busy[showcase.id] = true
			delete this.warnings[showcase.id]
			this.actionError = ''
			try {
				const response = await api.installDemoShowcase(showcase.id)
				const skipped = (response.data && response.data.skippedWidgets) || []
				if (skipped.length > 0) {
					this.warnings[showcase.id] = skipped
				}

				await this.fetch()
			} catch (err) {
				if (err.response && err.response.status === 404) {
					this.actionError = this.t('launchpad', 'Showcase not found.')
				} else if (err.response && err.response.status === 403) {
					this.actionError = this.t(
						'launchpad',
						'You need admin privileges to install showcases.',
					)
				} else {
					this.actionError = this.t(
						'launchpad',
						'Could not install showcase. Please try again.',
					)
				}
			} finally {
				this.busy[showcase.id] = false
			}
		},

		/**
		 * Uninstall a showcase after an explicit confirmation, since it
		 * removes the dashboard for every user.
		 *
		 * @param {object} showcase The showcase to remove.
		 * @spec openspec/specs/demo-data-showcases/spec.md
		 */
		confirmUninstall(showcase) {
			this.uninstallTarget = showcase
		},

		/**
		 * Uninstall the confirmed showcase.
		 *
		 * Split out of `confirmUninstall` because the confirmation is no
		 * longer a synchronous `window.confirm()` that could be awaited
		 * inline — the dialog resolves on a later tick, so the target is
		 * held in `uninstallTarget` until the user answers.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/demo-data-showcases/spec.md
		 */
		async onUninstallConfirm() {
			const showcase = this.uninstallTarget
			this.uninstallTarget = null
			if (showcase === null) {
				return
			}

			this.busy[showcase.id] = true
			this.actionError = ''
			try {
				await api.uninstallDemoShowcase(showcase.id)
				delete this.warnings[showcase.id]
				await this.fetch()
			} catch {
				this.actionError = this.t(
					'launchpad',
					'Could not uninstall showcase. Please try again.',
				)
			} finally {
				this.busy[showcase.id] = false
			}
		},

		/**
		 * Open the dashboard an installed showcase made, by its address.
		 *
		 * @param {object} showcase The installed showcase.
		 * @return {Promise<void>}
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		async view(showcase) {
			const path = await api.getDashboardPath(showcase.installedDashboardUuid)
				.then((response) => String(response?.data?.path ?? '').replace(/^\/+/, ''))
				.catch(() => '')
			window.location.assign(generateUrl(`/apps/launchpad/${path}`))
		},


	},
}
</script>

<style scoped>
.launchpad-demo-showcases__table {
	width: 100%;
	border-collapse: collapse;
}

.launchpad-demo-showcases__table th {
	padding: 8px 12px;
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
	font-weight: 600;
	text-align: start;
}

.launchpad-demo-showcases__table td {
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.launchpad-demo-showcases__title {
	font-weight: 600;
}

.launchpad-demo-showcases__warning {
	display: block;
	margin-top: 4px;
	color: var(--color-warning-text);
	font-size: 0.9em;
}

.launchpad-demo-showcases__pill {
	display: inline-block;
	padding: 2px 10px;
	border-radius: var(--border-radius-pill);
	background: var(--color-background-dark);
	font-size: 0.9em;
	white-space: nowrap;
}

.launchpad-demo-showcases__pill--on {
	background: var(--color-success-hover, var(--color-background-dark));
	color: var(--color-success-text);
}

.launchpad-demo-showcases__actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	white-space: nowrap;
}

.launchpad-demo-showcases__remove,
.launchpad-demo-showcases__remove :deep(.button-vue__text) {
	color: var(--color-error-text);
}

.launchpad-demo-showcases__hint,
.launchpad-demo-showcases__loading {
	margin: 12px 0 0;
	color: var(--color-text-maxcontrast);
}

.launchpad-demo-showcases__error {
	color: var(--color-error-text);
}

.launchpad-demo-showcases__action-error {
	margin-bottom: 12px;
}
</style>
