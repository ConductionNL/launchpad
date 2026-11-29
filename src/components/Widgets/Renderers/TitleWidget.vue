<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="lp-title-widget"
		:class="{ 'lp-title-widget--one-line': oneLine }"
		data-testid="title-widget">
		<h1 class="lp-title-widget__title" data-testid="title-widget-title">
			{{ name }}
		</h1>
		<p v-if="subline !== ''" class="lp-title-widget__subline" data-testid="title-widget-subline">
			{{ subline }}
		</p>
	</div>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import { getCanonicalLocale } from '@nextcloud/l10n'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import { descriptionLine, greetingLine, titleContent } from '../../../utils/titleWidget.js'

/**
 * The reader's display name, '' when unknown.
 *
 * @return {string}
 */
function readerDisplayName() {
	try {
		return String(getCurrentUser()?.displayName ?? '')
	} catch {
		return ''
	}
}

/**
 * The reader's locale, undefined when unknown.
 *
 * @return {string|undefined}
 */
function readerLocale() {
	try {
		return getCanonicalLocale() || undefined
	} catch {
		return undefined
	}
}

/**
 * TitleWidget: the `title` widget (board LpTitelWidget). The dashboard's name
 * in the reader's language as the page's h1, on the page ground without a
 * card, with one subline under it: the greeting with date and week, the
 * description line, or nothing. At one row high only the title shows, on one
 * line. The widget stores no title text; the page provides the dashboard as
 * `dashboardTitleContext`.
 *
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-dashboard-title-is-a-widget-req-ttl-001
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
 */
export default {
	name: 'TitleWidget',

	inject: {
		/**
		 * The open dashboard and the reader's relation to it:
		 * `{dashboard, source, isDefault, permissionLevel}`, or a ref to it.
		 */
		dashboardTitleContext: { from: 'dashboardTitleContext', default: null },
	},

	props: {
		/** Persisted content: `{subline, greeting, showDate, showWeek}`. */
		content: OBJECT_PROP,
		/** The placement, for its height. */
		placement: OBJECT_PROP,
		/**
		 * The moment the greeting and the dates are written for; the time
		 * the widget mounts when left out.
		 */
		now: {
			type: Date,
			default: null,
		},
	},

	emits: ['loaded'],

	computed: {
		/**
		 * @return {object} The dashboard context, unwrapped from a ref.
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-route-renders-the-title-widget-the-same-req-ttl-007
		 */
		context() {
			const provided = this.dashboardTitleContext
			const value = provided && typeof provided === 'object' && 'value' in provided ? provided.value : provided
			return value ?? {}
		},

		/**
		 * @return {string} The dashboard's name.
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-dashboard-title-is-a-widget-req-ttl-001
		 */
		name() {
			return String(this.context.dashboard?.name ?? '').trim()
		},

		/**
		 * @return {boolean} Whether the widget is one row high: the title only.
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-title-widget-moves-and-resizes-like-any-widget-req-ttl-004
		 */
		oneLine() {
			return Number(this.placement?.gridHeight ?? 2) <= 1
		},

		/**
		 * @return {string} The line under the title, '' for none.
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		subline() {
			if (this.oneLine) {
				return ''
			}
			const content = titleContent(this.content)
			const now = this.now ?? new Date()
			if (content.subline === 'greeting') {
				return greetingLine(content, { displayName: readerDisplayName(), now, locale: readerLocale() })
			}
			if (content.subline === 'description') {
				return descriptionLine(this.context, now, readerLocale())
			}
			return ''
		},
	},

	mounted() {
		this.$emit('loaded')
	},
}
</script>

<style scoped>
/* Board LpTitelWidget: the title and its line, centred in the cell, each on
   one line with an ellipsis. */
.lp-title-widget {
	display: flex;
	flex-direction: column;
	justify-content: center;
	gap: 4px;
	height: 100%;
	min-width: 0;
	padding: 0 8px;
	box-sizing: border-box;
}

.lp-title-widget__title {
	margin: 0;
	font-size: 28px;
	font-weight: 700;
	line-height: 1.15;
	color: var(--color-main-text);
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

.lp-title-widget__subline {
	margin: 0;
	font-size: 15px;
	color: var(--color-text-maxcontrast);
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

/* On one column the title is 24px and its line may wrap (LpMobiel). */
@media (max-width: 640px) {
	.lp-title-widget__title {
		font-size: 24px;
		line-height: 1.2;
	}

	.lp-title-widget__subline {
		font-size: 14px;
		line-height: 1.4;
		white-space: normal;
	}
}
</style>
