<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="org-navigation-tab" data-test="org-navigation-tab">
		<OrgNavigationEditor :groups="groups" />
		<!-- Board LpBeheerNavigatie: the Footer card under the menu editor. -->
		<FooterSettings class="org-navigation-tab__footer" />
	</div>
</template>

<script>
import FooterSettings from '../FooterSettings.vue'
import OrgNavigationEditor from '../OrgNavigationEditor.vue'
import { LIST_PROP } from '../../../constants/propDefinitions.js'

/**
 * OrgNavigationTab — Beheer ▸ Org navigation tab. Hosts the relocated
 * org-wide navigation editor (REQ-ONAV-001..012), previously a flat section
 * inside `AdminSettings.vue`.
 */
export default {
	name: 'OrgNavigationTab',

	components: {
		FooterSettings,
		OrgNavigationEditor,
	},

	props: {
		/** Groups passed through to the editor for its group picker. */
		groups: LIST_PROP,
	},
}
</script>

<style scoped>
.org-navigation-tab__footer {
	margin-top: 32px;
}
</style>
