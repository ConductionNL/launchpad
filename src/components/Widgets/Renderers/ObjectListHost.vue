<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div v-if="hasFooter" class="object-list-host">
		<CnObjectListWidget
			class="object-list-host__list"
			:content="listContent"
			v-bind="$attrs"
			@rowClick="onRowClick"
			@rowAuxClick="onRowClick" />
		<div
			v-if="footerText !== ''"
			class="object-list-host__foot"
			data-testid="object-list-host-foot">
			<span class="object-list-host__sum" data-testid="object-list-host-sum">{{
				footerText
			}}</span>
			<span v-if="footLinks.length > 0" class="object-list-host__links">
				<a
					v-for="link in footLinks"
					:key="link.key"
					class="object-list-host__link"
					:href="link.href"
					data-testid="object-list-host-link"
					>{{ link.label }}</a
				>
			</span>
		</div>
	</div>
	<CnObjectListWidget
		v-else
		:content="listContent"
		v-bind="$attrs"
		@rowClick="onRowClick"
		@rowAuxClick="onRowClick" />
</template>

<script>
import { CnObjectListWidget } from '@conduction/nextcloud-vue'
import {
	dropOptionalUnresolved,
	hasUnresolvedTokens,
	resolveFilterTokens,
} from '@conduction/nextcloud-vue/src/utils/resolveFilterTokens.js'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import {
	FOOTER_SUM_LIMIT,
	footerLine,
	footerTotals,
	NEXT_STEP_FORMATTER,
	nextStepText,
	pickNextSteps,
	recordId,
	rowLinkPath,
	wantsNewTab,
} from '../../../utils/objectListExtras.js'
import { readerDateLocale } from '../../../utils/readerDateLocale.js'

/**
 * The OpenRegister object-search params for a filter, as the library list
 * sends them: a list as `field[]`, an operator map as `field[op]`.
 *
 * @param {object} filter The resolved filter.
 * @return {object}
 */
function filterParams(filter) {
	const params = {}
	for (const [key, value] of Object.entries(filter || {})) {
		if (Array.isArray(value)) {
			if (value.length > 0) {
				params[key] = value
			}
		} else if (value && typeof value === 'object') {
			for (const [op, operand] of Object.entries(value)) {
				params[`${key}[${op}]`] = operand
			}
		} else if (value !== '' && value !== null && value !== undefined) {
			params[key] = value
		}
	}
	return params
}

/**
 * ObjectListHost: LaunchPad's wrapper around the shared CnObjectListWidget.
 * It adds what the library list does not have, all configuration on the
 * placement and none of it naming an app:
 * - `content.footerSum`: a line under the rows with the sum of a field over
 *   every record the list's filter matches and an optional weighted sum,
 *   formatted per the reader's locale, with the plain footer links beside it;
 * - a `next-step` column: the earliest open related record per row, through
 *   the library's `cnFormatters` hook, read in one request per batch of rows;
 * - `content.rowLink`: a row opens a route of another app.
 * A placement without these renders exactly as the library list.
 *
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
 */
