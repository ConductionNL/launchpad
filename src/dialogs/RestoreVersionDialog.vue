<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnDialog
		:name="t('launchpad', 'Restore this version?')"
		:kicker="t('launchpad', 'Dashboard settings · Versions')"
		width="confirm"
		:open="open"
		@update:open="$emit('update:open', $event)">
		<template #default>
			<p data-testid="restore-version-message">
				{{ message
				}}<template v-if="unsavedChanges > 0">
					{{
						t(
							'launchpad',
							'The changes you have not saved yet will be lost.',
						)
					}}
				</template>
			</p>
			<!-- Board LpRestoreVersion: what the restore changes on the page. -->
			<ul
				v-if="changeLines.length > 0"
				class="restore-version__changes"
				data-testid="restore-version-changes">
				<li
					v-for="(line, index) in changeLines"
					:key="index"
					:class="'restore-version__change--' + line.kind"
					data-testid="restore-version-change">
					{{ line.text }}
				</li>
			</ul>
			<p class="restore-version__note" data-testid="restore-version-note">
				{{ note }}
			</p>
		</template>
		<template #actions>
			<template v-if="unsavedChanges > 0">
				<!-- With unsaved changes, saving first is the main action (board LpRestoreVersion, draft variant). -->
				<NcButton
					variant="secondary"
					data-testid="restore-version-without-saving"
					@click="confirm">
					{{ t('launchpad', 'Restore without saving') }}
				</NcButton>
				<NcButton
					variant="primary"
					data-testid="restore-version-save-first"
					@click="$emit('saveFirst')">
					<template #icon>
						<ContentSave :size="20" />
					</template>
					{{ t('launchpad', 'Save first') }}
				</NcButton>
			</template>
			<template v-else>
				<NcButton
					variant="secondary"
					data-cn-dialog-cancel
					@click="$emit('update:open', false)">
					{{ t('launchpad', 'Cancel') }}
				</NcButton>
				<NcButton
					variant="primary"
					data-testid="restore-version-confirm"
					@click="confirm">
					<template #icon>
						<Restore :size="20" />
					</template>
					{{ t('launchpad', 'Restore') }}
				</NcButton>
			</template>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, NcButton } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import ContentSave from 'vue-material-design-icons/ContentSave.vue'
import Restore from 'vue-material-design-icons/Restore.vue'
import {
	NULLABLE_OBJECT_PROP,
	REQUIRED_FLAG_PROP,
	TEXT_PROP,
} from '../constants/propDefinitions.js'
import { api } from '../services/api.js'
import { useWidgetStore } from '../stores/widgets.js'
import { logger } from '../utils/logger.js'
import { versionMoment } from '../utils/publication.js'
import { restoreChanges } from '../utils/restoreChanges.js'

/**
 * RestoreVersionDialog: the question before a version is restored (board
 * LpRestoreVersion). Restoring makes a draft; it never publishes.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
 */
export default {
	name: 'RestoreVersionDialog',

	components: { CnDialog, NcButton, ContentSave, Restore },

	props: {
		open: REQUIRED_FLAG_PROP,
		/** The version to restore: `versionNumber`, `createdAt`, `createdBy`, `createdByName`. */
		version: NULLABLE_OBJECT_PROP,
		/** The dashboard, to read what the restore changes and keeps; empty shows neither. */
		dashboardUuid: TEXT_PROP,
		/** Unsaved changes in the open draft: above 0, Save first becomes the main action. */
		unsavedChanges: {
			type: Number,
			default: 0,
		},
	},

	emits: ['update:open', 'confirm', 'saveFirst'],

	/** @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003 */
	data() {
		return {
			changes: [],
			keptAs: null,
		}
	},

	computed: {
		/**
		 * @return {string} Which version the dashboard goes back to.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
		 */
		message() {
			return t(
				'launchpad',
				'The dashboard goes back to how it was on {date} (version {number}, {name}).',
				{
					date: versionMoment(this.version?.createdAt),
					number: this.version?.versionNumber ?? '',
					name:
						this.version?.createdByName || this.version?.createdBy || '',
				},
			)
		},

		/**
		 * @return {Array<{kind: string, text: string}>} One line per change.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
		 */
		changeLines() {
			return this.changes.map((change) => {
				if (change.kind === 'back') {
					return {
						kind: change.kind,
						text: t('launchpad', 'Widget {name} comes back', {
							name: change.name,
						}),
					}
				}
				if (change.kind === 'gone') {
					return {
						kind: change.kind,
						text: t('launchpad', 'Widget {name} disappears', {
							name: change.name,
						}),
					}
				}
				return {
					kind: change.kind,
					text: t('launchpad', '{name} is {width} wide again', {
						name: change.name,
						width: change.width,
					}),
				}
			})
		},

		/**
		 * @return {string} Where the current state stays, and what a restore makes.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
		 */
		note() {
			if (this.unsavedChanges > 0) {
				return t(
					'launchpad',
					'Save first if you want to keep them. You can still restore afterwards.',
				)
			}
			if (this.keptAs !== null) {
				return t(
					'launchpad',
					'The current state stays as version {number}, so you can always go back. The restored version becomes a draft: colleagues see the published version until you publish.',
					{ number: this.keptAs },
				)
			}
			return t(
				'launchpad',
				'The current state stays in the list, so you can always go back. The restored version becomes a draft: colleagues see the published version until you publish.',
			)
		},
	},

	/** @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003 */
	mounted() {
		this.loadPreview()
	},

	methods: {
		t,

		/**
		 * Read the version and what the restore keeps, for the change list and
		 * the version number in the note. A failed read leaves both out.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
		 */
		async loadPreview() {
			const number = this.version?.versionNumber
			if (!this.dashboardUuid || number === undefined || number === null) {
				return
			}
			try {
				const { data } = await api.fetchVersion(this.dashboardUuid, number)
				const snapshot =
					typeof data?.snapshot === 'string'
						? JSON.parse(data.snapshot)
						: data?.snapshot
				const keptAs = Number(data?.restore?.keptAs)
				this.keptAs = Number.isFinite(keptAs) && keptAs > 0 ? keptAs : null
				if (Array.isArray(data?.restore?.placements)) {
					this.changes = restoreChanges(
						snapshot?.placements,
						data.restore.placements,
						useWidgetStore().availableWidgets,
					)
				}
			} catch (error) {
				logger.warn('The version to restore could not be read:', error)
			}
		},

		/**
		 * Restore: the host restores and, with `keptAs`, can offer Undo.
		 *
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
		 */
		confirm() {
			this.$emit('confirm', { keptAs: this.keptAs })
		},
	},
}
</script>

<style scoped>
.restore-version__changes {
	margin: 12px 0 0;
	padding: 0;
	list-style: none;
}

.restore-version__changes li {
	padding: 4px 0;
}

.restore-version__note {
	margin-top: 12px;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
}
</style>
