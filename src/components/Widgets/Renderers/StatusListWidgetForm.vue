<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="status-list-widget-form" data-testid="status-list-form">
		<fieldset
			v-for="(row, index) in rows"
			:key="row.key"
			class="status-list-widget-form__row"
			data-testid="status-list-form-row">
			<legend class="status-list-widget-form__legend">
				{{ t('launchpad', 'Row {number}', { number: index + 1 }) }}
			</legend>
			<CnTranslatableTextField
				:modelValue="row.label"
				:label="t('launchpad', 'Label')"
				:required="true"
				data-testid="status-list-form-label"
				@update:modelValue="change(index, { label: $event })" />
			<CnTranslatableTextField
				:modelValue="row.note"
				:label="t('launchpad', 'Line under the label')"
				data-testid="status-list-form-note"
				@update:modelValue="change(index, { note: $event })" />
			<div class="status-list-widget-form__value">
				<CnTranslatableTextField
					:modelValue="row.value"
					:label="t('launchpad', 'Value')"
					data-testid="status-list-form-value"
					@update:modelValue="change(index, { value: $event })" />
				<label class="status-list-widget-form__tone">
					<span>{{ t('launchpad', 'Colour') }}</span>
					<select
						:value="row.tone"
						data-testid="status-list-form-tone"
						@change="change(index, { tone: $event.target.value })">
						<option
							v-for="tone in toneOptions"
							:key="tone.value"
							:value="tone.value">
							{{ tone.label }}
						</option>
					</select>
				</label>
			</div>
			<NcButton
				variant="tertiary"
				data-testid="status-list-form-remove"
				@click="remove(index)">
				{{ t('launchpad', 'Remove row') }}
			</NcButton>
		</fieldset>
		<NcButton
			variant="secondary"
			data-testid="status-list-form-add"
			@click="add">
			{{ t('launchpad', 'Add row') }}
		</NcButton>
		<fieldset class="status-list-widget-form__row">
			<legend class="status-list-widget-form__legend">
				{{ t('launchpad', 'Link under the rows') }}
			</legend>
			<CnTranslatableTextField
				:modelValue="linkLabel"
				:label="t('launchpad', 'Link text')"
				data-testid="status-list-form-link-label"
				@update:modelValue="onLinkLabel" />
			<NcTextField
				:modelValue="linkHref"
				:label="t('launchpad', 'Link address')"
				data-testid="status-list-form-link-href"
				@update:modelValue="onLinkHref" />
		</fieldset>
	</div>
</template>

<script>
import { CnTranslatableTextField } from '@conduction/nextcloud-vue'
import {
	asWidgetText,
	hasWidgetText,
	trimWidgetText,
} from '@conduction/nextcloud-vue/src/utils/widgetText.js'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcTextField } from '@nextcloud/vue'
import { STATUS_TONES } from './StatusListWidget.vue'
import { objectProp } from '../../../constants/propDefinitions.js'

let rowKey = 0

/**
 * One row as the form holds it.
 *
 * @param {object} row The stored row.
 * @return {{key: number, label: unknown, note: unknown, value: unknown, tone: string}}
 */
function formRow(row = {}) {
	rowKey += 1
	return {
		key: rowKey,
		label: asWidgetText(row.label),
		note: asWidgetText(row.note),
		value: asWidgetText(row.value),
		tone: STATUS_TONES.includes(row.tone) ? row.tone : 'neutral',
	}
}

/**
 * StatusListWidgetForm: the rows of a `status-list` widget (label, the line
 * under it, the value and its colour), added and removed here, and the
 * optional link under the rows.
 *
 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-002-the-rows-are-written-in-the-widget-settings
 */
