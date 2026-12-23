<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="attention-widget"
		:class="{
			'attention-widget--columns': isColumns,
			'attention-widget--list': isList,
			'attention-widget--rows': isRows,
			'attention-widget--plain-rows': isList && content?.plainRows === true,
			'attention-widget--rows-centred':
				isList && content?.rowAlign === 'center',
		}"
		:style="isColumns ? { '--attention-columns': columns } : undefined"
		data-testid="attention-widget">
		<div v-if="heading" class="attention-widget__head">
			<h2 class="attention-widget__heading">
				{{ heading }}
			</h2>
			<span
				v-if="state === 'items'"
				class="attention-widget__summary"
				data-testid="attention-summary">
				{{
					n(
						'launchpad',
						'%n thing from all your apps that needs attention today',
						'%n things from all your apps that need attention today',
						visibleItems.length,
					)
				}}
			</span>
		</div>
		<!-- While the apps are asked, the list waits in the rows it loads into
		     (a date column in `layout: "list"`), as the card's placeholder did;
		     the words stay for assistive technology only. -->
		<div
			v-if="state === 'loading'"
			class="attention-widget__state attention-widget__state--loading"
			data-testid="attention-loading">
			<CnWidgetPlaceholder
				:shape="isList ? 'dated' : 'rows'"
				:count="loadingRows" />
			<span class="attention-widget__sr">{{
				t('launchpad', 'Checking your apps…')
			}}</span>
		</div>

		<div
			v-else-if="state === 'error'"
			class="attention-widget__state attention-widget__state--failed"
			role="alert"
			data-testid="attention-error">
			{{
				t(
					'launchpad',
					'This list could not be loaded. Reload the page to try again.',
				)
			}}
		</div>

		<template v-else>
			<!-- The columns layout shows at most a handful of items side by side and
			     draws no filter field (LpToday "Vandaag eerst"). -->
			<WidgetRowFilter
				v-if="items.length > 0 && !isColumns && !isList && !isRows"
				v-model="rowFilter" />
			<ul
				v-if="visibleItems.length > 0"
				class="attention-widget__list"
				data-testid="attention-list">
				<li
					v-for="item in visibleItems"
					:key="item.key"
					class="attention-widget__item"
					:class="`attention-widget__item--${item.severity}`"
					:data-testid="`attention-item-${item.appId}-${item.id}`">
					<!-- `layout: "list"`: one ruled row that is itself the link, a
					     short "when" column before the text and a chevron after it. -->
					<a v-if="isList" class="attention-widget__row" :href="item.href">
						<span
							class="attention-widget__when"
							data-testid="attention-when"
							>{{ whenLabel(item) }}</span
						>
						<span class="attention-widget__text">
							<strong class="attention-widget__title">
								<span class="attention-widget__sr">{{
									severityLabel(item.severity)
								}}</span>
								{{ item.title }}
							</strong>
							<span class="attention-widget__reason">{{
								item.reason
							}}</span>
						</span>
						<svg
							class="attention-widget__chevron"
							width="16"
							height="16"
							viewBox="0 0 24 24"
							aria-hidden="true">
							<path
								d="M8.59,16.58L13.17,12L8.59,7.41L10,6L16,12L10,18L8.59,16.58Z" />
						</svg>
					</a>
					<template v-else>
						<!-- `layout: "rows"`: the severity is a mark the height of the
						     row's text, not the item's whole edge. -->
						<span
							v-if="isRows"
							class="attention-widget__mark"
							aria-hidden="true" />
						<span class="attention-widget__text">
							<strong class="attention-widget__title">
								<span class="attention-widget__sr">{{
									severityLabel(item.severity)
								}}</span>
								{{ item.title }}
							</strong>
							<span class="attention-widget__reason">{{
								item.reason
							}}</span>
						</span>
						<span class="attention-widget__app">{{ item.appName }}</span>
						<a class="attention-widget__action" :href="item.href">
							{{ item.actionLabel }}
						</a>
					</template>
				</li>
			</ul>

			<p
				v-if="hiddenCount > 0"
				class="attention-widget__more"
				data-testid="attention-more">
				{{ t('launchpad', 'And {count} more.', { count: hiddenCount }) }}
			</p>

			<!-- Only when EVERY source was checked. With a failure in the mix
			     this sentence would be a claim nobody verified (REQ-ATT-005). -->
			<p
				v-if="state === 'clear'"
				class="attention-widget__state"
				data-testid="attention-clear">
				{{ t('launchpad', 'Nothing needs your attention right now.') }}
			</p>

			<p
				v-if="state === 'none'"
				class="attention-widget__state"
				data-testid="attention-none">
				{{
					t('launchpad', 'None of your apps reports attention items yet.')
				}}
			</p>

			<p
				v-if="failedApps.length > 0"
				class="attention-widget__failed"
				role="status"
				data-testid="attention-failed">
				{{
					t('launchpad', 'Could not check: {apps}', {
						apps: failedApps.join(', '),
					})
				}}
			</p>
		</template>
	</div>
