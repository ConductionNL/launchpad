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
				{{ message }}
			</p>
			<p class="restore-version__note">
				{{ t('launchpad', 'The current state stays in the list, so you can always go back. The restored version becomes a draft: colleagues see the published version until you publish.') }}
			</p>
		</template>
		<template #actions>
			<NcButton
				variant="secondary"
				data-cn-dialog-cancel
				@click="$emit('update:open', false)">
				{{ t('launchpad', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				data-testid="restore-version-confirm"
				@click="$emit('confirm')">
				<template #icon>
					<Restore :size="20" />
				</template>
				{{ t('launchpad', 'Restore') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, NcButton } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import Restore from 'vue-material-design-icons/Restore.vue'
import { NULLABLE_OBJECT_PROP, REQUIRED_FLAG_PROP } from '../constants/propDefinitions.js'
import { versionMoment } from '../utils/publication.js'

/**
 * RestoreVersionDialog: the question before a version is restored (board
 * LpRestoreVersion). Restoring makes a draft; it never publishes.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
 */
export default {
	name: 'RestoreVersionDialog',

	components: { CnDialog, NcButton, Restore },

	props: {
		open: REQUIRED_FLAG_PROP,
		/** The version to restore: `versionNumber`, `createdAt`, `createdBy`, `createdByName`. */
		version: NULLABLE_OBJECT_PROP,
	},

	emits: ['update:open', 'confirm'],

	computed: {
		/**
		 * @return {string} Which version the dashboard goes back to.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
		 */
		message() {
			return t('launchpad', 'The dashboard goes back to how it was on {date} (version {number}, {name}).', {
				date: versionMoment(this.version?.createdAt),
				number: this.version?.versionNumber ?? '',
				name: this.version?.createdByName || this.version?.createdBy || '',
			})
		},
	},

	methods: { t },
}
</script>

<style scoped>
.restore-version__note {
	margin-top: 12px;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
}
</style>
