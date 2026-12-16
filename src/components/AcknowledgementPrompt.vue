<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<!--
	AcknowledgementPrompt — the read confirmation of a placement that asks its
	readers to confirm they read it (REQ-ACK-002), drawn as the card's foot
	row the way board LpIntranet draws it: under the content, the sign-off
	button with the author's sentence and a cross beside it. The cross is a
	second sign-off, not a dismiss: both record the same receipt, so the row
	only goes once the reader confirmed. There is no snooze or "later". A
	passed deadline is shown but never auto-acknowledges.
-->

<template>
	<div
		class="launchpad-ack-prompt"
		role="group"
		:aria-label="t('launchpad', 'Acknowledgement required')"
		data-testid="acknowledgement-prompt">
		<NcButton
			variant="primary"
			:disabled="submitting"
			data-testid="acknowledgement-signoff"
			@click="signOff">
			<template #icon>
				<Check :size="20" />
			</template>
			<span data-testid="acknowledgement-prompt-text">{{ promptText }}</span>
		</NcButton>
		<NcButton
			variant="secondary"
			:disabled="submitting"
			:aria-label="t('launchpad', 'Mark as read')"
			:title="t('launchpad', 'Mark as read')"
			data-testid="acknowledgement-mark-read"
			@click="signOff">
			<template #icon>
				<Close :size="20" />
			</template>
		</NcButton>
		<span
			v-if="deadlineLabel"
			class="launchpad-ack-prompt__deadline"
			:class="{ 'launchpad-ack-prompt__deadline--overdue': isOverdue }"
			data-testid="acknowledgement-prompt-deadline">
			{{ deadlineLabel }}
		</span>
		<span
			v-if="error"
			class="launchpad-ack-prompt__error"
			data-testid="acknowledgement-prompt-error">
			{{ error }}
		</span>
	</div>
</template>

<script>
import { NcButton } from '@conduction/nextcloud-vue'
import { showError } from '@nextcloud/dialogs'
import { getLanguage } from '@nextcloud/l10n'
import Check from 'vue-material-design-icons/Check.vue'
import Close from 'vue-material-design-icons/Close.vue'
import { REQUIRED_OBJECT_PROP } from '../constants/propDefinitions.js'
import { useDashboardStore } from '../stores/dashboard.js'
import { readerText } from '../utils/readerLanguage.js'

export default {
	name: 'AcknowledgementPrompt',

	components: {
		Check,
		Close,
		NcButton,
	},

	props: {
		placement: REQUIRED_OBJECT_PROP,
	},

	emits: ['acknowledged'],

	/**
	 * Bind the dashboard store so the sign-off can record the receipt.
	 *
	 * @return {object} the exposed store handle.
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	setup() {
		return { dashboardStore: useDashboardStore() }
	},

	data() {
		return {
			submitting: false,
			error: '',
		}
	},

	computed: {
		/**
		 * The author-supplied sign-off text in the reader's language. Falls
		 * back to a generic prompt when an author enabled the requirement
		 * without supplying text.
		 *
		 * @return {string} the prompt text.
		 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
		 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
		 */
		promptText() {
			return (
				readerText(this.placement.acknowledgementPrompt)
				|| t('launchpad', 'I have read this')
			)
		},

		/**
		 * Whether the acknowledgement deadline lies in the past. Presented
		 * only — a passed deadline never auto-acknowledges (REQ-ACK-002).
		 *
		 * @return {boolean} true when overdue.
		 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
		 */
		isOverdue() {
			const deadline = this.placement.acknowledgementDeadline
			if (!deadline) {
				return false
			}
			const today = new Date().toISOString().slice(0, 10)
			return deadline < today
		},

		/**
		 * "Confirm before 9 October" in the reader's language, or '' without
		 * a deadline.
		 *
		 * @return {string} the deadline label.
		 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-002-forced-delivery-of-unacknowledged-mandatory-items
		 */
		deadlineLabel() {
			const deadline = this.placement.acknowledgementDeadline
			const date = deadline ? new Date(deadline) : null
			if (date === null || Number.isNaN(date.getTime())) {
				return ''
			}
			return t('launchpad', 'Confirm before {date}', {
				date: date.toLocaleDateString(getLanguage(), {
					day: 'numeric',
					month: 'long',
				}),
			})
		},
	},

	methods: {
		/**
		 * Record the current user's sign-off and clear the gate (REQ-ACK-003).
		 *
		 * @return {Promise<void>} resolves once the receipt is recorded.
		 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
		 */
		async signOff() {
			if (this.submitting) {
				return
			}
			this.submitting = true
			this.error = ''
			try {
				await this.dashboardStore.acknowledgePlacement(this.placement)
				this.$emit('acknowledged', this.placement)
			} catch {
				this.error = t(
					'launchpad',
					'Could not record your acknowledgement. Please try again.',
				)
				showError(this.error)
			} finally {
				this.submitting = false
			}
		},
	},
}
</script>

<style scoped>
/* The card's foot row (board LpIntranet): the sign-off, the cross, then the
   deadline, wrapping on a narrow card. */
.launchpad-ack-prompt {
	display: flex;
	flex: 1 1 100%;
	flex-wrap: wrap;
	align-items: center;
	gap: 10px 16px;
}

.launchpad-ack-prompt__deadline {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.launchpad-ack-prompt__deadline--overdue {
	color: var(--color-error-text, var(--color-error));
	font-weight: 600;
}

.launchpad-ack-prompt__error {
	font-size: 13px;
	color: var(--color-error-text, var(--color-error));
}
</style>
