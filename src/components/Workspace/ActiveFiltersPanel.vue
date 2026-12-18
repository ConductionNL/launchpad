<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<section
		v-if="clauses.length > 0 || card"
		class="active-filters"
		:class="{
			'active-filters--card': card,
			'active-filters--management': isManagement,
		}"
		:aria-label="
			isManagement
				? t('launchpad', 'Filter')
				: t('launchpad', 'Active filters')
		"
		:data-look="isManagement ? 'management' : 'drilldown'"
		data-testid="active-filters">
		<span class="active-filters__heading">{{
			isManagement
				? t('launchpad', 'Filter')
				: t('launchpad', 'Active filters')
		}}</span>
		<span
			v-if="clauses.length === 0"
			class="active-filters__empty"
			data-testid="active-filters-empty">
			{{
				t(
					'launchpad',
					'None yet: choose a bar or a slice to filter this dashboard.',
				)
			}}
		</span>
		<ul v-else class="active-filters__list">
			<li
				v-for="clause in clauses"
				:key="clause.dimension"
				class="active-filters__chip"
				:class="{ 'active-filters__chip--pinned': clause.pinned }"
				:data-dimension="clause.dimension">
				<Lock
					v-if="clause.pinned"
					:size="16"
					class="active-filters__lock"
					:title="t('launchpad', 'Pinned filter')"
					data-testid="active-filter-lock" />
				<span class="active-filters__label">{{ labelOf(clause) }}:</span>
				<span class="active-filters__value">{{ valueOf(clause) }}</span>
				<span
					v-if="sourceName(clause)"
					class="active-filters__source"
					data-testid="active-filter-source"
					>({{ sourceName(clause) }})</span
				>
				<button
					v-if="!clause.pinned"
					type="button"
					class="active-filters__remove"
					:aria-label="
						t('launchpad', 'Remove filter: {label}', {
							label: labelOf(clause),
						})
					"
					data-testid="active-filter-remove"
					@click="$emit('remove', clause.dimension)">
					<Close :size="16" />
				</button>
			</li>
		</ul>
		<!-- Management look (LpManagement): where the filter was chosen and how many widgets follow it. -->
		<span
			v-if="isManagement && sourceLine"
			class="active-filters__source-line"
			data-testid="active-filters-source-line"
			>{{ sourceLine }}</span
		>
		<!-- The drill-down path, in the card beside the chips (LpDemoDrilldown). -->
		<slot v-if="!isManagement" />
		<NcButton
			v-if="hasRemovable"
			:variant="card ? 'secondary' : 'tertiary'"
			class="active-filters__reset"
			data-testid="reset-filters"
			@click="$emit('reset')">
			<template v-if="!card" #icon>
				<FilterRemove :size="20" />
			</template>
			{{
				isManagement
					? t('launchpad', 'Clear all')
					: t('launchpad', 'Reset filters')
			}}
		</NcButton>
		<!-- Management look: the address carries the filter, so it can be shared. -->
		<span
			v-if="isManagement && clauses.length > 0 && address"
			class="active-filters__address"
			data-testid="active-filters-address">
			<LinkVariant :size="14" class="active-filters__address-icon" />
			<span class="active-filters__address-text" :title="address">{{
				t(
					'launchpad',
					'{address} · shareable, the filter is in the address',
					{ address },
				)
			}}</span>
		</span>
	</section>
</template>