export default {
	name: 'StatusListWidgetForm',

	components: { CnTranslatableTextField, NcButton, NcTextField },

	props: {
		/**
		 * The placement being edited, or `null` in create mode.
		 *
		 * @type {{content: object}|null}
		 */
		editingWidget: {
			type: Object,
			default: null,
		},

		/**
		 * Initial content values, used when not editing.
		 *
		 * @type {object}
		 */
		value: objectProp({ rows: [] }),
	},

	emits: ['update:content'],

	data() {
		const initial = this.editingWidget?.content || this.value || {}
		const rows = Array.isArray(initial.rows) ? initial.rows.map(formRow) : []
		return {
			rows: rows.length > 0 ? rows : [formRow()],
			linkLabel: asWidgetText(initial.link?.label),
			linkHref:
				typeof initial.link?.href === 'string' ? initial.link.href : '',
		}
	},

	computed: {
		/**
		 * @return {Array<{value: string, label: string}>} The colours a value can take.
		 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-002-the-rows-are-written-in-the-widget-settings
		 */
		toneOptions() {
			return [
				{ value: 'ok', label: t('launchpad', 'Green: in order') },
				{ value: 'warn', label: t('launchpad', 'Orange: needs attention') },
				{ value: 'bad', label: t('launchpad', 'Red: not in order') },
				{ value: 'neutral', label: t('launchpad', 'Grey: for information') },
			]
		},
	},

	mounted() {
		this.emitContent()
	},

	methods: {
		t,

		/**
		 * Store the link text and tell the modal.
		 *
		 * @param {string} value The typed link text.
		 * @return {void}
		 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-002-the-rows-are-written-in-the-widget-settings
		 */
		onLinkLabel(value) {
			this.linkLabel = value
			this.emitContent()
		},

		/**
		 * Store the link address and tell the modal.
		 *
		 * @param {string} value The typed link address.
		 * @return {void}
		 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-002-the-rows-are-written-in-the-widget-settings
		 */
		onLinkHref(value) {
			this.linkHref = String(value)
			this.emitContent()
		},

		/**
		 * Change one row.
		 *
		 * @param {number} index The row's position.
		 * @param {object} change The changed keys.
		 * @return {void}
		 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-002-the-rows-are-written-in-the-widget-settings
		 */
		change(index, change) {
			this.rows.splice(index, 1, { ...this.rows[index], ...change })
			this.emitContent()
		},

		/**
		 * @return {void}
		 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-002-the-rows-are-written-in-the-widget-settings
		 */
		add() {
			this.rows.push(formRow())
			this.emitContent()
		},

		/**
		 * @param {number} index The row's position.
		 * @return {void}
		 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-002-the-rows-are-written-in-the-widget-settings
		 */
		remove(index) {
			this.rows.splice(index, 1)
			this.emitContent()
		},

		/**
		 * Tell the modal the whole content: the rows with a label, and the
		 * link when it has a text and an address.
		 *
		 * @return {void}
		 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-002-the-rows-are-written-in-the-widget-settings
		 */
		emitContent() {
			const rows = this.rows
				.filter((row) => hasWidgetText(row.label))
				.map((row) => ({
					label: trimWidgetText(row.label),
					note: trimWidgetText(row.note),
					value: trimWidgetText(row.value),
					tone: row.tone,
				}))
			const content = { rows }
			if (hasWidgetText(this.linkLabel) && this.linkHref.trim() !== '') {
				content.link = {
					label: trimWidgetText(this.linkLabel),
					href: this.linkHref.trim(),
				}
			}
			this.$emit('update:content', content)
		},

		/**
		 * Every state is valid: a list without rows says on the dashboard how
		 * to add them, so it can be placed first and filled in later.
		 *
		 * @return {string[]} No errors.
		 * @spec openspec/specs/status-list-widget/spec.md#requirement-req-stl-002-the-rows-are-written-in-the-widget-settings
		 */
		validate() {
			return []
		},
	},
}
</script>

<style scoped>
.status-list-widget-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.status-list-widget-form__row {
	margin: 0;
	padding: 10px 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 10px);
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.status-list-widget-form__legend {
	padding: 0 4px;
	font-weight: 600;
}

.status-list-widget-form__value {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 8px;
}

.status-list-widget-form__tone {
	display: flex;
	flex-direction: column;
	gap: 4px;
	font-size: 13px;
}
</style>
