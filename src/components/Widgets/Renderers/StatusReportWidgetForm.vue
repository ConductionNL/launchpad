<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="status-report-form">
		<p class="status-report-form__hint">
			{{
				t(
					'launchpad',
					'Reports on the items of one schema in one register: how many are open, closed and overdue, and a health rating. You can change the rating and the summary before keeping a report.',
				)
			}}
		</p>

		<NcTextField
			:modelValue="values.title"
			:label="t('launchpad', 'Name of the body of work')"
			data-testid="status-report-form-title"
			@update:modelValue="set('title', $event)" />
		<CnRegisterSchemaSelect
			:register="values.register"
			:schema="values.schema"
			data-testid="status-report-form-source"
			@update:register="set('register', $event)"
			@update:schema="set('schema', $event)" />
		<NcTextField
			:modelValue="values.deadline"
			type="date"
			:label="t('launchpad', 'Deadline')"
			data-testid="status-report-form-deadline"
			@update:modelValue="set('deadline', $event)" />
		<div
			v-for="field in propertyFields"
			:key="field.key"
			class="status-report-form__property">
			<NcSelect
				v-if="field.options.length"
				:modelValue="values[field.key] || null"
				:options="field.options"
				:inputLabel="field.label"
				:clearable="true"
				:data-testid="`status-report-form-${field.key}`"
				@update:modelValue="set(field.key, $event)" />
			<NcTextField
				v-else
				:modelValue="values[field.key]"
				:label="field.label"
				:data-testid="`status-report-form-${field.key}`"
				@update:modelValue="set(field.key, $event)" />
			<p class="status-report-form__helper">
				{{ field.helper }}
			</p>
		</div>
		<NcTextField
			:modelValue="values.closedValues"
			:label="t('launchpad', 'Values that mean closed')"
			:helperText="t('launchpad', 'Separate several values with commas.')"
			data-testid="status-report-form-closedValues"
			@update:modelValue="set('closedValues', $event)" />
	</div>
</template>

<script>
import { CnRegisterSchemaSelect } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcSelect, NcTextField } from '@nextcloud/vue'
import {
	NULLABLE_OBJECT_PROP,
	objectProp,
} from '../../../constants/propDefinitions.js'
import { fetchDateFields, fetchFieldNames } from '../../../utils/periodDateFields.js'

const KEYS = [
	'title',
	'register',
	'schema',
	'deadline',
	'statusProperty',
	'closedValues',
	'dueProperty',
]

/**
 * StatusReportWidgetForm: the body of work a status report is about
 * (dashboards-and-who-may-see-them REQ-DWMS-004). Register and schema are
 * required and picked from OpenRegister's registers; the status and due
 * date properties are picked from the fields of a sample of its records, or
 * typed when it has none yet (#3736). The rest narrows how items count as
 * closed or overdue.
 */
export default {
	name: 'StatusReportWidgetForm',

	components: { CnRegisterSchemaSelect, NcSelect, NcTextField },

	props: {
		/** The placement being edited, when there is one. */
		editingWidget: NULLABLE_OBJECT_PROP,

		/** The content to start from. */
		value: objectProp({}),
	},

	emits: ['update:content'],

	data() {
		const initial = this.editingWidget?.content || this.value || {}
		const values = {}
		for (const key of KEYS) {
			const raw = initial[key]
			values[key] = Array.isArray(raw) ? raw.join(', ') : String(raw ?? '')
		}
		return { values, fieldNames: [], dateFields: [] }
	},

	computed: {
		/**
		 * The two property choices, each with the fields it can pick from.
		 *
		 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-3.3
		 */
		propertyFields() {
			return [
				{
					key: 'statusProperty',
					label: t('launchpad', 'Status property'),
					helper: t(
						'launchpad',
						'The property that says whether an item is done.',
					),

					options: this.fieldNames,
				},
				{
					key: 'dueProperty',
					label: t('launchpad', 'Due date property'),
					helper: t(
						'launchpad',
						'An open item past this date counts as overdue.',
					),

					options: this.dateFields,
				},
			]
		},

		/** The register and schema the fields are read from. */
		source() {
			return `${this.values.register}/${this.values.schema}`
		},
	},

	watch: {
		source: {
			immediate: true,
			handler() {
				this.loadFields()
			},
		},
	},

	methods: {
		t,

		/**
		 * Read the fields of the chosen register and schema; a late answer
		 * for a source no longer chosen is dropped.
		 */
		async loadFields() {
			const { register, schema } = this.values
			const [names, dates] = await Promise.all([
				fetchFieldNames(register, schema),
				fetchDateFields(register, schema),
			])
			if (register !== this.values.register || schema !== this.values.schema) {
				return
			}
			this.fieldNames = names
			this.dateFields = dates
		},

		/**
		 * @param {string} key the field
		 * @param {string} value the typed value
		 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-3.3
		 */
		set(key, value) {
			this.values = { ...this.values, [key]: String(value ?? '') }
			const content = {}
			for (const name of KEYS) {
				content[name] = this.values[name].trim()
			}
			content.closedValues = content.closedValues
				.split(',')
				.map((part) => part.trim())
				.filter((part) => part !== '')
			this.$emit('update:content', content)
		},

		/**
		 * @return {Array<string>} what keeps the widget from being saved
		 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-3.3
		 */
		validate() {
			const errors = []
			if (
				this.values.register.trim() === ''
				|| this.values.schema.trim() === ''
			) {
				errors.push(
					t(
						'launchpad',
						'A status report needs the register and the schema of the body of work.',
					),
				)
			}
			return errors
		},
	},
}
</script>

<style scoped>
.status-report-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.status-report-form__property {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.status-report-form__helper {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 12px);
	margin: 0;
}

.status-report-form__hint {
	color: var(--color-text-maxcontrast);
	margin: 0;
}
</style>
