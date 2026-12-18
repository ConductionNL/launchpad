<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="today-first-form">
		<p class="today-first-form__hint">
			{{
				t(
					'launchpad',
					'Greets the reader and lists the first things of today. The counts and the sources come with the dashboard.',
				)
			}}
		</p>

		<NcTextField
			:modelValue="firstTitle"
			:label="t('launchpad', 'Title of the card')"
			@update:modelValue="update({ firstTitle: $event })" />

		<NcSelect
			:modelValue="limit"
			:options="limitOptions"
			:inputLabel="t('launchpad', 'Lines to show')"
			:clearable="false"
			@update:modelValue="update({ limit: Number($event) })" />
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcSelect, NcTextField } from '@nextcloud/vue'
import {
	NULLABLE_OBJECT_PROP,
	objectProp,
} from '../../../constants/propDefinitions.js'

const DEFAULT_LIMIT = 3
const LIMIT_OPTIONS = [1, 2, 3, 4, 5]

/**
 * TodayFirstWidgetForm: the settings of the `today-first` widget a reader can
 * change by hand, the card's title and how many lines it shows. The counts,
 * actions and sources are configuration the dashboard brings along.
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-005-the-widget-is-configuration
 */
export default {
	name: 'TodayFirstWidgetForm',

	components: { NcSelect, NcTextField },

	props: {
		/** The placement being edited, or `null` in create mode. */
		editingWidget: NULLABLE_OBJECT_PROP,
		/** Initial content values, used when not editing. */
		value: objectProp({ limit: DEFAULT_LIMIT }),
	},

	emits: ['update:content'],

	data() {
		const initial = this.editingWidget?.content || this.value || {}
		const limit = Number(initial.limit)
		return {
			// The rest of the content (counts, actions, sources): the modal
			// replaces the content with what the form sends, so it travels along.
			base: { ...initial },
			limitOptions: LIMIT_OPTIONS,
			limit: LIMIT_OPTIONS.includes(limit) ? limit : DEFAULT_LIMIT,
			firstTitle:
				typeof initial.firstTitle === 'string' ? initial.firstTitle : '',
		}
	},

	methods: {
		t,

		/**
		 * Keep a changed setting and tell the modal, with the rest of the content unchanged.
		 *
		 * @param {{limit?: number, firstTitle?: string}} change The changed setting.
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-005-the-widget-is-configuration
		 */
		update(change) {
			if ('limit' in change) {
				this.limit = LIMIT_OPTIONS.includes(change.limit)
					? change.limit
					: DEFAULT_LIMIT
			}
			if ('firstTitle' in change) {
				this.firstTitle = String(change.firstTitle ?? '')
			}
			this.$emit('update:content', {
				...this.base,
				limit: this.limit,
				firstTitle: this.firstTitle,
			})
		},

		/**
		 * Validate the form. Both settings always have a usable value.
		 *
		 * @return {string[]} The validation errors (always empty).
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		validate() {
			return []
		},
	},
}
</script>

<style scoped>
.today-first-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.today-first-form__hint {
	color: var(--color-text-maxcontrast);
	margin: 0;
}
</style>
