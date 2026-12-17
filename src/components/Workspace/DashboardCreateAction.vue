<!-- SPDX-License-Identifier: EUPL-1.2 -->

<!--
  - @visual exclude Draws nothing: a declaration the top bar reads.
  -->

<template>
	<!--
		REQ-DCA-003: the start page's create action, declared for the top bar.
		A start page has no app navigation, so there is no create button of
		the app's own for a house style to name its written create button
		after; this link is that declaration, in the reader's language. It is
		hidden, so it adds nothing to the page or to its accessibility tree;
		the house style's create button (thematiq) reads it and follows it.
	-->
	<a
		v-if="action"
		hidden
		data-page-create
		data-testid="dashboard-create-action"
		:href="action.href"
		>{{ action.label }}</a
	>
</template>

<script>
import { getRootUrl } from '@nextcloud/router'
import { NULLABLE_OBJECT_PROP } from '../../constants/propDefinitions.js'
import { readerText } from '../../utils/readerLanguage.js'

/**
 * The open dashboard's create action (`createAction`, REQ-DCA-001) as a
 * hidden `[data-page-create]` link: the label in the reader's language and
 * the path on this Nextcloud.
 *
 * @spec openspec/changes/dashboard-create-action/specs/dashboard-create-action/spec.md#requirement-req-dca-003-the-start-page-declares-its-create-action-for-the-top-bar
 */
export default {
	name: 'DashboardCreateAction',

	props: {
		/** The open dashboard, or null. */
		dashboard: NULLABLE_OBJECT_PROP,
	},

	computed: {
		/**
		 * The action to declare, or null without a usable one.
		 *
		 * @return {{label: string, href: string}|null}
		 *
		 * @spec openspec/specs/dashboard-create-action/spec.md#requirement-req-dca-001-a-dashboard-may-name-one-create-action
		 */
		action() {
			const stored = this.dashboard?.createAction
			if (
				!stored
				|| typeof stored.href !== 'string'
				|| !stored.href.startsWith('/')
				|| stored.href.startsWith('//')
			) {
				return null
			}
			const label = readerText(stored.label)
			if (typeof label !== 'string' || label.trim() === '') {
				return null
			}
			return { label: label.trim(), href: (getRootUrl() || '') + stored.href }
		},
	},
}
</script>
