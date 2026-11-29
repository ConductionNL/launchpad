<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnSettingsSection
		:name="t('launchpad', 'Export and import')"
		class="launchpad-export-import">
		<p class="launchpad-export-import__hint">
			{{
				t(
					'launchpad',
					'Download a versioned ZIP archive of all dashboards in this LaunchPad instance, or upload a previously exported archive to restore or migrate it. The archive is portable across Nextcloud installations.',
				)
			}}
		</p>

		<!-- Export controls -->
		<div class="launchpad-export-import__row">
			<NcButton
				variant="primary"
				:disabled="exporting"
				data-test="export-site-button"
				@click="exportSite">
				<template #icon>
					<Download :size="20" />
				</template>
				{{
					exporting
						? t('launchpad', 'Exporting…')
						: t('launchpad', 'Download all dashboards')
				}}
			</NcButton>
			<span v-if="exportError" class="launchpad-export-import__error">
				{{ exportError }}
			</span>
		</div>

		<hr class="launchpad-export-import__divider" />

		<!-- Import controls -->
		<div
			class="launchpad-export-import__row launchpad-export-import__row--column">
			<label
				for="launchpad-import-file"
				class="launchpad-export-import__label">
				{{ t('launchpad', 'Import a dashboard archive (.zip)') }}
			</label>
			<input
				id="launchpad-import-file"
				type="file"
				accept=".zip,application/zip"
				data-test="import-file-input"
				@change="onFileSelected" />

			<NcCheckboxRadioSwitch v-model="preserveUuids">
				{{
					t(
						'launchpad',
						'Preserve original dashboard UUIDs (fail on collision)',
					)
				}}
			</NcCheckboxRadioSwitch>

			<NcButton
				variant="primary"
				:disabled="!selectedFile || importing"
				data-test="import-submit"
				@click="runImport">
				<template #icon>
					<Upload :size="20" />
				</template>
				{{
					importing
						? t('launchpad', 'Importing…')
						: t('launchpad', 'Upload archive')
				}}
			</NcButton>

			<div v-if="importResult" class="launchpad-export-import__result">
				<p>
					{{
						t(
							'launchpad',
							'Imported {imported} dashboards, skipped {skipped}.',
							{
								imported: importResult.importedDashboardCount,
								skipped: importResult.skippedDashboardCount,
							},
						)
					}}
				</p>
				<ul v-if="importResult.errors && importResult.errors.length > 0">
					<li v-for="(err, idx) in importResult.errors" :key="idx">
						{{ err.message || err.type }}
					</li>
				</ul>
			</div>

			<span v-if="importError" class="launchpad-export-import__error">
				{{ importError }}
			</span>
		</div>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection, NcButton, NcCheckboxRadioSwitch } from '@conduction/nextcloud-vue'
import Download from 'vue-material-design-icons/Download.vue'
import Upload from 'vue-material-design-icons/Upload.vue'
import { api } from '../../services/api.js'
import { logger } from '../../utils/logger.js'

export default {
	name: 'DashboardExportImport',

	components: {
		CnSettingsSection,
		NcButton,
		NcCheckboxRadioSwitch,
		Download,
		Upload,
	},

	data() {
		return {
			exporting: false,
			exportError: '',
			selectedFile: null,
			importing: false,
			importError: '',
			importResult: null,
			preserveUuids: false,
		}
	},

	methods: {
		/** @spec openspec/specs/dashboard-export-import/spec.md */
		async exportSite() {
			this.exporting = true
			this.exportError = ''
			try {
				const response = await api.exportDashboards({ scope: 'site' })
				this.downloadBlob(response.data, this.suggestedFilename())
			} catch (err) {
				this.exportError = this.t(
					'launchpad',
					'Export failed. Please try again.',
				)
				logger.error('launchpad export failed', err)
			} finally {
				this.exporting = false
			}
		},

		/**
		 * Capture the chosen archive from the file input.
		 *
		 * @param {Event} event The input's change event.
		 * @spec openspec/specs/dashboard-export-import/spec.md
		 */
		onFileSelected(event) {
			const files = event?.target?.files
			this.selectedFile = files && files.length > 0 ? files[0] : null
			this.importResult = null
			this.importError = ''
		},

		/** @spec openspec/specs/dashboard-export-import/spec.md */
		async runImport() {
			if (!this.selectedFile) return
			this.importing = true
			this.importError = ''
			this.importResult = null
			try {
				const response = await api.importDashboards(this.selectedFile, {
					preserveUuids: this.preserveUuids,
				})
				this.importResult = response.data
			} catch (err) {
				const data = err?.response?.data
				if (data && Array.isArray(data.errors)) {
					this.importResult = data
				} else if (typeof data?.error === 'string' && data.error !== '') {
					// Show the server's reason. It used to be swallowed in
					// favour of "please try again", so an admin whose archive
					// was refused for a nameable reason (no manifest.json, not
					// a ZIP, a schema version this LaunchPad cannot read) was
					// told only that something went wrong, and REQ-EXIM-009's
					// "instruct the user to upgrade" could never reach them.
					this.importError = this.t(
						'launchpad',
						'Import failed: {reason}',
						{ reason: data.error },
					)
				} else {
					this.importError = this.t(
						'launchpad',
						'Import failed. Please try again.',
					)
				}
				logger.error('launchpad import failed', err)
			} finally {
				this.importing = false
			}
		},

		/**
		 * Save a response blob to disk via a synthetic anchor click.
		 *
		 * @param {Blob} blob The archive returned by the export endpoint.
		 * @param {string} filename Name to save the download as.
		 * @spec openspec/specs/dashboard-export-import/spec.md
		 */
		downloadBlob(blob, filename) {
			const url = window.URL.createObjectURL(blob)
			const link = document.createElement('a')
			link.href = url
			link.download = filename
			document.body.appendChild(link)
			link.click()
			document.body.removeChild(link)
			window.URL.revokeObjectURL(url)
		},

		/** @spec openspec/specs/dashboard-export-import/spec.md */
		suggestedFilename() {
			const stamp = new Date()
				.toISOString()
				.replace(/[-:T.Z]/g, '')
				.slice(0, 14)
			return `launchpad-export-${stamp}.zip`
		},
	},
}
</script>

<style lang="scss" scoped>
.launchpad-export-import {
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

	&__label {
		font-weight: 600;
	}

	&__divider {
		border: none;
		border-top: 1px solid var(--color-border);
		margin: 0.5rem 0;
	}

	&__error {
		color: var(--color-error);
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
