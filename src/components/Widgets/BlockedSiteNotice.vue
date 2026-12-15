<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		v-if="message"
		class="blocked-site-notice"
		role="status"
		data-testid="blocked-site-notice">
		<ShieldAlertOutline :size="iconSize" class="blocked-site-notice__icon" />
		<span class="blocked-site-notice__sentence">{{ message.sentence }}</span>
		<span class="blocked-site-notice__line">{{ message.line }}</span>
	</div>
</template>

<script>
import ShieldAlertOutline from 'vue-material-design-icons/ShieldAlertOutline.vue'
import { blockedMessage, blockedReason } from '../../utils/allowedSites.js'

/**
 * The sentence a widget shows in place of its content when its website is
 * refused by the mode, the list or the egress guard, with the line that says
 * where an administrator changes it (REQ-ASET-023). Icon and text, never
 * colour alone. Renders nothing for a refusal that names none of the reasons.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
 */
export default {
	name: 'BlockedSiteNotice',

	components: {
		ShieldAlertOutline,
	},

	props: {
		/** The refusal: a reason code, or a server answer with `reason`. */
		reason: {
			type: [String, Object],
			default: '',
		},

		/** The refused URL or host. */
		url: {
			type: String,
			default: '',
		},

		/** What the widget does with the website. */
		purpose: {
			type: String,
			default: 'fetch',
			validator: (value) => ['embed', 'fetch'].includes(value),
		},

		/** The icon size in pixels. */
		iconSize: {
			type: Number,
			default: 32,
		},
	},

	computed: {
		/**
		 * The sentence and the Security line, or null.
		 *
		 * @return {{sentence: string, line: string}|null}
		 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
		 */
		message() {
			const url = /^[a-z][a-z0-9+.-]*:\/\//i.test(this.url)
				? this.url
				: `https://${this.url}`
			return blockedMessage(blockedReason(this.reason), url, this.purpose)
		},
	},
}
</script>

<style scoped>
.blocked-site-notice {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 4px;
	padding: 12px;
	text-align: center;
	color: var(--color-main-text);
}

.blocked-site-notice__icon {
	color: var(--color-text-maxcontrast);
}

.blocked-site-notice__line {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
}
</style>
