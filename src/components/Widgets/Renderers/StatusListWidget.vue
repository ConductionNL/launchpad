<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="lp-status-list" data-testid="status-list-widget">
		<p v-if="items.length === 0" class="lp-status-list__empty">
			{{ t('launchpad', 'No rows yet: add them in the widget settings.') }}
		</p>
		<ul v-else class="lp-status-list__rows">
			<li
				v-for="(row, index) in items"
				:key="index"
				class="lp-status-list__row"
				data-testid="status-list-row">
				<span class="lp-status-list__text">
					<span class="lp-status-list__label">{{ row.label }}</span>
					<span v-if="row.note" class="lp-status-list__note">{{
						row.note
					}}</span>
				</span>
				<span
					v-if="row.value"
					class="lp-status-list__pill"
					:class="`lp-status-list__pill--${row.tone}`"
					:data-tone="row.tone"
					data-testid="status-list-pill"
					>{{ row.value }}</span
				>
			</li>
		</ul>
		<a
			v-if="link"
			class="lp-status-list__link"
			:href="link.href"
			data-testid="status-list-link"
			>{{ link.label }}</a
		>
	</div>
</template>

<script>
import { t } from '@nextcloud/l10n'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'

/** The tones a row's pill can take, as boards LpManagement draws them. */
export const STATUS_TONES = ['ok', 'warn', 'bad', 'neutral']

/**
 * The rows a status list shows: each with a label, kept only when it has
 * one; the note and the value as text; an unknown tone reads as neutral.
 *
 * @param {unknown} rows The stored `content.rows`.
 * @return {Array<{label: string, note: string, value: string, tone: string}>}
 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-001-a-status-list-shows-rows-with-a-coloured-value
 */
export function statusRows(rows) {
	const text = (value) =>
		typeof value === 'string' || typeof value === 'number'
			? String(value).trim()
			: ''
	return (Array.isArray(rows) ? rows : [])
		.filter((row) => row && typeof row === 'object' && text(row.label) !== '')
		.map((row) => ({
			label: text(row.label),
			note: text(row.note),
			value: text(row.value),
			tone: STATUS_TONES.includes(row.tone) ? row.tone : 'neutral',
		}))
}

/**
 * StatusListWidget: the `status-list` widget (board LpManagement's
 * Compliance and Security and access cards): rows with a label, a muted
 * note line under it and the value in a coloured pill (ok, warn, bad,
 * neutral), each row on a line of its own, and an optional link under the
 * rows. The rows are written in the widget; it reads no source.
 *
 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-001-a-status-list-shows-rows-with-a-coloured-value
 */
export default {
	name: 'StatusListWidget',

	props: {
		/**
		 * Persisted content: `{rows: [{label, note?, value?, tone?}], link?: {label, href}}`.
		 *
		 * @type {{rows?: Array<object>, link?: {label: string, href: string}}}
		 */
		content: OBJECT_PROP,
	},

	computed: {
		/**
		 * @return {Array<object>} The rows to show.
		 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-001-a-status-list-shows-rows-with-a-coloured-value
		 */
		items() {
			return statusRows(this.content?.rows)
		},

		/**
		 * @return {{label: string, href: string}|null} The link under the rows, when it has both.
		 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-001-a-status-list-shows-rows-with-a-coloured-value
		 */
		link() {
			const link = this.content?.link
			const label = typeof link?.label === 'string' ? link.label.trim() : ''
			const href = typeof link?.href === 'string' ? link.href.trim() : ''
			return label !== '' && href !== '' ? { label, href } : null
		},
	},

	methods: { t },
}
</script>

<style scoped>
.lp-status-list {
	display: flex;
	flex-direction: column;
	min-height: 0;
}

.lp-status-list__rows {
	margin: 0;
	padding: 0;
	list-style: none;
}

.lp-status-list__row {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 10px 0;
	border-top: 1px solid var(--color-border, #eef0f3);
}

.lp-status-list__text {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.lp-status-list__label {
	font-size: 14px;
	font-weight: 600;
}

.lp-status-list__note {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.lp-status-list__pill {
	flex: none;
	padding: 2px 10px;
	border-radius: 12px;
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;
	background: var(--color-background-dark, #f0f1f3);
	color: var(--color-main-text);
}

.lp-status-list__pill--ok {
	background: var(--color-success-light, #e7f3ea);
	color: var(--color-success-text, #1e6b2a);
}

.lp-status-list__pill--warn {
	background: var(--color-warning-light, #fff4de);
	color: var(--color-warning-text, #7a4f00);
}

.lp-status-list__pill--bad {
	background: var(--color-error-light, #fcedec);
	color: var(--color-error-text, #a30000);
}

.lp-status-list__link {
	padding: 10px 0;
	border-top: 1px solid var(--color-border, #eef0f3);
	font-size: 14px;
	font-weight: 600;
	color: var(--color-primary-element-text-dark, var(--color-primary-element));
}

.lp-status-list__empty {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}
</style>
