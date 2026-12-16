<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<p class="discussion-widget-form" data-testid="discussion-form">
		{{
			t(
				'launchpad',
				"Shows the Talk conversation of the open dashboard to everyone it is shared with. Switch the conversation on or off in the dashboard's Sharing tab.",
			)
		}}
	</p>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import {
	NULLABLE_OBJECT_PROP,
	objectProp,
} from '../../../constants/propDefinitions.js'

/**
 * DiscussionWidgetForm: the `discussion` widget has no settings; its form
 * says what it shows and where its conversation is switched on.
 *
 * @spec openspec/changes/dashboard-discussion-widget/specs/dashboard-talk-leaf/spec.md#requirement-req-leaf-002-the-discussion-is-a-widget-on-shared-dashboards
 */
export default {
	name: 'DiscussionWidgetForm',

	props: {
		/** The placement being edited, or `null` in create mode. */
		// eslint-disable-next-line vue/no-unused-properties -- the form contract every widget form takes
		editingWidget: NULLABLE_OBJECT_PROP,

		/** Initial content values (registry defaults when not editing). */
		// eslint-disable-next-line vue/no-unused-properties -- the form contract every widget form takes
		value: objectProp({}),
	},

	emits: ['update:content'],

	methods: {
		t,

		/**
		 * The widget has no settings, so it can always be added.
		 *
		 * @return {Array<string>} No errors.
		 * @spec openspec/changes/dashboard-discussion-widget/specs/dashboard-talk-leaf/spec.md#requirement-req-leaf-002-the-discussion-is-a-widget-on-shared-dashboards
		 */
		validate() {
			return []
		},
	},
}
</script>

<style scoped>
.discussion-widget-form {
	margin: 0;
	color: var(--color-text-maxcontrast);
}
</style>
