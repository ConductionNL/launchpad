<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!--
		The dialog shell (CnDialog) draws the header as LpVisibility does:
		"<widget> · <dashboard>" as the kicker above the title "Who sees this
		widget?", which is the dialog's accessible name, and the close button
		in line (REQ-CVUI-006; REVIEW-LAUNCHPAD 37, dialog-shell 3.3).
	-->
	<CnDialog
		v-if="open"
		:name="t('launchpad', 'Who sees this widget?')"
		:kicker="subtitle"
		size="normal"
		@closing="$emit('close')"
		@update:open="onOpenChange">
		<div class="visibility-rules" data-test="visibility-rules-modal">
			<ConditionalVisibilityEditor
				:placementId="placementId"
				:availableGroups="offeredGroups"
				:ruleMatch="ruleMatch"
				:draft="draft"
				data-test="conditional-visibility-editor"
				@ruleAdded="$emit('ruleAdded')"
				@ruleUpdated="$emit('ruleUpdated')"
				@ruleRemoved="$emit('ruleRemoved')"
				@ruleMatchChanged="$emit('ruleMatchChanged', $event)" />
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import ConditionalVisibilityEditor from '../components/Widgets/ConditionalVisibilityEditor.vue'
import { FLAG_PROP, LIST_PROP } from '../constants/propDefinitions.js'
import { api } from '../services/api.js'

/**
 * VisibilityRulesModal — "Who sees this widget?" (board LpVisibility,
 * conditional-visibility-editor REQ-CVUI-001 and REQ-CVUI-006). Titled with
 * the widget and the dashboard under it; opens from the widget's menu and
 * its right-click menu in edit mode, and hosts `ConditionalVisibilityEditor`
 * as its single section body; all rule builder/list/preview behaviour lives
 * there.
 */
export default {
	name: 'VisibilityRulesModal',

	components: {
		CnDialog,
		ConditionalVisibilityEditor,
	},

	props: {
		/** Placement id whose rules are being edited. */
		placementId: {
			type: [Number, String],
			default: null,
		},

		/** Whether the modal is shown. */
		open: FLAG_PROP,

		/** Optional group-id list for the group-rule picker. */
		availableGroups: LIST_PROP,

		/** The widget's title, shown under the dialog title. */
		widgetTitle: {
			type: String,
			default: '',
		},

		/** The dashboard's name, shown after the widget's title. */
		dashboardName: {
			type: String,
			default: '',
		},

		/** How the widget's include rules combine: `any` or `all`. */
		ruleMatch: {
			type: String,
			default: 'any',
		},

		/** REQ-EDIT-001: the open edit-mode draft the dialog writes, or null. */
		draft: {
			type: Object,
			default: null,
		},
	},

	emits: ['close', 'ruleAdded', 'ruleUpdated', 'ruleRemoved', 'ruleMatchChanged'],

	data() {
		return {
			loadedGroups: [],
		}
	},

	computed: {
		/**
		 * The kicker above the title: "<widget> · <dashboard>", or whichever
		 * of the two is known.
		 *
		 * @return {string} the line, empty when neither is known.
		 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility-editor/spec.md#requirement-the-rules-dialog-as-lpzichtbaarheid-draws-it-req-cvui-006
		 */
		subtitle() {
			return [this.widgetTitle, this.dashboardName]
				.filter((part) => part)
				.join(' · ')
		},

		/**
		 * The groups the pickers offer: the passed list, else the instance's groups.
		 *
		 * @spec openspec/specs/conditional-visibility-editor/spec.md#requirement-req-cvui-002-per-rule-row-editor-for-all-four-rule-types
		 */
		offeredGroups() {
			return this.availableGroups.length > 0
				? this.availableGroups
				: this.loadedGroups
		},
	},

	watch: {
		open: {
			immediate: true,
			/**
			 * Read the groups on opening when none were passed.
			 *
			 * @param {boolean} isOpen whether the modal is shown.
			 * @spec openspec/specs/conditional-visibility-editor/spec.md#requirement-req-cvui-002-per-rule-row-editor-for-all-four-rule-types
			 */
			handler(isOpen) {
				if (isOpen && this.availableGroups.length === 0) {
					this.loadGroups()
				}
			},
		},
	},

	methods: {
		/**
		 * Close when the dialog shell reports it closed (Escape, backdrop or
		 * its close button).
		 *
		 * @param {boolean} open Whether the shell wants to be open.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility-editor/spec.md#requirement-the-rules-dialog-as-lpzichtbaarheid-draws-it-req-cvui-006
		 */
		onOpenChange(open) {
			if (!open) {
				this.$emit('close')
			}
		},

		t,

		/**
		 * Read the groups a rule may name as `{id, displayName}`: every group
		 * for an administrator, the owner's own groups for anyone else (#97).
		 * Without an answer the list stays empty, and a stored rule still
		 * shows the groups it names.
		 *
		 * @spec openspec/specs/conditional-visibility-editor/spec.md#requirement-req-cvui-002-per-rule-row-editor-for-all-four-rule-types
		 */
		async loadGroups() {
			try {
				const res = await api.getVisibilityGroups()
				const groups = res?.data?.groups
				this.loadedGroups = Array.isArray(groups) ? groups : []
			} catch {
				this.loadedGroups = []
			}
		},
	},
}
</script>

<style scoped>
.visibility-rules {
	padding: 0;
}
</style>
