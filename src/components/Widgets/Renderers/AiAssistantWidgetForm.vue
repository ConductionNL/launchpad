<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="ai-assistant-form">
		<!-- The same field as the other Set up widget forms (#3745). -->
		<NcTextField
			:modelValue="agentUuid"
			:label="t('launchpad', 'Hermiq agent (optional)')"
			data-testid="ai-assistant-agent"
			@update:modelValue="onInput" />
		<p class="ai-assistant-form__hint">
			{{
				t(
					'launchpad',
					"Leave empty to use Hermiq's default agent. The answers can use everything that agent may read for the person asking.",
				)
			}}
		</p>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcTextField } from '@nextcloud/vue'
import {
	NULLABLE_OBJECT_PROP,
	objectProp,
} from '../../../constants/propDefinitions.js'

/**
 * AiAssistantWidgetForm: the assistant widget's settings, the Hermiq agent
 * to ask (optional). Emits `update:content` like the other widget forms.
 *
 * @spec openspec/specs/launchpad-ai-dashboard-assistant/spec.md
 */
export default {
	name: 'AiAssistantWidgetForm',

	components: { NcTextField },

	props: {
		editingWidget: NULLABLE_OBJECT_PROP,

		value: objectProp({ agentUuid: '' }),
	},

	emits: ['update:content'],

	/** @spec openspec/specs/launchpad-ai-dashboard-assistant/spec.md */
	data() {
		const initial = this.editingWidget?.content || this.value || {}
		return { agentUuid: initial.agentUuid ?? '' }
	},

	methods: {
		t,

		/**
		 * Keep the typed agent and tell the host.
		 *
		 * @param {string} value The typed agent.
		 * @return {void}
		 */
		onInput(value) {
			this.agentUuid = String(value ?? '')
			this.emit()
		},

		/**
		 * Tell the host the content.
		 *
		 * @spec openspec/specs/launchpad-ai-dashboard-assistant/spec.md
		 */
		emit() {
			this.$emit('update:content', { agentUuid: this.agentUuid.trim() })
		},

		/**
		 * Nothing is required.
		 *
		 * @return {Array<string>} No errors.
		 * @spec openspec/specs/launchpad-ai-dashboard-assistant/spec.md
		 */
		validate() {
			return []
		},
	},
}
</script>

<style scoped>
.ai-assistant-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.ai-assistant-form__hint {
	margin: 0;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}
</style>
