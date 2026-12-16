<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="title-widget-form" data-testid="title-widget-form">
		<p class="title-widget-form__note">
			{{
				t(
					'launchpad',
					"The title is the name of the dashboard, in the reader's language. You change it under Dashboard settings.",
				)
			}}
		</p>
		<fieldset class="title-widget-form__group">
			<legend class="title-widget-form__legend">
				{{ t('launchpad', 'Under the title') }}
			</legend>
			<NcCheckboxRadioSwitch
				v-for="option in sublineOptions"
				:key="option.value"
				:modelValue="subline"
				:value="option.value"
				type="radio"
				name="title-widget-subline"
				:data-testid="`title-widget-form-subline-${option.value}`"
				@update:modelValue="update({ subline: $event })">
				{{ option.label }}
			</NcCheckboxRadioSwitch>
		</fieldset>
		<div v-if="subline === 'greeting'" class="title-widget-form__switches">
			<NcCheckboxRadioSwitch
				v-for="option in switchOptions"
				:key="option.key"
				:modelValue="$data[option.key]"
				type="switch"
				:data-testid="`title-widget-form-${option.key}`"
				@update:modelValue="update({ [option.key]: Boolean($event) })">
				{{ option.label }}
			</NcCheckboxRadioSwitch>
		</div>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcCheckboxRadioSwitch } from '@nextcloud/vue'
import { objectProp } from '../../../constants/propDefinitions.js'
import { titleContent } from '../../../utils/titleWidget.js'

/**
 * TitleWidgetForm: the "Configure title" window of the title widget (board
 * LpTitleWidget). The title itself is the dashboard's name, so the only
 * choice is the line under it: greeting, date and week (each switchable),
 * the description line, or nothing.
 *
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
 */
export default {
	name: 'TitleWidgetForm',

	components: { NcCheckboxRadioSwitch },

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
		value: objectProp({}),
	},

	emits: ['update:content'],

	data() {
		return { ...titleContent(this.editingWidget?.content || this.value) }
	},

	computed: {
		/**
		 * @return {Array<{value: string, label: string}>} The subline choices.
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		sublineOptions() {
			return [
				{
					value: 'greeting',
					label: t('launchpad', 'Greeting, date and week'),
				},
				{
					value: 'description',
					label: t(
						'launchpad',
						'Description, kind of dashboard and last change',
					),
				},
				{ value: 'none', label: t('launchpad', 'Nothing') },
			]
		},

		/**
		 * @return {Array<{key: string, label: string}>} The greeting switches.
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		switchOptions() {
			return [
				{
					key: 'greeting',
					label: t('launchpad', 'Greeting with first name'),
				},
				{ key: 'showDate', label: t('launchpad', 'Date') },
				{ key: 'showWeek', label: t('launchpad', 'Week number') },
			]
		},
	},

	mounted() {
		this.emitContent()
	},

	methods: {
		t,

		/**
		 * Keep a change and tell the modal the whole content.
		 *
		 * @param {object} change The changed keys.
		 * @return {void}
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		update(change) {
			Object.assign(this, change)
			this.emitContent()
		},

		/**
		 * @return {void}
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		emitContent() {
			this.$emit('update:content', titleContent(this.$data))
		},

		/**
		 * Every choice is valid.
		 *
		 * @return {string[]} No errors.
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		validate() {
			return []
		},
	},
}
</script>

<style scoped>
.title-widget-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.title-widget-form__note {
	margin: 0;
	font-size: 13px;
	line-height: 1.45;
	color: var(--color-text-maxcontrast);
}

.title-widget-form__group {
	margin: 0;
	padding: 0;
	border: 0;
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.title-widget-form__legend {
	padding: 0;
	margin-bottom: 6px;
	font-size: 14px;
	font-weight: 600;
}

.title-widget-form__switches {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding-top: 10px;
	border-top: 1px solid var(--color-border);
}
</style>
