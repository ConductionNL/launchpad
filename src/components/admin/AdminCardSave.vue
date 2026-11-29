<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="admin-card-save">
		<NcButton
			variant="primary"
			:data-testid="testid"
			:disabled="disabled"
			@click="$emit('save')">
			{{ t('launchpad', 'Save') }}
		</NcButton>
	</div>
</template>

<script>
import { NcButton } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'

/**
 * AdminCardSave — the Save button at the right foot of an admin settings
 * card, as the LpBeheer* boards draw it.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-admin-settings-ui-req-aset-008
 */
export default {
	name: 'AdminCardSave',

	components: { NcButton },

	props: {
		/** The button's test id. */
		testid: {
			type: String,
			default: '',
		},

		/** Whether the button is disabled (loading or saving). */
		disabled: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['save'],

	methods: { t },
}
</script>

<style scoped>
.admin-card-save {
	display: flex;
	justify-content: flex-end;
	gap: 10px;
}
</style>