</template>

<script>
import { CnWidgetPlaceholder } from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import WidgetRowFilter from '../WidgetRowFilter.vue'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import {
	expandToRecords,
	loadAttentionFeed,
	orderByWhen,
	whenDate,
} from '../../../services/attentionFeed.js'
import { subscribeToSources } from '../../../services/widgetSubscriptions.js'
import { catalogueText } from '../../../utils/catalogueText.js'
import { logger } from '../../../utils/logger.js'
import { filterRows } from '../../../utils/rowFilter.js'

const DEFAULT_LIMIT = 5
const MAX_LIMIT = 10

/**
 * AttentionWidget — "First today": what needs the employee's attention, from
 * all their apps, in one ranked list with a link into each app
 * (openspec/specs/attention-feed).
 *
 * The widget has five states and keeps three of them apart on purpose:
 * `clear` (every source checked, nothing to do), `none` (no app declares
 * anything) and a failure. A source that could not be checked is named under
 * the list and takes the "nothing needs your attention" sentence away.
 */
export default {
	name: 'AttentionWidget',

	components: {
		CnWidgetPlaceholder,
		WidgetRowFilter,
	},

	props: {
		/**
		 * The widget is a miniature in Add widget (REQ-WDG-048): it draws
		 * its sample content and sends no request.
		 */
		preview: { type: Boolean, default: false },

		/** The placement the widget renders, whose id a calendar source reads its events through (REQ-ATT-CALENDAR-001). */
		placement: { type: Object, default: null },

		/** Persisted widget content (`layout`: `columns`, `list` or `rows`): `{ limit, layout, columns, itemCards, sources, appSources, order }`; `itemCards` draws one card per record, `sources` adds the widget's own attention sources, `appSources: false` leaves the apps' own out, `order: "when"` sorts rows by their when date. */
		content: OBJECT_PROP,
	},

	data() {
		return {
			loading: true,
			loadFailed: false,
			items: [],
			failedApps: [],
			sourceCount: 0,
			// REQ-DWMS-008: the row filter is view state only. Never saved,
			// never shared, gone after a reload.
			rowFilter: '',
			// The clock and language for the "when" column; tests set them.
			now: null,
			locale: document.documentElement.lang || undefined,
		}
	},

	computed: {
		/**
		 * How many rows the list waits in while it loads: its limit, at most 6.
		 *
		 * @return {number} The row count.
		 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-2
		 */
		loadingRows() {
			return Math.min(this.limit, 6)
		},

		/**
		 * How many lines to show, 1 to 10.
		 *
		 * @return {number} The limit.
		 * @spec openspec/specs/attention-feed/spec.md#req-att-004
		 */
		limit() {
			const limit = Number(this.content?.limit)
			if (!Number.isInteger(limit) || limit < 1) {
				return DEFAULT_LIMIT
			}
			return Math.min(limit, MAX_LIMIT)
		},

		/**
		 * The items the person's row filter keeps (REQ-DWMS-008); the loaded
		 * items and the widget's settings are never touched.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md#requirement-req-dwms-008-search-inside-a-widgets-results
		 */
		filteredItems() {
			return filterRows(this.items, this.rowFilter, [
				'title',
				'reason',
				'appName',
			])
		},

		/** @spec openspec/specs/attention-feed/spec.md#req-att-004 */
		/**
		 * Whether the items stand side by side, one row of `columns`
		 * (`content.layout: "columns"`), as LpToday's "Vandaag eerst".
		 *
		 * @return {boolean}
		 * @spec openspec/changes/lpvandaag-start-page/specs/lpvandaag-start-page/spec.md#requirement-vandaag-eerst-is-one-row
		 */
		isColumns() {
			return this.content?.layout === 'columns'
		},

		/**
		 * Whether the items are ruled rows with a "when" column, the title and
		 * reason, and a chevron (`content.layout: "list"`); the whole row is
		 * the link, so the app chip and the action button are not drawn.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-12-04-attention-list-layout/specs/attention-feed/spec.md
		 */
		isList() {
			return this.content?.layout === 'list'
		},

		/**
		 * Whether the items are ruled rows, each a severity mark, the title
		 * over the reason, then the app chip and the action at the end of
		 * the same line (`content.layout: "rows"`), as LpStart's "Today
		 * first". No row filter is drawn.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/attention-feed/spec.md
		 */
		isRows() {
			return this.content?.layout === 'rows'
		},

		/**
		 * How many items stand side by side in the columns layout: 1 to 4,
		 * 3 by default.
		 *
		 * @return {number}
		 * @spec openspec/changes/lpvandaag-start-page/specs/lpvandaag-start-page/spec.md#requirement-vandaag-eerst-is-one-row
		 */
		columns() {
			const columns = Number(this.content?.columns)
			return Number.isInteger(columns) && columns >= 1 && columns <= 4
				? columns
				: 3
		},

		/**
		 * The widget's own heading (`content.title`), drawn with the count
		 * of items beside it; '' without one, when the card's header names
		 * the widget.
		 *
		 * @return {string}
		 * @spec openspec/changes/lpvandaag-start-page/specs/lpvandaag-start-page/spec.md#requirement-vandaag-eerst-is-one-row
		 */
		heading() {
			const title = this.content?.title
			// The seeded start page's "First thing today" reads in the reader's language.
			return typeof title === 'string'
				? catalogueText(title, this.content)
				: ''
		},

		visibleItems() {
			return this.filteredItems.slice(0, this.limit)
		},

		/** @spec openspec/specs/attention-feed/spec.md#req-att-004 */
		hiddenCount() {
			return Math.max(0, this.filteredItems.length - this.limit)
		},

		/**
		 * Which of the five states the widget is in.
		 *
		 * @return {string} `loading`, `error`, `items`, `clear`, `none` or `failed`.
		 * @spec openspec/specs/attention-feed/spec.md#req-att-005
		 */
		state() {
			if (this.loading) {
				return 'loading'
			}
			if (this.loadFailed) {
				return 'error'
			}
			if (this.items.length > 0) {
				return 'items'
			}
			if (this.failedApps.length > 0) {
				return 'failed'
			}
			return this.sourceCount === 0 ? 'none' : 'clear'
		},
	},

	/**
	 * @spec openspec/specs/attention-feed/spec.md#req-att-005
	 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-a-widgets-miniature-is-the-widget-itself-scaled-down-req-wdg-048
	 */
	async created() {
		if (this.preview) {
			// REQ-WDG-048: a miniature draws its sample state.
			Object.assign(this.$data, {
				loading: false,
				...(this.content?.sampleData || {}),
			})
			return
		}
		// Read again when a source the feed counts changes elsewhere on the
		// board (widget-subscriptions).
		this.stopFollowing = subscribeToSources(
			() => [
				...(Array.isArray(this.content?.sources)
					? this.content.sources.map((s) => s?.source ?? s)
					: []),
				...(this.readSources ?? []),
			],
			() => this.load(true),
		)
		await this.load()
	},

	/**
	 * Stop following the sources the feed counts.
	 *
	 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-a-widget-reads-again-when-a-source-it-shows-changes
	 */
	beforeUnmount() {
		this.stopFollowing?.()
		this.stopFollowing = null
	},

	methods: {
		t,
		n,

		/**
		 * Load and count. A failure of the sources endpoint is the widget's
		 * own failure; a failure of one count is that source's.
		 *
		 * @spec openspec/specs/attention-feed/spec.md#req-att-005
		 * @spec openspec/changes/archive/2026-11-24-start-page-board-sync/specs/attention-feed/spec.md#requirement-vandaag-eerst-can-draw-one-card-per-record-req-att-007
		 * @param {boolean} [quiet] Keep the cards shown while reading (a reread after a change).
		 * @spec openspec/changes/attention-calendar-source/specs/attention-feed/spec.md
		 */
		async load(quiet = false) {
			this.loading = !quiet
			this.loadFailed = false
			try {
				const perRecord = this.content?.itemCards === true
				const feed = await loadAttentionFeed({
					perSource: perRecord ? this.limit : 1,
					sources: this.content?.sources,
					placementId: this.placement?.id,
					...(this.content?.appSources === false
						? { appSources: false }
						: {}),
				})
				const items = perRecord
					? expandToRecords(feed.items, (schema) =>
							t('launchpad', 'Open {item}', {
								item: schema || t('launchpad', 'item'),
							}),
						)
					: feed.items
				// `content.order: "when"` (REQ-ATT-ORDER-WHEN-001): earliest first.
				this.items =
					this.content?.order === 'when'
						? orderByWhen(items, this.content?.whenField)
						: items
				this.readSources = feed.read ?? []
				this.failedApps = feed.failedApps
				this.sourceCount = feed.sourceCount
			} catch (error) {
				logger.error('Failed to load the attention feed:', error)
				this.loadFailed = true
			} finally {
				this.loading = false
			}
		},

		/**
		 * The short "when" of a row in the list layout: the record's
		 * `content.whenField` date as a time when it falls today and has one,
		 * "today" when it falls today without one, else day and month.
		 * Without a date (a counted source, no field set) the column stays
		 * empty, so every row keeps the same inset.
		 *
		 * @param {object} item The feed item; a per-record item carries `record`.
		 * @return {string} The label, or ''.
		 * @spec openspec/changes/archive/2026-12-04-attention-list-layout/specs/attention-feed/spec.md
		 */
		whenLabel(item) {
			const field = item.whenField || this.content?.whenField
			const raw =
				typeof field === 'string' && field !== ''
					? item.record?.[field]
					: undefined
			const date = whenDate(item, this.content?.whenField)
			if (!date) {
				return ''
			}
			const now = this.now ? new Date(this.now) : new Date()
			const sameDay = date.toDateString() === now.toDateString()
			// A date-only value, or a source that asks for the day only
			// (`whenPrecision: "day"`, REQ-ATT-WHEN-SOURCE-001), reads "today".
			const dateOnly =
				item.whenPrecision === 'day'
				|| (typeof raw === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(raw))
			if (sameDay) {
				return dateOnly || (date.getHours() === 0 && date.getMinutes() === 0)
					? t('launchpad', 'today')
					: // 24-hour, as the calendar widget: "03:30 PM" (en) does not
						// fit the narrow when column and wraps to two lines.
						date.toLocaleTimeString(this.locale, {
							hour: '2-digit',
							minute: '2-digit',
							hourCycle: 'h23',
						})
			}
			return date
				.toLocaleDateString(this.locale, { day: 'numeric', month: 'short' })
				.replace('.', '')
		},

		/**
		 * Severity in words, for assistive technology: the coloured edge
		 * alone would say it by colour only.
		 *
		 * @param {string} severity `error`, `warning` or `info`.
		 * @return {string} The spoken prefix.
		 * @spec openspec/specs/attention-feed/spec.md#req-att-006
		 */
		severityLabel(severity) {
			if (severity === 'error') {
				return t('launchpad', 'Urgent:')
			}
			if (severity === 'warning') {
				return t('launchpad', 'Soon:')
			}
			return t('launchpad', 'For your information:')
		},
	},
}
</script>