<script>
import { n, t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import Close from 'vue-material-design-icons/Close.vue'
import FilterRemove from 'vue-material-design-icons/FilterRemove.vue'
import LinkVariant from 'vue-material-design-icons/LinkVariant.vue'
import Lock from 'vue-material-design-icons/Lock.vue'
import {
	FLAG_PROP,
	LIST_PROP,
	OBJECT_PROP,
	TEXT_PROP,
} from '../../constants/propDefinitions.js'

/** The looks of the active-filters card (REQ-CWF-007): LpDemoDrilldown's, and LpManagement's. */
export const ACTIVE_FILTERS_LOOKS = Object.freeze(['drilldown', 'management'])

/**
 * ActiveFiltersPanel: the clauses of the dashboard's filter bus as chips
 * (drill-down-cross-widget-filter REQ-CWF-007), with "Reset filters"
 * (REQ-CWF-006). A clause a widget click made names that widget; a pinned
 * clause shows a lock and cannot be removed. The panel is absent while the
 * bus is empty, and "Reset filters" only shows when there is something it
 * would clear, so pressing it is never a no-op.
 *
 * In the Management look (`look: 'management'`, board LpManagement) the card
 * reads "Filter", says in which widget the filter was chosen and how many
 * widgets follow it (only widgets that consume the dimension count), clears
 * with "Clear all", and shows the page address with the filter in it, so it
 * can be shared.
 *
 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
 */
export default {
	name: 'ActiveFiltersPanel',

	components: { NcButton, Close, FilterRemove, LinkVariant, Lock },

	props: {
		/** The bus's clauses (`dimension`, `operator`, `value`, `source`, `sourceWidgetId`, `pinned`). */
		clauses: LIST_PROP,
		/** A display label per dimension; the dimension itself when absent. */
		labels: OBJECT_PROP,
		/** A display name per widget id, for clauses a widget click made. */
		widgetNames: OBJECT_PROP,
		/** Per dimension, a name per value (`{gemeenteCode: {GM0355: 'Zeist'}}`); the value itself when absent. */
		valueNames: OBJECT_PROP,
		/** Drawn as a card on the grid (the active-filters widget), shown also while empty. */
		card: FLAG_PROP,
		/** The card's look: 'drilldown' (default) or 'management'. */
		look: TEXT_PROP,
		/** Per dimension, how many widgets on the dashboard consume it (Management look). */
		followers: OBJECT_PROP,
		/** The page address with the filter in it, without the scheme (Management look). */
		address: TEXT_PROP,
	},

	emits: ['remove', 'reset'],

	computed: {
		/**
		 * Whether any clause is not pinned, so a reset would clear something.
		 *
		 * @return {boolean}
		 */
		hasRemovable() {
			return this.clauses.some((clause) => !clause.pinned)
		},

		/**
		 * Whether the card draws LpManagement's look.
		 *
		 * @return {boolean}
		 */
		isManagement() {
			return this.card && this.look === 'management'
		},

		/**
		 * "Chosen in <widget> · N widgets follow the filter": the widget the
		 * newest widget-click clause came from, and how many widgets consume
		 * any active dimension. A part that is unknown is left out, so the
		 * line never claims a filter no widget applies.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md
		 */
		sourceLine() {
			const parts = []
			const fromWidget = [...this.clauses]
				.reverse()
				.map((clause) => this.sourceName(clause))
				.find((name) => name !== '')
			if (fromWidget) {
				parts.push(
					t('launchpad', 'Chosen in {widget}', { widget: fromWidget }),
				)
			}
			const following = Math.max(
				0,
				...this.clauses.map(
					(clause) => Number(this.followers[clause.dimension]) || 0,
				),
			)
			if (following > 0) {
				parts.push(
					n(
						'launchpad',
						'%n widget follows the filter',
						'%n widgets follow the filter',
						following,
					),
				)
			}
			return parts.join(' · ')
		},
	},

	methods: {
		t,

		/**
		 * The clause's dimension label.
		 *
		 * @param {object} clause The clause.
		 * @return {string}
		 */
		labelOf(clause) {
			return this.labels[clause.dimension] || clause.dimension
		},

		/**
		 * The clause's value as text: a list joined, a range with a dash.
		 *
		 * @param {object} clause The clause.
		 * @return {string}
		 */
		valueOf(clause) {
			const names = this.valueNames[clause.dimension] || {}
			const name = (value) =>
				typeof names[String(value)] === 'string'
					? names[String(value)]
					: String(value)
			if (Array.isArray(clause.value)) {
				return clause.value
					.map(name)
					.join(clause.operator === 'between' ? ' – ' : ', ')
			}
			return clause.value === undefined || clause.value === null
				? ''
				: name(clause.value)
		},

		/**
		 * The widget a widget-click clause came from, or '' for any other source.
		 *
		 * @param {object} clause The clause.
		 * @return {string}
		 */
		sourceName(clause) {
			if (clause.source !== 'widgetClick' || !clause.sourceWidgetId) {
				return ''
			}
			return this.widgetNames[clause.sourceWidgetId] || ''
		},
	},
}
</script>

<style scoped>
.active-filters {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	margin: 0 0 8px;
}

.active-filters__heading {
	font-weight: bold;
	color: var(--color-main-text);
}

.active-filters__list {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.active-filters__chip {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	padding: 2px 4px 2px 10px;
	border-radius: var(--border-radius-pill);
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.active-filters__chip--pinned {
	padding-inline-end: 10px;
}

.active-filters__source {
	color: var(--color-text-maxcontrast);
}

.active-filters__remove {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-width: 24px;
	min-height: 24px;
	margin: 0;
	padding: 0;
	border: none;
	border-radius: 50%;
	background: transparent;
	color: inherit;
	cursor: pointer;
}

.active-filters__remove:hover,
.active-filters__remove:focus-visible {
	background-color: var(--color-background-hover);
}

/* The active-filters widget (LpDemoDrilldown): one row in its card, the
   heading, the chips, the drill-down path and Filters wissen at the end. */
.active-filters--card {
	height: 100%;
	box-sizing: border-box;
	margin: 0;
	padding: 6px 18px;
	gap: 10px 14px;
	font-size: 14px;
}

.active-filters--card .active-filters__heading {
	line-height: 1.2;
}

.active-filters--card .active-filters__chip {
	height: 30px;
	box-sizing: border-box;
	padding: 0 6px 0 10px;
	font-size: 13px;
	font-weight: 600;
}

.active-filters--card .active-filters__source {
	display: none;
}

.active-filters__empty {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.active-filters--card .active-filters__reset {
	margin-inline-start: auto;
}

/* Filters wissen as the board's outlined button. */
.active-filters__source-line {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

/* LpManagement: "Filter" at 600, pill chips with a filled round clear
   button, padding 10/14, the shareable address on a row of its own, and
   both rows centred in the card's height as the board draws them. */
.active-filters--management {
	align-content: center;
	padding: 10px 14px;
	gap: 10px;
}

.active-filters--management .active-filters__heading {
	font-weight: 600;
}

.active-filters--management .active-filters__chip {
	height: 32px;
	gap: 8px;
	padding: 0 6px 0 12px;
	border-radius: 16px;
	font-size: 14px;
}

.active-filters--management .active-filters__label {
	margin-inline-end: -4px;
}

.active-filters--management .active-filters__remove {
	background-color: var(--color-primary-element);
	color: var(--color-primary-element-text);
}

.active-filters--management .active-filters__remove:hover,
.active-filters--management .active-filters__remove:focus-visible {
	background-color: var(--color-primary-element-hover);
}

.active-filters__address {
	flex: 1 1 100%;
	display: flex;
	align-items: center;
	gap: 8px;
	min-width: 0;
	color: var(--color-text-maxcontrast);
	font:
		400 13px ui-monospace,
		Menlo,
		monospace;
}

/* One line as the board draws it; the whole address is in the tooltip. */
.active-filters__address-text {
	min-width: 0;
	overflow: hidden;
	white-space: nowrap;
	text-overflow: ellipsis;
}

.active-filters--card .active-filters__reset.button-vue {
	min-height: 32px;
	height: 32px;
	border: 1px solid var(--color-border-maxcontrast);
	border-radius: var(--border-radius-element, 8px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 13px;
}
</style>