export default {
	name: 'ObjectListHost',

	components: { CnObjectListWidget },

	inject: {
		/** The formatters a parent provides, kept beside the host's own. */
		parentFormatters: { from: 'cnFormatters', default: () => ({}) },
		/** The host translate the library list uses for its footer links. */
		cnTranslate: { default: () => (key) => key },
	},

	/** @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md */
	provide() {
		return {
			cnFormatters: {
				...(this.parentFormatters || {}),
				[NEXT_STEP_FORMATTER]: this.formatNextStep,
			},
		}
	},

	inheritAttrs: false,

	props: {
		/** The placement's content blob, the library list's `content`. */
		content: OBJECT_PROP,
	},

	data() {
		return {
			/** The footer figures once read, null before or after a failed read. */
			totals: null,
			/** Next steps per column key: row id → record, or null when it has none. */
			nextSteps: {},
		}
	},

	computed: {
		/**
		 * @return {object|null} The footer config, null without one.
		 *
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
		 */
		footerSum() {
			const config = this.content?.footerSum
			return config
				&& typeof config === 'object'
				&& typeof config.field === 'string'
				&& config.field !== ''
				? config
				: null
		},

		/** @return {boolean} Whether the host draws its footer line. */
		hasFooter() {
			return this.footerSum !== null
		},

		/**
		 * The footer links the host draws on its own line: those with a plain
		 * `href`. The others (a route, a group) stay with the library list.
		 *
		 * @return {Array<{key: string, label: string, href: string}>}
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
		 */
		footLinks() {
			if (!this.hasFooter) {
				return []
			}
			const links = Array.isArray(this.content?.footerLinks)
				? this.content.footerLinks
				: []
			const translate =
				typeof this.cnTranslate === 'function'
					? this.cnTranslate
					: (key) => key
			return links
				.map((link, index) => ({ link, index }))
				.filter(({ link }) => this.isPlainLink(link))
				.map(({ link, index }) => ({
					key: `link-${index}`,
					label: translate(link.label),
					href: link.href,
				}))
		},

		/**
		 * @return {Array<object>} The next-step columns, by key.
		 *
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
		 */
		nextStepColumns() {
			const columns = Array.isArray(this.content?.columns)
				? this.content.columns
				: []
			return columns.filter(
				(column) =>
					column
					&& typeof column === 'object'
					&& column.type === 'next-step'
					&& column.nextStep
					&& column.nextStep.register
					&& column.nextStep.schema
					&& column.nextStep.relation,
			)
		},

		/**
		 * The content the library list gets: next-step columns drawn by the
		 * host formatter, the footer links the host draws taken out.
		 *
		 * @return {object}
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
		 */
		listContent() {
			const content = this.content || {}
			const out = { ...content }
			if (this.nextStepColumns.length > 0) {
				out.columns = content.columns.map((column) => {
					if (!this.nextStepColumns.includes(column)) {
						return column
					}
					const { type, nextStep, ...rest } = column
					return {
						...rest,
						formatter: NEXT_STEP_FORMATTER,
						formatterOptions: { column: column.key },
					}
				})
			}
			if (this.hasFooter && Array.isArray(content.footerLinks)) {
				out.footerLinks = content.footerLinks.filter(
					(link) => !this.isPlainLink(link),
				)
			}
			return out
		},

		/**
		 * @return {string} The footer line, '' while the figures are not read.
		 *
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
		 */
		footerText() {
			if (!this.footerSum || !this.totals) {
				return ''
			}
			return footerLine(
				this.footerSum.text,
				this.totals,
				this.footerSum.format,
				readerDateLocale(),
			)
		},

		/**
		 * @return {string} What the footer read depends on, to read it again when it changes.
		 *
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
		 */
		footerKey() {
			if (!this.footerSum) {
				return ''
			}
			const { register, schema, filter } = this.content
			return JSON.stringify([
				register,
				schema,
				filter,
				this.footerSum.field,
				this.footerSum.weight,
				this.footerSum.limit,
			])
		},
	},

	watch: {
		/** @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md */
		footerKey: {
			/** @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md */
			handler() {
				this.readTotals()
			},

			immediate: true,
		},

		/** @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md */
		nextStepColumns() {
			this.nextSteps = {}
		},
	},

	/** @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md */
	created() {
		/** Row ids waiting for their next step, per column key. */
		this.pendingSteps = {}
		this.stepTimer = null
	},

	beforeUnmount() {
		clearTimeout(this.stepTimer)
	},

	methods: {
		/**
		 * Whether the host draws this footer link: a label and a plain href.
		 *
		 * @param {object} link The footer link.
		 * @return {boolean}
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
		 */
		isPlainLink(link) {
			return Boolean(
				link
				&& typeof link.label === 'string'
				&& link.label !== ''
				&& typeof link.href === 'string'
				&& link.href !== ''
				&& !link.route
				&& !link.group,
			)
		},

		/**
		 * Read the footer figures: the list's register, schema and filter,
		 * every page up to the limit, the weight's relation extended.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-an-object-list-can-close-with-the-sum-of-a-field-req-wdg-075
		 */
		async readTotals() {
			const config = this.footerSum
			const { register, schema } = this.content || {}
			this.totals = null
			if (!config || !register || !schema) {
				return
			}
			const resolved = dropOptionalUnresolved(
				resolveFilterTokens(this.content.filter || {}, {}),
			)
			if (hasUnresolvedTokens(resolved)) {
				return
			}
			const limit =
				Number.isInteger(config.limit) && config.limit > 0
					? config.limit
					: FOOTER_SUM_LIMIT
			const params = { ...filterParams(resolved), _limit: limit, _page: 1 }
			const relation = config.weight?.relation
			if (typeof relation === 'string' && relation !== '') {
				params._extend = [relation.split('.')[0]]
			}
			const key = this.footerKey
			try {
				const url = generateUrl(
					'/apps/openregister/api/objects/{register}/{schema}',
					{ register, schema },
				)
				const response = await axios.get(url, { params })
				if (key !== this.footerKey) {
					return
				}
				this.totals = footerTotals(response?.data?.results || [], config)
			} catch {
				this.totals = null
			}
		},

		/**
		 * The `next-step` cell formatter: the row's next step once read; asks
		 * for it the first time a row is drawn.
		 *
		 * @param {unknown} value The cell value (unused).
		 * @param {object} row The row.
		 * @param {object} property The schema property (unused).
		 * @param {{column?: string}} [options] Names the column.
		 * @return {string}
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-an-object-list-column-can-show-a-rows-next-step-req-wdg-076
		 */
		formatNextStep(value, row, property, options) {
			const column = this.nextStepColumns.find(
				(entry) => entry.key === options?.column,
			)
			const id = recordId(row)
			if (!column || id === '') {
				return ''
			}
			const steps = this.nextSteps[column.key]
			if (!steps || !(id in steps)) {
				this.askNextStep(column.key, id)
				return ''
			}
			const text = nextStepText(steps[id], column.nextStep, readerDateLocale())
			if (text !== '') {
				return text
			}
			const empty = column.nextStep.emptyLabel
			return typeof empty === 'string' ? this.cnTranslate(empty) : ''
		},

		/**
		 * Queue a row for its next step; the queue is read in one request.
		 *
		 * @param {string} columnKey The column.
		 * @param {string} id The row id.
		 * @return {void}
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
		 */
		askNextStep(columnKey, id) {
			const pending =
				this.pendingSteps[columnKey]
				|| (this.pendingSteps[columnKey] = new Set())
			pending.add(id)
			if (this.stepTimer === null) {
				this.stepTimer = setTimeout(() => this.readNextSteps(), 0)
			}
		},

		/**
		 * Read the queued rows' next steps, one request per column.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
		 */
		async readNextSteps() {
			this.stepTimer = null
			const queued = this.pendingSteps
			this.pendingSteps = {}
			await Promise.all(
				Object.entries(queued).map(([columnKey, ids]) =>
					this.readColumnSteps(columnKey, [...ids]),
				),
			)
		},

		/**
		 * Read the next steps of some rows for one column and keep them; a
		 * row without one keeps null, so it is not asked again.
		 *
		 * @param {string} columnKey The column.
		 * @param {Array<string>} ids The row ids.
		 * @return {Promise<void>}
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
		 */
		async readColumnSteps(columnKey, ids) {
			const column = this.nextStepColumns.find(
				(entry) => entry.key === columnKey,
			)
			if (!column || ids.length === 0) {
				return
			}
			const config = column.nextStep
			const params = {
				...filterParams(config.open || {}),
				[config.relation]: ids,
				_limit: Math.min(200, Math.max(50, ids.length * 10)),
				_page: 1,
			}
			if (config.date) {
				params[`_order[${config.date}]`] = 'asc'
			}
			let picked
			try {
				const url = generateUrl(
					'/apps/openregister/api/objects/{register}/{schema}',
					{ register: config.register, schema: config.schema },
				)
				const response = await axios.get(url, { params })
				picked = pickNextSteps(response?.data?.results || [], config)
			} catch {
				picked = new Map()
			}
			const steps = { ...(this.nextSteps[columnKey] || {}) }
			for (const id of ids) {
				steps[id] = picked.get(id) || null
			}
			this.nextSteps[columnKey] = steps
		},

		/**
		 * A row click with `content.rowLink`: open the other app's route, in a
		 * new tab on ctrl, cmd, shift or a middle click.
		 *
		 * @param {object} row The row.
		 * @param {MouseEvent} [event] The click.
		 * @return {void}
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-an-object-list-row-can-open-a-route-of-another-app-req-wdg-077
		 */
		onRowClick(row, event) {
			const rowLink = this.content?.rowLink
			if (
				!rowLink
				|| this.content.rowRoute
				|| (row && row._readOnly === true)
			) {
				return
			}
			const path = rowLinkPath(rowLink, row)
			if (path === null) {
				return
			}
			const url = generateUrl(path)
			if (wantsNewTab(event)) {
				event?.preventDefault?.()
				window.open(url, '_blank', 'noopener')
				return
			}
			window.location.assign(url)
		},
	},
}
</script>

<style scoped>
.object-list-host {
	display: flex;
	flex-direction: column;
	height: 100%;
	min-height: 0;
}

.object-list-host__list {
	flex: 1 1 auto;
	min-height: 0;
}

/* Board conduction/LpToday "Mijn leads": the totals left, the link right,
   under a rule, in the muted text colour. */
.object-list-host__foot {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	justify-content: space-between;
	gap: 4px 16px;
	padding: 12px 20px;
	border-top: 1px solid var(--color-border, #b6c2dd);
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.object-list-host__links {
	display: inline-flex;
	gap: 16px;
}

.object-list-host__link {
	color: var(--color-primary-element-text-dark, var(--color-primary-element));
	font-weight: 600;
	text-decoration: none;
}

.object-list-host__link:hover,
.object-list-host__link:focus-visible {
	text-decoration: underline;
}
</style>
