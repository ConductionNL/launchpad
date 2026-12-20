<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- Board LpSetup, step 3: one intro line and a compact card per
	     wizard sample, each with Load or, once installed, a Loaded pill,
	     centred at the bottom of the card. -->
	<div class="wizard-samples" data-test="wizard-samples">
		<p class="wizard-samples__intro">
			{{
				t(
					'launchpad',
					'Choose samples to see how Launchpad works. You can delete them later in the Demo data tab.',
				)
			}}
		</p>
		<p
			v-if="loading"
			class="wizard-samples__loading"
			role="status"
			data-test="wizard-samples-loading">
			<NcLoadingIcon :size="20" />
			{{ t('launchpad', 'Loading samples…') }}
		</p>
		<p
			v-if="loadError"
			class="wizard-samples__error"
			role="alert"
			data-test="wizard-samples-load-error">
			{{ loadError }}
		</p>
		<ul class="wizard-samples__grid">
			<li
				v-for="sample in samples"
				:key="sample.id"
				class="wizard-samples__card"
				:class="{ 'wizard-samples__card--loaded': sample.isInstalled }"
				:data-test="'wizard-sample-' + sample.id">
				<h3 class="wizard-samples__name">
					{{ sample.name }}
				</h3>
				<p class="wizard-samples__description">
					{{ sample.description }}
				</p>
				<p class="wizard-samples__count" data-test="wizard-sample-count">
					{{ countLine(sample) }}
				</p>
				<p
					v-if="errors[sample.id]"
					class="wizard-samples__error"
					role="alert"
					data-test="wizard-sample-error">
					{{ errors[sample.id] }}
				</p>
				<span
					v-if="sample.isInstalled"
					class="wizard-samples__action wizard-samples__pill"
					data-test="wizard-sample-loaded">
					{{ t('launchpad', 'Loaded') }}
				</span>
				<NcButton
					v-else
					class="wizard-samples__action"
					variant="secondary"
					:disabled="busy[sample.id] === true"
					:aria-busy="busy[sample.id] === true ? 'true' : 'false'"
					:aria-label="
						t('launchpad', 'Load {name}', { name: sample.name })
					"
					data-test="wizard-sample-load"
					@click="load(sample)">
					<template #icon>
						<Download :size="16" />
					</template>
					{{
						busy[sample.id] === true
							? t('launchpad', 'Loading…')
							: t('launchpad', 'Load')
					}}
				</NcButton>
			</li>
		</ul>
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@conduction/nextcloud-vue'
import { n, t } from '@nextcloud/l10n'
import Download from 'vue-material-design-icons/Download.vue'
import { api } from '../services/api.js'
import { logger } from '../utils/logger.js'

/**
 * WizardSampleCards — step 3 of the setup wizard (REQ-WIZ-005). Lists the
 * showcases flagged `wizardSample` (REQ-DEMO-012), in the order the list
 * endpoint gives, and installs one at once when its Load is pressed. The
 * wizard's Next and Skip step never install anything.
 *
 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/setup-wizard/spec.md
 */
export default {
	name: 'WizardSampleCards',

	components: {
		Download,
		NcButton,
		NcLoadingIcon,
	},

	emits: ['installed'],

	data() {
		return {
			showcases: [],
			// True while the sample list is read, so the step is not blank (#3459).
			loading: false,
			loadError: '',
			busy: {},
			errors: {},
		}
	},

	computed: {
		/**
		 * The wizard samples, in the list endpoint's order.
		 *
		 * @return {object[]} The sample showcases.
		 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/setup-wizard/spec.md
		 */
		samples() {
			return this.showcases.filter(
				(showcase) => showcase.wizardSample === true,
			)
		},
	},

	mounted() {
		this.fetch()
	},

	methods: {
		/**
		 * Load the showcase list; an installed sample shows Loaded.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/setup-wizard/spec.md
		 */
		async fetch() {
			this.loadError = ''
			this.loading = true
			try {
				const { data } = await api.listDemoShowcases()
				this.showcases = Array.isArray(data) ? data : []
			} catch (error) {
				logger.error('Failed to load the samples', error)
				this.loadError = t('launchpad', 'The samples could not be loaded.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * The card's count line, e.g. "4 dashboards · 31 widgets".
		 *
		 * @param {object} sample The showcase.
		 * @return {string} The count line.
		 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/setup-wizard/spec.md
		 */
		countLine(sample) {
			const dashboards = n(
				'launchpad',
				'%n dashboard',
				'%n dashboards',
				sample.dashboardCount ?? 0,
			)
			const widgets = n(
				'launchpad',
				'%n widget',
				'%n widgets',
				sample.widgetCount ?? 0,
			)
			return `${dashboards} · ${widgets}`
		},

		/**
		 * Install one sample now. A second press while it installs is
		 * refused; a failure stays on its own card.
		 *
		 * @param {object} sample The showcase.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/setup-wizard/spec.md
		 */
		async load(sample) {
			if (this.busy[sample.id] === true || sample.isInstalled) {
				return
			}
			this.busy = { ...this.busy, [sample.id]: true }
			this.errors = { ...this.errors, [sample.id]: '' }
			try {
				const { data } = await api.installDemoShowcase(sample.id)
				this.showcases = this.showcases.map((showcase) =>
					showcase.id === sample.id
						? {
								...showcase,
								isInstalled: true,
								installedDashboardUuid:
									data?.installedDashboardUuid ?? null,
							}
						: showcase,
				)
				this.$emit('installed', sample.id)
			} catch (error) {
				logger.error('Sample install failed', error)
				this.errors = {
					...this.errors,
					[sample.id]: t(
						'launchpad',
						'This sample could not be loaded. Try again.',
					),
				}
			} finally {
				this.busy = { ...this.busy, [sample.id]: false }
			}
		},
	},
}
</script>

<style scoped>
/* Board LpSetup, step 3. */
.wizard-samples__loading {
	display: flex;
	align-items: center;
	gap: 8px;
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.wizard-samples {
	display: flex;
	flex-direction: column;
	gap: 20px;
}

.wizard-samples__intro {
	margin: 0;
	font-size: 15px;
	line-height: 1.5;
	color: var(--color-main-text);
}

.wizard-samples__grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
	gap: 12px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.wizard-samples__card {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 10px;
	padding: 16px;
	border: 1px solid var(--color-border);
	border-radius: 12px;
	background: var(--color-main-background);
}

.wizard-samples__card--loaded {
	border-color: var(--color-primary-element);
	background: var(--color-primary-element-light);
}

.wizard-samples__name {
	margin: 0;
	font-size: 16px;
	font-weight: 700;
}

.wizard-samples__description,
.wizard-samples__count {
	margin: 0;
	font-size: 13px;
	line-height: 1.45;
}

.wizard-samples__count {
	color: var(--color-text-maxcontrast);
}

/* Board LpSetup: the action sits centred at the bottom of the card, on one
   line across the row (the grid gives every card in a row the same height). */
.wizard-samples__action {
	align-self: center;
	margin-top: auto;
}

.wizard-samples__pill {
	display: inline-flex;
	align-items: center;
	padding: 3px 10px;
	border-radius: 12px;
	background: color-mix(
		in srgb,
		var(--color-success) 20%,
		var(--color-main-background)
	);
	color: var(--color-success-text, var(--color-success));
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;
}

.wizard-samples__error {
	margin: 0;
	color: var(--color-error-text, var(--color-error));
	font-size: 13px;
}
</style>
