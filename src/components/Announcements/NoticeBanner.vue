<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="notice-banner"
		:class="[`notice-banner--${level}`, { 'notice-banner--read': read && !preview }]"
		:role="level === 'warning' ? 'alert' : 'status'"
		data-test="notice-banner">
		<span class="notice-banner__icon" aria-hidden="true">
			<AlertOutline v-if="level === 'warning'" :size="20" />
			<InformationOutline v-else :size="20" />
		</span>
		<div class="notice-banner__text">
			<span class="notice-banner__level hidden-visually">{{ levelLabel }}</span>
			<strong class="notice-banner__title">{{ notice.title }}</strong>
			<span v-if="notice.body" class="notice-banner__body">{{ notice.body }}</span>
		</div>
		<!-- Board LpIntranet: a white "Read" button with a check, then an outlined x.
		     Review item 25: once confirmed the bar changes at once, to a calm
		     confirmed state with a check and "Read", and stays so after a reload. -->
		<div v-if="!preview" class="notice-banner__actions">
			<button
				type="button"
				class="notice-banner__confirm"
				:class="{ 'notice-banner__confirm--read': read }"
				:aria-pressed="read ? 'true' : 'false'"
				:aria-label="read ? t('launchpad', 'Read') : t('launchpad', 'Mark as read')"
				:title="read ? t('launchpad', 'Read') : t('launchpad', 'Mark as read')"
				data-test="notice-confirm"
				@click="onConfirm">
				<CheckCircle v-if="read" :size="16" />
				<Check v-else :size="16" />
				<span>{{ t('launchpad', 'Read') }}</span>
			</button>
			<button
				type="button"
				class="notice-banner__dismiss"
				:aria-label="t('launchpad', 'Close notice')"
				:title="t('launchpad', 'Close notice')"
				data-test="notice-dismiss"
				@click="$emit('confirm', notice.uuid, 'x')">
				<Close :size="16" />
			</button>
		</div>
	</div>
</template>

<script>
import { t } from '@nextcloud/l10n'
import AlertOutline from 'vue-material-design-icons/AlertOutline.vue'
import Check from 'vue-material-design-icons/Check.vue'
import CheckCircle from 'vue-material-design-icons/CheckCircle.vue'
import Close from 'vue-material-design-icons/Close.vue'
import InformationOutline from 'vue-material-design-icons/InformationOutline.vue'

/**
 * NoticeBanner — one notice above the dashboard grid (REQ-ANN-005). The
 * level shows by icon and by text, not by colour alone. Every notice has the
 * read row (REQ-ANN-007): the check ("Read", filled once confirmed) and the
 * x; both emit `confirm` with the kind. A stored "may not be dismissed"
 * setting is ignored (announcements-managed-in-settings D4). The preview on
 * the Announcements tab renders this same component with `preview` set.
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-notices-show-above-every-targeted-dashboard-for-their-period-req-ann-005
 */
export default {
	name: 'NoticeBanner',

	components: { AlertOutline, Check, CheckCircle, Close, InformationOutline },

	props: {
		/** The notice, as the announcements API returns it. */
		notice: {
			type: Object,
			required: true,
		},

		/** Rendered in the editor's preview: no read row. */
		preview: {
			type: Boolean,
			default: false,
		},

		/** The reader confirmed it: the check is filled. */
		read: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['confirm'],

	computed: {
		/** @return {string} `warning` or `info`. */
		level() {
			return this.notice.level === 'warning' ? 'warning' : 'info'
		},

		/** @return {string} The level as text. */
		levelLabel() {
			return this.level === 'warning' ? t('launchpad', 'Warning') : t('launchpad', 'Information')
		},
	},

	methods: {
		t,

		/**
		 * The check: confirm once; a confirmed notice stays as it is.
		 *
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-notices-show-above-every-targeted-dashboard-for-their-period-req-ann-005
		 */
		onConfirm() {
			if (!this.read) {
				this.$emit('confirm', this.notice.uuid, 'check')
			}
		},
	},
}
</script>

<style scoped>
/* LpIntranet: a full-width bar under the page header, title in bold and the
   body beside it. */
.notice-banner {
	display: flex;
	align-items: center;
	gap: 10px 16px;
	padding: 12px 28px;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 15px;
}

.notice-banner--warning {
	background: var(--color-primary-element-hover);
	color: var(--color-primary-element-text);
}

.notice-banner__icon {
	display: flex;
	flex: none;
}

.notice-banner__text {
	display: flex;
	flex: 1;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 4px 16px;
	min-width: 0;
}

.notice-banner__title {
	font-weight: 600;
}

.notice-banner__body {
	flex: 1 1 260px;
}

.notice-banner__actions {
	display: flex;
	flex: none;
	gap: 6px;
}

/* Board LpIntranet: the check is a white 32px button with its label, the x an
   outlined square beside it. */
.notice-banner__confirm,
.notice-banner__dismiss {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: 6px;
	box-sizing: border-box;
	height: 32px;
	min-height: 32px;
	margin: 0;
	border-radius: 8px;
	font: inherit;
	font-size: 13px;
	font-weight: 600;
	cursor: pointer;
}

.notice-banner__confirm {
	padding: 0 12px;
	border: 0;
	background: var(--color-main-background);
	color: var(--color-primary-element);
}

.notice-banner__dismiss {
	width: 32px;
	padding: 0;
	border: 1px solid currentColor;
	background: transparent;
	color: inherit;
	opacity: 0.85;
}

.notice-banner__confirm:hover,
.notice-banner__dismiss:hover {
	filter: brightness(0.95);
}

.notice-banner__confirm:focus-visible,
.notice-banner__dismiss:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

/* Confirmed: the bar turns calm at once (no brand fill), and the check reads
   as done rather than as an action. */
.notice-banner--read:not(#notice-banner-a) {
	background: var(--color-background-dark);
	color: var(--color-main-text);
}

.notice-banner--read .notice-banner__body:not(#notice-banner-a) {
	color: var(--color-text-maxcontrast);
}

.notice-banner__confirm--read {
	background: transparent;
	color: var(--color-success-text, var(--color-success));
	cursor: default;
}

.notice-banner__confirm--read:hover {
	filter: none;
}

.notice-banner--warning .notice-banner__body {
	color: var(--color-primary-element-light);
}
</style>
