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

		<NcCheckboxRadioSwitch
			:modelValue="hexWave"
			type="switch"
			@update:modelValue="update({ hexWave: $event === true })">
			{{ t('launchpad', 'Hex wave background') }}
		</NcCheckboxRadioSwitch>

		<NcTextField
			v-if="hexWave"
			:modelValue="hexWaveEmblem"
			:label="t('launchpad', 'Image in the hex wave')"
			@update:modelValue="update({ hexWaveEmblem: $event })" />
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcCheckboxRadioSwitch, NcSelect, NcTextField } from '@nextcloud/vue'
import {
	NULLABLE_OBJECT_PROP,
	objectProp,
} from '../../../constants/propDefinitions.js'
import {
	applyChange,
	DEFAULT_LIMIT,
	LIMIT_OPTIONS,
	readSettings,
	toContent,
} from '../../../utils/todayFirstSettings.js'

/**
 * TodayFirstWidgetForm: the settings of the `today-first` widget a reader can
 * change by hand, the card's title, how many lines it shows and the hex wave background. The counts,
 * actions and sources are configuration the dashboard brings along.
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-005-the-widget-is-configuration
 */
export default {
	name: 'TodayFirstWidgetForm',

	components: { NcCheckboxRadioSwitch, NcSelect, NcTextField },

	props: {
		/** The placement being edited, or `null` in create mode. */
		editingWidget: NULLABLE_OBJECT_PROP,
		/** Initial content values, used when not editing. */
		value: objectProp({ limit: DEFAULT_LIMIT }),
	},

	emits: ['update:content'],

	data() {
		const initial = this.editingWidget?.content || this.value || {}
		// The rest of the content (counts, actions, sources): the modal
		// replaces the content with what the form sends, so it travels along.
		return {
			base: { ...initial },
			limitOptions: LIMIT_OPTIONS,
			...readSettings(initial),
		}
	},

	methods: {
		t,

		/**
		 * Keep a changed setting and tell the modal, with the rest of the content unchanged.
		 *
		 * @param {{limit?: number, firstTitle?: string, hexWave?: boolean, hexWaveEmblem?: string}} change The changed setting.
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-005-the-widget-is-configuration
		 */
		update(change) {
			const settings = applyChange(this.$data, change)
			Object.assign(this, settings)
			this.$emit('update:content', toContent(this.base, settings))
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
