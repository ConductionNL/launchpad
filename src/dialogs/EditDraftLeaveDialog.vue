<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnDialog
		:name="mode === 'cancel' ? t('launchpad', 'Discard changes?') : t('launchpad', 'Save changes?')"
		:kicker="dashboardName"
		:open="open"
		size="small"
		width="confirm"
		data-testid="edit-draft-leave-dialog"
		@update:open="onOpen">
		<p>
			{{ n('launchpad', 'This dashboard has {count} unsaved change.', 'This dashboard has {count} unsaved changes.', count, { count }) }}
		</p>
		<p class="edit-draft-leave__note" data-testid="edit-draft-note">
			{{ mode === 'cancel'
				? t('launchpad', 'Discard puts the dashboard back the way it was before you started. This cannot be undone.')
				: t('launchpad', 'You are leaving edit mode. Don\'t save puts the dashboard back the way it was before you started.') }}
		</p>
		<template #actions>
			<NcButton
				variant="secondary"
				class="cn-dialog__danger-outline"
				data-testid="edit-draft-discard"
				@click="$emit('choose', 'discard')">
				{{ mode === 'cancel' ? t('launchpad', 'Discard') : t('launchpad', 'Don\'t save') }}
			</NcButton>
			<NcButton
				:variant="mode === 'cancel' ? 'primary' : 'secondary'"
				data-testid="edit-draft-keep"
				@click="$emit('choose', 'keep')">
				{{ t('launchpad', 'Keep editing') }}
			</NcButton>
			<NcButton
				v-if="mode !== 'cancel'"
				variant="primary"
				:text="t('launchpad', 'Save')"
				data-testid="edit-draft-save"
				@click="$emit('choose', 'save')" />
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, NcButton } from '@conduction/nextcloud-vue'
import { n, t } from '@nextcloud/l10n'

/**
 * EditDraftLeaveDialog: asked when edit mode would end with unsaved
 * changes (board LpEdit). On leaving the dashboard or edit mode another
 * way than Save: "Save changes?" with Don't save, Keep editing and Save
 * (REQ-EDIT-003); on Cancel: "Discard changes?" with Discard and Keep
 * editing (REQ-EDIT-004). Closing the dialog keeps editing.
 *
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-leaving-with-unsaved-changes-asks-first-req-edit-003
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-cancel-discards-the-draft-req-edit-004
 */
export default {
	name: 'EditDraftLeaveDialog',

	components: {
		NcButton,
		CnDialog,
	},

	props: {
		/** Whether the dialog is shown. */
		open: {
			type: Boolean,
			default: false,
		},

		/** 'leave' asks to save, 'cancel' asks to discard. */
		mode: {
			type: String,
			default: 'leave',
			validator: (value) => ['leave', 'cancel'].includes(value),
		},

		/** The number of unsaved changes. */
		count: {
			type: Number,
			default: 0,
		},

		/** The dashboard being edited, the kicker above the title. */
		dashboardName: {
			type: String,
			default: '',
		},
	},

	emits: ['choose'],

	methods: {
		t,
		n,

		/**
		 * Closing the dialog (Escape, the close button) keeps editing.
		 *
		 * @param {boolean} open Whether it stays open.
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-leaving-with-unsaved-changes-asks-first-req-edit-003
		 */
		onOpen(open) {
			if (!open) {
				this.$emit('choose', 'keep')
			}
		},
	},
}
</script>

<style scoped>
.edit-draft-leave__note {
	color: var(--color-text-maxcontrast);
}
</style>
