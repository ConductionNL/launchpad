<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnSettingsSection
		:name="t('launchpad', 'Import from Confluence')"
		class="launchpad-confluence-import">
		<div
			class="launchpad-confluence-import__row launchpad-confluence-import__row--column">
			<FileDropZone
				:text="
					t(
						'launchpad',
						'Drop the HTML export of a Confluence space (.zip) here. Each page becomes a dashboard with a text widget.',
					)
				"
				accept=".zip,application/zip"
				inputId="launchpad-cfli-file"
				inputTest="confluence-import-file"
				@select="onFileSelected" />

			<!-- The parent is chosen from the dashboards, not typed as a
			     UUID (#3467). Empty imports the pages as root dashboards. -->
			<NcSelect
				v-model="parent"
				class="launchpad-confluence-import__parent"
				:inputLabel="t('launchpad', 'Parent dashboard')"
				:placeholder="
					t('launchpad', 'Leave empty to import as root dashboards')
				"
				:options="dashboardOptions"
				:loading="loadingDashboards"
				label="name"
				trackBy="uuid"
				inputId="launchpad-cfli-parent"
				data-test="confluence-import-parent" />

			<div class="launchpad-confluence-import__actions">
				<NcButton
					variant="secondary"
					:disabled="!selectedFile || running"
					data-test="confluence-dry-run"
					@click="runDryRun">
					<template #icon>
						<Eye :size="20" />
					</template>
					{{
						running === 'dry-run'
							? t('launchpad', 'Inspecting…')
							: t('launchpad', 'Dry-run preview')
					}}
				</NcButton>

				<NcButton
					variant="primary"
					:disabled="!selectedFile || running"
					data-test="confluence-import-submit"
					@click="runImport">
					<template #icon>
						<Upload :size="20" />
					</template>
					{{
						running === 'import'
							? t('launchpad', 'Importing…')
							: t('launchpad', 'Import dashboards')
					}}
				</NcButton>
			</div>

			<div v-if="dryRunResult" class="launchpad-confluence-import__result">
				<p>
					{{
						t(
							'launchpad',
							'{pages} pages, {attachments} attachments — would create {dashboards} dashboards.',
							{
								pages: dryRunResult.pageCount,
								attachments: dryRunResult.attachmentCount,
								dashboards: dryRunResult.estimatedDashboards,
							},
						)
					}}
				</p>
				<p
					v-if="dryRunResult.assetFolder"
					class="launchpad-confluence-import__sub">
					{{
						t('launchpad', 'Assets would be uploaded to {folder}', {
							folder: dryRunResult.assetFolder,
						})
					}}
				</p>
				<ul v-if="dryRunResult.warnings && dryRunResult.warnings.length > 0">
					<li v-for="(w, i) in dryRunResult.warnings" :key="i">
						{{ w }}
					</li>
				</ul>
			</div>

			<div v-if="importResult" class="launchpad-confluence-import__result">
				<p>
					{{
						t(
							'launchpad',
							'Imported {imported} dashboards, skipped {skipped}.',
							{
								imported: importResult.createdDashboardCount,
								skipped: importResult.skippedPageCount,
							},
						)
					}}
				</p>
				<p
					v-if="importResult.assetFolder"
					class="launchpad-confluence-import__sub">
					{{
						t('launchpad', 'Assets uploaded to {folder}', {
							folder: importResult.assetFolder,
						})
					}}
				</p>
				<ul v-if="importResult.errors && importResult.errors.length > 0">
					<li v-for="(err, i) in importResult.errors" :key="i">
						{{ err.pageId }}: {{ err.reason }}
					</li>
				</ul>
				<ul v-if="importResult.warnings && importResult.warnings.length > 0">
					<li v-for="(w, i) in importResult.warnings" :key="i">
						{{ w }}
					</li>
				</ul>
			</div>

			<span v-if="errorMessage" class="launchpad-confluence-import__error">
				{{ errorMessage }}
			</span>
		</div>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection, NcButton, NcSelect } from '@conduction/nextcloud-vue'