<style scoped>
.attention-widget {
	display: flex;
	flex-direction: column;
	gap: 4px;
	height: 100%;
	overflow-y: auto;
	/* #3750: no side padding of its own, the card's padding sets the left edge. */
	padding: 4px 0 12px;
}

.attention-widget__list {
	list-style: none;
	margin: 0;
	padding: 0;
}

.attention-widget__head {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	justify-content: space-between;
	gap: 4px 12px;
	margin-bottom: 6px;
}

.attention-widget__heading {
	margin: 0;
	font-size: 16px;
	font-weight: 700;
	line-height: 1.3;
}

.attention-widget__summary {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

/* `layout: "columns"`: the items in one row, each with its title, reason
   and app on the left and its action on the right (LpToday). */
.attention-widget--columns {
	padding: 0;
}

.attention-widget--columns .attention-widget__list {
	display: grid;
	grid-template-columns: repeat(var(--attention-columns, 3), minmax(0, 1fr));
	gap: 12px;
}

.attention-widget--columns .attention-widget__item {
	display: grid;
	grid-template-areas: 'text action' 'app action';
	grid-template-columns: minmax(0, 1fr) auto;
	align-items: center;
	gap: 2px 12px;
	padding: 0 0 0 12px;
	border-bottom: 0;
}

.attention-widget--columns .attention-widget__text {
	grid-area: text;
	min-width: 0;
}

.attention-widget--columns .attention-widget__title,
.attention-widget--columns .attention-widget__reason {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.attention-widget--columns .attention-widget__reason {
	font-size: 13px;
}

.attention-widget--columns .attention-widget__app {
	grid-area: app;
	justify-self: start;
	margin-top: 2px;
	padding: 1px 8px;
	font-size: 12px;
	font-weight: 600;
}

.attention-widget--columns .attention-widget__action {
	grid-area: action;
	min-height: 34px;
	font-size: 13px;
}

/* `layout: "list"`: ruled rows, a 46px "when" column in the severity's
   colour, title over reason, a chevron at the end. The row is the link. */
.attention-widget--list {
	padding: 0;
	overflow-y: visible;
}

/* --cn-attention-list-offset-top: a placement's styleConfig.cssVars can move the
   list up or down under the title (only --cn-* names pass). Unset, 0 holds. */
.attention-widget--list .attention-widget__list {
	margin-top: var(--cn-attention-list-offset-top, 0px);
}

.attention-widget--list .attention-widget__item {
	display: block;
	padding: 0;
	border-inline-start: 0;
	border-bottom: 0;
}

.attention-widget--list .attention-widget__item + .attention-widget__item {
	border-top: 1px solid var(--launchpad-attention-rule-color, var(--color-border));
}

.attention-widget__row {
	display: flex;
	align-items: flex-start;
	gap: 12px;
	padding: 12px 0;
	color: var(--color-main-text);
	text-decoration: none;
}

.attention-widget__when {
	flex: none;
	width: var(--launchpad-attention-when-width, 46px);
	font-size: 13px;
	font-weight: 500;
	line-height: 18px;
	color: var(--launchpad-attention-when-color, var(--color-primary-element));
}

/* The severity's TEXT colour: on Nextcloud 34, --color-error and
   --color-warning are pale backgrounds (#FFE7E7, #FFEEC5), unreadable as
   text on a white card (REQ-ATT-WHEN-001). */
.attention-widget__item--error .attention-widget__when {
	color: var(--color-error-text);
}

.attention-widget__item--warning .attention-widget__when {
	color: var(--color-warning-text);
}

.attention-widget--list .attention-widget__text {
	flex: 1;
	min-width: 0;
}

/* --cn-attention-title-line-height, --cn-attention-reason-line-height and
   --cn-attention-reason-white-space: a placement's styleConfig.cssVars can set
   the row's line heights and let the reason wrap. Unset, the line height is
   inherited (an unset var() makes the declaration inherit) and the reason
   stays on one line with an ellipsis, as before. */
.attention-widget--list .attention-widget__title {
	font-size: 15px;
	font-weight: 500;
	line-height: var(--cn-attention-title-line-height);
}

.attention-widget--list .attention-widget__reason {
	font-size: 13px;
	line-height: var(--cn-attention-reason-line-height);
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: var(--cn-attention-reason-white-space, nowrap);
}

.attention-widget__chevron {
	flex: none;
	align-self: center;
	fill: var(--launchpad-attention-chevron-color, var(--color-primary-element));
}

/*
 * `content.plainRows: true` (REQ-ATT-PLAIN-001): a list row reads as text,
 * not as a prose link. Off by default. A theme that colours and underlines
 * every link with `!important` (thematiq's nldesign sheets) painted the
 * titles and reasons link blue and underlined; the two `:not(#…)` raise
 * these rules above that one, as for `.attention-widget__action` below.
 */
.attention-widget--plain-rows
	.attention-widget__row.attention-widget__row:not(#attention-a):not(#attention-b),
.attention-widget--plain-rows
	.attention-widget__row:not(#attention-a):not(#attention-b)
	.attention-widget__title {
	color: var(
		--cn-attention-title-color,
		var(--launchpad-attention-title-color, var(--color-main-text))
	) !important;
	text-decoration: none !important;
}

.attention-widget--plain-rows
	.attention-widget__row:not(#attention-a):not(#attention-b)
	.attention-widget__reason {
	color: var(
		--launchpad-attention-reason-color,
		var(--color-text-maxcontrast)
	) !important;
	text-decoration: none !important;
}

/*
 * `content.rowAlign: "center"` (REQ-ATT-ROW-ALIGN-001): a list row centres
 * its "when" column and chevron on the row, so a one-line time sits in the
 * middle of a two-line title and reason. Off by default (top-aligned).
 */
.attention-widget--rows-centred .attention-widget__row {
	align-items: center;
}

.attention-widget--plain-rows .attention-widget__title {
	font-weight: var(--launchpad-attention-title-weight, 500);
}

/* `layout: "rows"`: one ruled row per item, a 4px severity mark as tall as
   the row's text, the title over the reason, the app chip and the action at
   the end (LpStart). A rule between rows only: the card's header draws the
   one above the first. --launchpad-attention-rule-color colours the rule. */
.attention-widget--rows {
	padding: 0;
}

.attention-widget--rows .attention-widget__item {
	flex-wrap: wrap;
	align-items: center;
	gap: 10px 16px;
	padding: 14px 0;
	border-inline-start: 0;
	border-bottom: 0;
}

.attention-widget--rows .attention-widget__item + .attention-widget__item {
	border-top: 1px solid var(--launchpad-attention-rule-color, var(--color-border));
}

.attention-widget__mark {
	flex: none;
	align-self: stretch;
	width: 4px;
	min-height: 40px;
	background: var(--color-border-dark);
}

.attention-widget__item--error .attention-widget__mark {
	background: var(--color-element-error, var(--color-error));
}

.attention-widget__item--warning .attention-widget__mark {
	background: var(--color-warning);
}

.attention-widget--rows .attention-widget__text {
	flex: 1 1 320px;
	min-width: 0;
}

@media (max-width: 960px) {
	.attention-widget--columns .attention-widget__list {
		grid-template-columns: minmax(0, 1fr);
	}
}

.attention-widget__item {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px 16px;
	padding: 12px 0 12px 12px;
	border-inline-start: 4px solid var(--color-border-dark);
	border-bottom: 1px solid var(--color-border);
}

.attention-widget__item:last-child {
	border-bottom: 0;
}

.attention-widget__item--error {
	border-inline-start-color: var(--color-element-error, var(--color-error));
}

.attention-widget__item--warning {
	border-inline-start-color: var(--color-warning);
}

.attention-widget__text {
	display: flex;
	flex: 1 1 240px;
	flex-direction: column;
	gap: 2px;
}

.attention-widget__reason,
.attention-widget__more,
.attention-widget__failed,
.attention-widget__state {
	color: var(--color-text-maxcontrast);
}

.attention-widget__state--loading {
	position: relative;
}

.attention-widget__app {
	padding: 2px 10px;
	border-radius: var(--border-radius-pill);
	background: var(--color-background-dark);
	color: var(--color-main-text);
	font-size: 13px;
}

.attention-widget__action {
	display: inline-flex;
	align-items: center;
	min-height: var(--default-clickable-area, 34px);
	padding: 0 14px;
	border-radius: var(--border-radius-element, var(--border-radius));
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
	font-weight: 600;
	text-decoration: none;
}

.attention-widget__action:hover,
.attention-widget__action:focus-visible {
	background: var(--color-primary-element-hover);
}

/*
 * The action is a link drawn as a button. A theme that colours every link
 * with `!important` (thematiq's nldesign sheets: `a:not(#header a)...`,
 * which carries an id in its specificity) painted its text the link blue on
 * the blue button, so the button read as an empty bar (:8080, 7 October),
 * and underlined it.
 * The two `:not(#…)` raise this rule above that one, so the button keeps
 * the text colour that belongs to its own background in every theme.
 */
.attention-widget__action.attention-widget__action:not(#attention-a):not(
		#attention-b
	) {
	color: var(--color-primary-element-text) !important;
	text-decoration: none !important;
}

.attention-widget__action:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

.attention-widget__more,
.attention-widget__failed,
.attention-widget__state {
	margin: 8px 0 0;
}

.attention-widget__state--failed {
	color: var(--color-main-text);
}

.attention-widget__sr {
	position: absolute;
	width: 1px;
	height: 1px;
	overflow: hidden;
	clip-path: inset(50%);
	white-space: nowrap;
}
</style>
