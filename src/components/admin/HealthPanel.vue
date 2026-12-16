<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnSettingsSection
		:name="t('launchpad', 'Health')"
		:description="checkedLine"
		class="health-panel"
		data-test="health-panel">
		<dl class="health-panel__figures" data-test="health-figures">
			<div
				v-for="figure in figures"
				:key="figure.key"
				class="health-panel__figure"
				:data-test="`health-${figure.key}`">
				<dt>{{ figure.label }}</dt>
				<dd :class="{ 'health-panel__value--bad': figure.bad }">
					{{ figure.value }}
				</dd>
			</div>
		</dl>
		<div class="health-panel__actions">
			<NcButton
				variant="secondary"
				:disabled="loading"
				data-test="health-recheck"
				@click="load">
				{{ t('launchpad', 'Check again') }}
			</NcButton>
		</div>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import { n, t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import { api } from '../../services/api.js'
import { formatBytes } from '../../utils/imageFile.js'

/**
 * The Health card of board LpAdminMaintenance: when it was checked, then the
 * database, the last background job run, the news feeds that do not answer
 * and the storage widget files take (REQ-PROM-011, REQ-ASET-026).
 */
export default {
	name: 'HealthPanel',

	components: {
		CnSettingsSection,
		NcButton,
	},

	data() {
		return {
			loading: true,
			failed: false,
			report: null,
		}
	},

	computed: {
		/**
		 * The line under the title: checking, failed, or the check time.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-29-admin-board-differences/specs/admin-settings/spec.md
		 */
		checkedLine() {
			if (this.loading) {
				return t('launchpad', 'Checking…')
			}
			if (this.failed || !this.report) {
				return t('launchpad', 'The health check did not answer.')
			}
			return t('launchpad', 'Checked today at {time}.', {
				time: this.clock(this.report.checkedAt),
			})
		},

		/**
		 * The four figures, each with a label, a value in words and whether it is bad.
		 *
		 * @return {Array<{key: string, label: string, value: string, bad: boolean}>}
		 * @spec openspec/changes/archive/2026-11-29-admin-board-differences/specs/admin-settings/spec.md
		 */
		figures() {
			const r = this.report
			const unknown = this.loading ? '…' : t('launchpad', 'unknown')
			const feeds = r?.feeds ?? { total: 0, failing: 0 }
			return [
				{
					key: 'database',
					label: t('launchpad', 'Database'),
					value: r
						? r.database
							? t('launchpad', 'in order')
							: t('launchpad', 'cannot be reached')
						: unknown,

					bad: !this.loading && r?.database !== true,
				},
				{
					key: 'jobs',
					label: t('launchpad', 'Background jobs'),
					value: r?.lastCron
						? t('launchpad', 'last run {time}', {
								time: this.clock(r.lastCron),
							})
						: r
							? t('launchpad', 'not run yet')
							: unknown,

					bad: Boolean(r) && !r.lastCron,
				},
				{
					key: 'feeds',
					label: t('launchpad', 'News feeds'),
					value: r ? this.feedLine(feeds) : unknown,
					bad: feeds.failing > 0,
				},
				{
					key: 'storage',
					label: t('launchpad', 'Widget file storage'),
					value: r ? formatBytes(r.storageBytes ?? 0) : unknown,
					bad: false,
				},
			]
		},
	},

	/** @spec openspec/specs/prometheus-metrics/spec.md */
	created() {
		this.load()
	},

	methods: {
		t,

		/** @spec openspec/changes/archive/2026-11-29-admin-board-differences/specs/admin-settings/spec.md */
		async load() {
			this.loading = true
			this.failed = false
			try {
				const { data } = await api.getAdminHealth()
				this.report = data?.data ?? data ?? null
			} catch {
				this.report = null
				this.failed = true
			} finally {
				this.loading = false
			}
		},

		/**
		 * A unix time as the reader's hours and minutes.
		 *
		 * @param {number} seconds Unix time in seconds.
		 * @return {string}
		 */
		clock(seconds) {
			return new Date(seconds * 1000).toLocaleTimeString([], {
				hour: '2-digit',
				minute: '2-digit',
			})
		},

		/**
		 * The news feeds figure in words.
		 *
		 * @param {{total: number, failing: number}} feeds The feed counts.
		 * @return {string}
		 */
		feedLine(feeds) {
			if (feeds.total === 0) {
				return t('launchpad', 'none in use')
			}
			if (feeds.failing === 0) {
				return n(
					'launchpad',
					'the feed answers',
					'all %n answer',
					feeds.total,
				)
			}
			return n(
				'launchpad',
				'%n of {total} does not answer',
				'%n of {total} do not answer',
				feeds.failing,
				{ total: feeds.total },
			)
		},
	},
}
</script>

<style scoped>
.health-panel__figures {
	margin: 0;
	display: grid;
	grid-template-columns: repeat(4, minmax(0, 1fr));
	gap: 6px 24px;
}

.health-panel__figure {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.health-panel__figure dt {
	width: auto;
	margin: 0;
	padding: 0;
	text-align: start;
	color: var(--color-text-maxcontrast);
}

.health-panel__figure dd {
	width: auto;
	margin: 0;
	padding: 0;
	text-align: start;
	font-size: 15px;
	font-weight: 600;
}

.health-panel__value--bad {
	color: var(--color-error-text, var(--color-error));
}

.health-panel__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
	margin-top: 16px;
}

@media (max-width: 720px) {
	.health-panel__figures {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}
}
</style>