import Eye from 'vue-material-design-icons/Eye.vue'
import Upload from 'vue-material-design-icons/Upload.vue'
import FileDropZone from './FileDropZone.vue'
import { api } from '../../services/api.js'
import { logger } from '../../utils/logger.js'

export default {
	name: 'ConfluenceImport',

	components: {
		FileDropZone,
		CnSettingsSection,
		NcButton,
		NcSelect,
		Upload,
		Eye,
	},

	data() {
		return {
			selectedFile: null,
			parent: null,
			dashboards: [],
			loadingDashboards: false,
			running: '',
			errorMessage: '',
			dryRunResult: null,
			importResult: null,
		}
	},

	computed: {
		/**
		 * The dashboards the pages can go under, by name.
		 *
		 * @return {Array<{uuid: string, name: string}>}
		 * @spec openspec/specs/confluence-html-import/spec.md
		 */
		dashboardOptions() {
			return this.dashboards
				.filter((dashboard) => dashboard?.uuid)
				.map((dashboard) => ({
					uuid: dashboard.uuid,
					name: dashboard.name || dashboard.uuid,
				}))
		},
	},

	/** @spec openspec/specs/confluence-html-import/spec.md */
	async mounted() {
		this.loadingDashboards = true
		try {
			const { data } = await api.getVisibleDashboards()
			this.dashboards = Array.isArray(data) ? data : (data?.items ?? [])
		} catch (err) {
			logger.error('launchpad confluence import: dashboards not loaded', err)
		} finally {
			this.loadingDashboards = false
		}
	},

	methods: {
		/**
		 * Capture the chosen Confluence export from the file input.
		 *
		 * @param {File|null} file The dropped or chosen file.
		 * @spec openspec/specs/confluence-html-import/spec.md
		 */
		onFileSelected(file) {
			this.selectedFile = file ?? null
			this.dryRunResult = null
			this.importResult = null
			this.errorMessage = ''
		},

		/** @spec openspec/specs/confluence-html-import/spec.md */
		async runDryRun() {
			if (!this.selectedFile) return
			this.running = 'dry-run'
			this.errorMessage = ''
			this.importResult = null
			try {
				const response = await api.confluenceImportDryRun(this.selectedFile)
				this.dryRunResult = response.data
			} catch (err) {
				this.errorMessage =
					err?.response?.data?.error
					|| this.t(
						'launchpad',
						'Confluence dry-run failed. Please try again.',
					)
				logger.error('launchpad confluence dry-run failed', err)
			} finally {
				this.running = ''
			}
		},

		/** @spec openspec/specs/confluence-html-import/spec.md */
		async runImport() {
			if (!this.selectedFile) return
			this.running = 'import'
			this.errorMessage = ''
			this.dryRunResult = null
			try {
				const response = await api.confluenceImport(this.selectedFile, {
					parentUuid: this.parent?.uuid || null,
				})
				this.importResult = response.data
			} catch (err) {
				this.errorMessage =
					err?.response?.data?.error
					|| this.t(
						'launchpad',
						'Confluence import failed. Please try again.',
					)
				logger.error('launchpad confluence import failed', err)
			} finally {
				this.running = ''
			}
		},
	},
}
</script>

<style lang="scss" scoped>
.launchpad-confluence-import {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;

	&__hint {
		color: var(--color-text-maxcontrast);
		font-size: 0.9rem;
	}

	&__row {
		display: flex;
		align-items: center;
		gap: 0.75rem;

		&--column {
			flex-direction: column;
			align-items: flex-start;
		}
	}

	&__parent {
		width: 100%;
		max-width: 480px;
	}

	&__actions {
		display: flex;
		gap: 0.5rem;
	}

	&__error {
		color: var(--color-error-text);
	}

	&__sub {
		color: var(--color-text-maxcontrast);
		font-size: 0.85rem;
		margin: 0.25rem 0 0;
	}

	&__result {
		background: var(--color-background-hover);
		padding: 0.5rem 0.75rem;
		border-radius: var(--border-radius);
		width: 100%;

		ul {
			margin: 0.25rem 0 0 1.25rem;
			padding: 0;
		}
	}
}
</style>
