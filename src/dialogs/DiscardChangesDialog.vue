<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnDialog
		:name="t('launchpad', 'Discard changes?')"
		size="small"
		width="confirm"
		data-testid="discard-changes-dialog"
		@closing="$emit('keep')">
		<p>{{ t('launchpad', 'Your changes are not saved yet.') }}</p>
		<template #actions>
			<!-- REQ-DG-026 (board LpWijzigingenWeggooien): Keep editing is the
			     primary; Discard is outlined in the danger colour, as the
			     kit's CnPageLeaveDialog draws it. -->
			<NcButton
				variant="secondary"
				class="cn-dialog__danger-outline"
				data-testid="discard-changes-discard"
				@click="$emit('discard')">
				{{ t('launchpad', 'Discard') }}
			</NcButton>
			<NcButton
				variant="primary"
				data-testid="discard-changes-keep"
				@click="$emit('keep')">
				{{ t('launchpad', 'Keep editing') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, NcButton } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'

/**
 * DiscardChangesDialog: asked when a form dialog with unsaved changes is
 * closed by Cancel, Escape or the close button. Discard closes the form,
 * Keep editing (or closing this dialog) returns to it.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
 */
export default {
	name: 'DiscardChangesDialog',

	components: { CnDialog, NcButton },

	emits: ['discard', 'keep'],

	methods: { t },
}
</script>
