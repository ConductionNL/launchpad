<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<section class="analytics-retention" data-testid="admin-analytics-retention">
		<h3>{{ t('launchpad', 'Retention') }}</h3>
		<div class="analytics-retention__field">
			<NcTextField
				:modelValue="String(days)"
				type="number"
				:min="min"
				:max="max"
				:label="t('launchpad', 'Keep view data (days)')"
				:disabled="loading || saving"
				data-testid="admin-analytics-retention-days"
				@update:modelValue="days = $event" />
			<p class="analytics-retention__hint">
				{{ t('launchpad', 'Older counts are deleted every night. Between {min} and {max} days.', { min, max }) }}
			</p>
		</div>
		<div class="analytics-retention__actions">
			<NcButton
				variant="primary"
				data-testid="admin-analytics-retention-save"
				:disabled="loading || saving"
				@click="save">
				{{ t('launchpad', 'Save') }}
			</NcButton>
		</div>
	</section>
</template>

<script>
import { NcButton, NcTextField } from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { api } from '../../services/api.js'
import { logger } from '../../utils/logger.js'

/**
 * AnalyticsRetentionSettings — the Retention card of board LpBeheerAnalyse:
 * how many days of dashboard view counts are kept before the nightly purge
 * removes them (REQ-ANLT-009). The server clamps the value to its bounds and
 * answers what is in force, which the field then shows.
 *
 * @spec openspec/specs/dashboard-view-analytics/spec.md#requirement-req-anlt-009-analytics-data-retention-and-purge
 */
export default {
	name: 'AnalyticsRetentionSettings',

	components: { NcButton, NcTextField },

	data() {
		return {
			days: 365,
			min: 30,
			max: 3650,
			loading: true,
			saving: false,
		}
	},

	/** @spec openspec/specs/dashboard-view-analytics/spec.md#requirement-req-anlt-009-analytics-data-retention-and-purge */
	async mounted() {
		try {
			const { data } = await api.getAnalyticsRetention()
			this.apply(data)
		} catch (error) {
			logger.error('Failed to load the analytics retention', error)
		} finally {
			this.loading = false
		}
	},

	methods: {
		t,

		/**
		 * Show the window the server answered.
		 *
		 * @param {{days?: number, min?: number, max?: number}} body The answer.
		 * @spec openspec/specs/dashboard-view-analytics/spec.md#requirement-req-anlt-009-analytics-data-retention-and-purge
		 */
		apply(body) {
			const answer = body?.data ?? body ?? {}
			if (Number.isInteger(answer.min)) {
				this.min = answer.min
			}
			if (Number.isInteger(answer.max)) {
				this.max = answer.max
			}
			if (Number.isInteger(answer.days)) {
				this.days = answer.days
			}
		},

		/**
		 * Store the entered window; the field then shows what the server keeps.
		 *
		 * @spec openspec/specs/dashboard-view-analytics/spec.md#requirement-req-anlt-009-analytics-data-retention-and-purge
		 */
		async save() {
			const days = Number.parseInt(this.days, 10)
			if (Number.isNaN(days)) {
				showError(t('launchpad', 'Enter a number of days'))
				return
			}
			this.saving = true
			try {
				const { data } = await api.updateAnalyticsRetention(days)
				this.apply(data)
				showSuccess(t('launchpad', 'Settings saved'))
			} catch (error) {
				logger.error('Failed to save the analytics retention', error)
				showError(t('launchpad', 'The settings could not be saved'))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.analytics-retention {
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.analytics-retention__field {
	max-width: 320px;
}

.analytics-retention__hint {
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
}

.analytics-retention__actions {
	display: flex;
	justify-content: flex-end;
	gap: 10px;
}
</style>
