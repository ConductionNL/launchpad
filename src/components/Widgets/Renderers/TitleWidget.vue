<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="lp-title-widget"
		:class="{
			'lp-title-widget--one-line': oneLine,
			'lp-title-widget--greeting-heading': greetingAsHeading,
			'lp-title-widget--figures-wrap': figuresWrap,
			'lp-title-widget--figures-below': figuresBelow,
			'lp-title-widget--figure-lines-one-line': figureLinesOneLine,
			'lp-title-widget--figure-note-size': figureNoteSize !== null,
			'lp-title-widget--no-controls': !showControls,
		}"
		:style="insetStyle"
		data-testid="title-widget">
		<!-- The emblem beside the title (`content.emblem`, board LpToday): an
		     image address, or `true` for the house style's emblem
		     (--nldesign-emblem-url), at its own width. Decoration. -->
		<img
			v-if="emblem !== null"
			class="lp-title-widget__emblem"
			:src="emblem"
			alt=""
			data-testid="title-widget-emblem" />
		<div class="lp-title-widget__text">
			<p
				v-if="dateLine !== ''"
				class="lp-title-widget__date"
				data-testid="title-widget-date">
				{{ dateLine }}
			</p>
			<h1 class="lp-title-widget__title" data-testid="title-widget-title">
				{{ heading }}
			</h1>
			<p
				v-if="kindLabel !== '' || subline !== ''"
				class="lp-title-widget__subline"
				data-testid="title-widget-subline">
				<span
					v-if="kindLabel !== ''"
					class="lp-title-widget__kind"
					data-testid="title-widget-kind">
					<component :is="kindIcon" :size="16" />
					{{ kindLabel }}
				</span>
				<span v-if="subline !== ''" class="lp-title-widget__line">{{
					subline
				}}</span>
			</p>
			<!-- REQ-TTL-010: a sentence with live counts, shown once every count is read. -->
			<p
				v-if="summary !== ''"
				class="lp-title-widget__summary"
				data-testid="title-widget-summary">
				{{ summary }}
			</p>
		</div>
		<!-- The figures beside the greeting (`content.figures`, board kvk/LpStart):
		     the header widget's figure tiles, read the same way. -->
		<CnHeaderWidget
			v-if="figures.length > 0 && !oneLine"
			class="lp-title-widget__figures"
			:content="figuresContent"
			data-testid="title-widget-figures" />
		<!-- REQ-TTL-007: the page's More, Download and period controls are
		     teleported in here at the top right (headerActionsDock.js); kiosk,
		     share and embed put nothing here. With `content.showControls`
		     false the dock stays, hidden, so the controls neither show here
		     nor fall back to another row. -->
		<div
			:class="[
				dockClass,
				{ 'lp-title-widget__actions--hidden': !showControls },
			]"
			class="lp-title-widget__actions"
			data-testid="title-widget-actions" />
	</div>
</template>

<script>
import { CnHeaderWidget } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import AccountGroupOutline from 'vue-material-design-icons/AccountGroupOutline.vue'
import AccountOutline from 'vue-material-design-icons/AccountOutline.vue'
import ShareVariant from 'vue-material-design-icons/ShareVariant.vue'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import { resolveTileCount } from '../../../services/tileCount.js'
import { TITLE_WIDGET_DOCK_CLASS } from '../../../utils/headerActionsDock.js'
import { readerDateLocale } from '../../../utils/readerDateLocale.js'
import {
	countSource,
	summaryCounts,
	summaryText,
} from '../../../utils/titleSummary.js'
import {
	dashboardKindText,
	descriptionLine,
	greetingHeading,
	greetingLine,
	titleContent,
} from '../../../utils/titleWidget.js'

/**
 * The reader's display name, '' when unknown.
 *
 * @return {string}
 */
function readerDisplayName() {
	try {
		return String(getCurrentUser()?.displayName ?? '')
	} catch {
		return ''
	}
}

/**
 * The reader's locale for dates: the language's words in the locale's region,
 * undefined when unknown.
 *
 * @return {string|undefined}
 */
function readerLocale() {
	return readerDateLocale()
}

/**
 * TitleWidget: the `title` widget (board LpTitleWidget). The dashboard's name
 * in the reader's language as the page's h1, on the page ground without a
 * card, with one subline under it: the greeting with date and week, the
 * description line, or nothing. At one row high only the title shows, on one
 * line. The widget stores no title text; the page provides the dashboard as
 * `dashboardTitleContext`.
 *
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-dashboard-title-is-a-widget-req-ttl-001
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
 */

/**
 * A content value as a number inside [min, max], or null when it is left out
 * (null or ''), not a number or out of range.
 *
 * @param {number|string|null|undefined} value The stored value.
 * @param {Array<number>} range The lowest and highest allowed number.
 * @return {number|null}
 */
function numberInRange(value, [min, max]) {
	const number = value === null || value === '' ? NaN : Number(value)
	return number >= min && number <= max ? number : null
}

export default {
	name: 'TitleWidget',

	components: { CnHeaderWidget },

	inject: {
		/**
		 * The open dashboard and the reader's relation to it:
		 * `{dashboard, source, isDefault, permissionLevel}`, or a ref to it.
		 */
		dashboardTitleContext: { from: 'dashboardTitleContext', default: null },
	},

	props: {
		/** Persisted content: `{subline, greeting, showDate, showWeek}`. */
		content: OBJECT_PROP,
		/** The placement, for its height. */
		placement: OBJECT_PROP,
		/**
		 * The moment the greeting and the dates are written for; the time
		 * the widget mounts when left out.
		 */
		now: {
			type: Date,
			default: null,
		},
	},

	emits: ['loaded'],

	/** @spec openspec/changes/archive/2026-11-29-title-widget-holds-more/specs/dashboard-title-widget/spec.md#requirement-every-route-renders-the-title-widget-the-same-req-ttl-007 */
	data() {
		// summaryValues: the counts of `content.summary`, by name; null until all are read.
		// themeEmblem: the house style's emblem address for `content.emblem: true`, '' while unread or when it has none.
		return {
			dockClass: TITLE_WIDGET_DOCK_CLASS,
			summaryValues: null,
			themeEmblem: '',
		}
	},

	computed: {
		/**
		 * The inline inset of the text and figures (`content.inlineInset`, px,
		 * 0 to 64); the stylesheet's 8px when left out. And the vertical offset
		 * of the centred block (`content.blockOffset`, px, -32 to 32); none when
		 * left out. And the space between the title and its line
		 * (`content.textGap`, px, 0 to 48); the stylesheet's when left out.
		 *
		 * @return {object}
		 * @spec openspec/changes/archive/2026-12-04-kvk-team-lead-rhythm/specs/dashboard-title-widget/spec.md
		 * @spec openspec/changes/archive/2026-12-04-kvk-registratie-greeting-figures/specs/dashboard-title-widget/spec.md
		 * @spec openspec/changes/archive/2026-12-05-title-text-gap/specs/dashboard-title-widget/spec.md
		 */
		insetStyle() {
			const style = {}
			const inset = numberInRange(this.content?.inlineInset, [0, 64])
			if (inset !== null) {
				style['--lp-title-inline-padding'] = `${inset}px`
			}
			// content.blockOffset: moves the centred text and figures up (negative) or down by padding the other end twice the offset.
			const offset = numberInRange(this.content?.blockOffset, [-32, 32])
			if (offset) {
				const side = offset < 0 ? 'end' : 'start'
				style[`--lp-title-block-${side}-padding`] =
					`${Math.abs(offset) * 2}px`
			}
			// content.textGap: the space between the title and its line (REQ-TTL-018), px 0 to 48.
			const textGap = this.content?.textGap
			const gap =
				typeof textGap === 'boolean' ? null : numberInRange(textGap, [0, 48])
			if (gap !== null) {
				style['--lp-title-text-gap'] = `${gap}px`
			}
			if (this.figureNoteSize !== null) {
				style['--lp-title-figure-note-size'] = `${this.figureNoteSize}px`
			}
			return style
		},

		/**
		 * The emblem beside the title: the image `content.emblem` names, the
		 * house style's emblem for `true`, or null (none asked, the house style
		 * has none, or the title is one line).
		 *
		 * @return {string|null}
		 * @spec openspec/changes/archive/2026-12-05-demo-seed-brand-tiles/specs/demo-data-showcases/spec.md
		 */
		emblem() {
			const value = this.content?.emblem
			if (this.oneLine) {
				return null
			}
			if (value === true) {
				return this.themeEmblem !== '' ? this.themeEmblem : null
			}
			return typeof value === 'string' && value.trim() !== '' ? value : null
		},

		/**
		 * How far the ground drawn for this title ends before its grid cell
		 * does (`content.cellEndTrim`, px, 0 to 64), so a band can be shorter
		 * than a whole number of grid rows; null when left out.
		 *
		 * @return {number|null}
		 * @spec openspec/changes/archive/2026-12-04-title-cell-end-trim/specs/dashboard-title-widget/spec.md
		 */
		cellEndTrim() {
			const raw = this.content?.cellEndTrim
			const trim = Number(raw)
			if (
				raw === null
				|| raw === undefined
				|| raw === ''
				|| !Number.isFinite(trim)
				|| trim <= 0
				|| trim > 64
			) {
				return null
			}
			return trim
		},

		/**
		 * @return {object} The dashboard context, unwrapped from a ref.
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-route-renders-the-title-widget-the-same-req-ttl-007
		 */
		context() {
			const provided = this.dashboardTitleContext
			const value =
				provided && typeof provided === 'object' && 'value' in provided
					? provided.value
					: provided
			return value ?? {}
		},

		/**
		 * @return {string} The dashboard's name.
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-dashboard-title-is-a-widget-req-ttl-001
		 */
		name() {
			return String(this.context.dashboard?.name ?? '').trim()
		},

		/**
		 * @return {boolean} Whether the widget is one row high: the title only.
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-title-widget-moves-and-resizes-like-any-widget-req-ttl-004
		 */
		/**
		 * Whether the greeting is the heading (`content.heading: 'greeting'`).
		 *
		 * @return {boolean}
		 */
		greetingAsHeading() {
			return titleContent(this.content).heading === 'greeting'
		},

		/**
		 * The greeting heading and its date line, or null when the heading is the name.
		 *
		 * @return {{heading: string, dateLine: string}|null}
		 */
		greetingParts() {
			if (!this.greetingAsHeading) {
				return null
			}
			return greetingHeading(this.content, {
				displayName: readerDisplayName(),
				now: this.now ?? new Date(),
				locale: readerLocale(),
			})
		},

		/**
		 * The heading: the dashboard's name, or the greeting.
		 *
		 * @return {string}
		 */
		heading() {
			return this.greetingParts ? this.greetingParts.heading : this.name
		},

		/**
		 * The date above a greeting heading; '' otherwise and on one line.
		 *
		 * @return {string}
		 */
		dateLine() {
			return this.greetingParts && !this.oneLine
				? this.greetingParts.dateLine
				: ''
		},

		/**
		 * The figures beside the title (`content.figures`, the header widget's
		 * figure shape), [] without them.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-12-04-title-widget-figures/specs/dashboard-title-widget/spec.md
		 */
		figures() {
			return Array.isArray(this.content?.figures)
				? this.content.figures.filter(
						(figure) => figure && typeof figure === 'object',
					)
				: []
		},

		/**
		 * The header widget content that draws only the figures.
		 *
		 * @return {object}
		 */
		figuresContent() {
			return {
				plain: true,
				greeting: false,
				showDate: false,
				title: '',
				figures: this.figures,
			}
		},

		/**
		 * Whether the figures move onto a row under the text when both do not
		 * fit side by side (`content.figuresWrap`, board kvk/LpStart).
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-12-04-title-figures-wrap/specs/dashboard-title-widget/spec.md
		 */
		figuresWrap() {
			return (
				this.content?.figuresWrap === true
				&& this.figures.length > 0
				&& !this.oneLine
				&& !this.figuresBelow
			)
		},

		/**
		 * Whether the figures always form a row of their own under the text,
		 * at its left, also when both would fit side by side
		 * (`content.figuresBelow`, board kvk/LpTeamLead). The page's controls
		 * stay at the top right.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-12-04-title-figures-below/specs/dashboard-title-widget/spec.md
		 */
		figuresBelow() {
			return (
				this.content?.figuresBelow === true
				&& this.figures.length > 0
				&& !this.oneLine
			)
		},

		/**
		 * Whether each figure's caption and note stay on one line
		 * (`content.figureLinesOneLine`, board kvk/LpTeamLead), so a tile is as
		 * wide as its longest line instead of wrapping at its minimum width.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-12-04-kvk-team-lead-band-news/specs/dashboard-title-widget/spec.md
		 */
		figureLinesOneLine() {
			return (
				this.content?.figureLinesOneLine === true && this.figures.length > 0
			)
		},

		/**
		 * The font size of each figure's note line (`content.figureNoteSize`,
		 * px, 8 to 24), so the note can be smaller than the caption (board
		 * kvk/LpTeamLead: 12px under a 13px caption); null when left out, and
		 * the note keeps the library's size.
		 *
		 * @return {number|null}
		 * @spec openspec/changes/archive/2026-12-04-title-figure-note-size/specs/dashboard-title-widget/spec.md
		 */
		figureNoteSize() {
			const raw = this.content?.figureNoteSize
			const size = Number(raw)
			if (
				raw === null
				|| raw === undefined
				|| raw === ''
				|| typeof raw === 'boolean'
				|| !Number.isFinite(size)
				|| size < 8
				|| size > 24
				|| this.figures.length === 0
			) {
				return null
			}
			return size
		},

		/**
		 * Whether the page's controls (More, the status line, the period)
		 * show at the title's top right. `content.showControls: false` hides
		 * them on this page (board kvk/LpStart draws none in its band); left
		 * out, they show as before.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-12-04-title-controls-hidden/specs/dashboard-title-widget/spec.md
		 */
		showControls() {
			return this.content?.showControls !== false
		},

		oneLine() {
			return Number(this.placement?.gridHeight ?? 2) <= 1
		},

		/**
		 * @return {string} The kind chip in description mode: personal (and
		 *   whether it opens first), the group, or shared; '' otherwise.
		 * @spec openspec/changes/archive/2026-11-29-title-widget-holds-more/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 * @spec openspec/changes/archive/2026-12-05-title-kind-text/specs/dashboard-title-widget/spec.md
		 */
		kindLabel() {
			const content = titleContent(this.content)
			if (this.oneLine || content.subline !== 'description') {
				return ''
			}
			// A configured chip text wins over the computed kind (REQ-TTL-017).
			if (content.kindText) {
				return content.kindText.trim()
			}
			return dashboardKindText(
				this.context.dashboard,
				this.context.source ?? 'user',
				this.context.isDefault === true,
			)
		},

		/**
		 * @return {object} The chip's icon.
		 * @spec openspec/changes/archive/2026-11-29-title-widget-holds-more/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		kindIcon() {
			if (this.context.source === 'shared') {
				return ShareVariant
			}
			return this.context.source === 'group'
				? AccountGroupOutline
				: AccountOutline
		},

		/**
		 * @return {string} The line under the title, '' for none.
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		subline() {
			if (this.oneLine) {
				return ''
			}
			const content = titleContent(this.content)
			const now = this.now ?? new Date()
			if (content.subline === 'greeting') {
				// A greeting heading already greets; the line would repeat it.
				if (content.heading === 'greeting') {
					return ''
				}
				return greetingLine(content, {
					displayName: readerDisplayName(),
					now,
					locale: readerLocale(),
				})
			}
			if (content.subline === 'description') {
				return descriptionLine(this.context, now, readerLocale(), false)
			}
			return ''
		},

		/**
		 * @return {string} The summary sentence with its live counts, '' until
		 *   every count is read or on one line.
		 * @spec openspec/changes/archive/2026-12-04-title-widget-summary/specs/dashboard-title-widget/spec.md#requirement-req-ttl-010-the-title-widget-can-say-a-sentence-with-live-counts
		 */
		summary() {
			if (this.oneLine) {
				return ''
			}
			return summaryText(
				this.content?.summary,
				this.summaryValues,
				readerLocale(),
			)
		},
	},

	watch: {
		cellEndTrim() {
			this.applyCellEndTrim()
		},

		'content.summary': {
			handler() {
				this.loadSummary()
			},

			deep: true,
		},
	},

	mounted() {
		if (
			this.content?.emblem === true
			&& typeof window.getComputedStyle === 'function'
		) {
			const value = window
				.getComputedStyle(this.$el)
				.getPropertyValue('--nldesign-emblem-url')
				.trim()
			this.themeEmblem =
				value.match(/^url\(\s*(['"]?)(.+?)\1\s*\)$/)?.[2] ?? ''
		}
		this.$emit('loaded')
		this.loadSummary()
		this.applyCellEndTrim()
	},

	beforeUnmount() {
		this.trimmedItem?.style.removeProperty('--lp-cell-end-trim')
	},

	methods: {
		/**
		 * @return {HTMLElement|null} The grid item that holds this title, if any.
		 */
		gridItem() {
			return this.$el?.closest?.('.grid-stack-item') ?? null
		},

		/**
		 * Write `content.cellEndTrim` on the grid item as `--lp-cell-end-trim`,
		 * where a theme drawing a ground under the title reads it; remove it
		 * when the option is left out.
		 *
		 * @spec openspec/changes/archive/2026-12-04-title-cell-end-trim/specs/dashboard-title-widget/spec.md
		 */
		applyCellEndTrim() {
			const item = this.gridItem()
			if (!item) {
				return
			}
			if (this.cellEndTrim === null) {
				item.style.removeProperty('--lp-cell-end-trim')
				this.trimmedItem = null
			} else {
				item.style.setProperty('--lp-cell-end-trim', `${this.cellEndTrim}px`)
				// Kept outside data: the element is only needed to undo the write on unmount.
				this.trimmedItem = item
			}
		},

		/**
		 * Read every count the summary names; a count that does not answer
		 * leaves the sentence out.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-04-title-widget-summary/specs/dashboard-title-widget/spec.md#requirement-req-ttl-010-the-title-widget-can-say-a-sentence-with-live-counts
		 */
		async loadSummary() {
			const asked = this.content?.summary
			const counts = summaryCounts(asked)
			this.summaryValues = null
			if (counts.length === 0) {
				return
			}
			let uid = ''
			try {
				uid = getCurrentUser()?.uid || ''
			} catch {
				uid = ''
			}
			const values = await Promise.all(
				counts.map((c) => resolveTileCount(countSource(c), uid)),
			)
			if (this.content?.summary !== asked) {
				return
			}
			this.summaryValues = Object.fromEntries(
				counts.map((c, i) => [c.name, values[i]]),
			)
		},
	},
}
</script>

<style scoped>
/* Board LpTitleWidget: the title and its line, centred in the cell, each on
   one line with an ellipsis; the page's controls at the right. */
.lp-title-widget {
	display: flex;
	align-items: center;
	gap: 12px 24px;
	height: 100%;
	min-width: 0;
	padding: var(--lp-title-block-start-padding, 0)
		var(--lp-title-inline-padding, 8px) var(--lp-title-block-end-padding, 0);
	box-sizing: border-box;
}

/* The emblem beside the title (board LpToday): 52px high, 16px before the
   text (the row's 24px gap less 8px). */
.lp-title-widget__emblem {
	flex: none;
	align-self: center;
	height: var(--lp-title-emblem-size, 52px);
	width: auto;
	margin-inline-end: -8px;
}

.lp-title-widget__text {
	display: flex;
	flex: 1 1 auto;
	flex-direction: column;
	justify-content: center;
	gap: var(--lp-title-text-gap, 4px);
	min-width: 0;
}

/* The header widget writes width and height 100% inline on its root, hence
   !important: the figures take their own size, or a wrapped row would be the
   cell's height and push the greeting above the cell. */
.lp-title-widget .lp-title-widget__figures {
	flex: none;
	align-self: flex-end;
	width: auto !important;
	height: auto !important;
	min-height: 0;
}

/* Only the tiles: the header widget's text column is empty here (the title
   widget draws the text) but would still take 320px before them. Its display
   is inline too. */
.lp-title-widget .lp-title-widget__figures :deep(.cn-header-widget__content) {
	display: none !important;
}

/* content.figureLinesOneLine: a tile's caption and note do not wrap; the tile
   takes the width of its longest line. The library's tile is an inline-size
   container (its number follows container queries), and size containment
   keeps its content out of its own width: it stayed at the minimum and cut
   "werkdagen doorlooptijd" off. The header figures fix their number size
   (--cn-header-figure-value-size), so these tiles need no container.
   @spec openspec/changes/archive/2026-12-04-kvk-team-lead-band-news/specs/dashboard-title-widget/spec.md */
.lp-title-widget--figure-lines-one-line
	.lp-title-widget__figures
	:deep(.cn-kpi-card__caption-line) {
	white-space: nowrap;
}

.lp-title-widget--figure-lines-one-line
	.lp-title-widget__figures
	:deep(.cn-kpi-card) {
	container-type: normal;
}

/* content.figureNoteSize: the note line under a figure's caption at its own
   size; the caption keeps the library's.
   @spec openspec/changes/archive/2026-12-04-title-figure-note-size/specs/dashboard-title-widget/spec.md */
.lp-title-widget--figure-note-size
	.lp-title-widget__figures
	:deep(.cn-stat-widget__note) {
	font-size: var(--lp-title-figure-note-size);
}

/* content.figuresWrap: the figures wrap onto a row of their own under the
   text, at its left, when the two do not fit side by side. */
.lp-title-widget--figures-wrap {
	flex-wrap: wrap;
	align-content: center;
	align-items: flex-end;
	gap: var(--lp-title-figures-wrap-gap, 20px);
}

.lp-title-widget--figures-wrap .lp-title-widget__text {
	flex: 0 1 auto;
}

.lp-title-widget.lp-title-widget--figures-wrap .lp-title-widget__figures {
	align-self: auto;
}

/* content.figuresBelow: the text, then the figures on a row of their own
   under it at its left; the page's controls in a column at the top right. */
.lp-title-widget--figures-below {
	display: grid;
	grid-template-columns: minmax(0, 1fr) auto;
	grid-template-rows: auto auto;
	align-content: center;
	align-items: start;
	gap: var(--lp-title-figures-below-gap, 20px) 24px;
}

.lp-title-widget--figures-below .lp-title-widget__text {
	grid-column: 1;
	grid-row: 1;
}

.lp-title-widget.lp-title-widget--figures-below .lp-title-widget__figures {
	grid-column: 1;
	grid-row: 2;
	justify-self: start;
	align-self: auto;
}

.lp-title-widget--figures-below .lp-title-widget__actions {
	grid-column: 2;
	grid-row: 1 / span 2;
	align-self: start;
}

.lp-title-widget__actions {
	flex: none;
	display: flex;
	align-items: center;
}

.lp-title-widget__actions:empty,
.lp-title-widget__actions.lp-title-widget__actions--hidden {
	display: none;
}

/* content.showControls false with figures below: no controls column. */
.lp-title-widget--figures-below.lp-title-widget--no-controls {
	grid-template-columns: minmax(0, 1fr);
}

.lp-title-widget__title {
	margin: 0;
	font-size: 28px;
	font-weight: 700;
	line-height: 1.15;
	color: var(--color-main-text);
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

/* The greeting as the heading (a role start page, board kvk/Dashboard): the
   date line above a 40px greeting. A token set colours it. */
.lp-title-widget--greeting-heading .lp-title-widget__text {
	gap: var(--lp-title-text-gap, 6px);
}

.lp-title-widget--greeting-heading .lp-title-widget__title {
	font-size: var(--lp-title-greeting-size, 40px);
	font-weight: var(--lp-title-greeting-weight, 700);
	line-height: 1.2;
	color: var(--lp-title-greeting-color, var(--color-main-text));
}

.lp-title-widget__date {
	margin: 0;
	font-size: 15px;
	line-height: 1.2;
	color: var(--color-text-maxcontrast);
}

/* overflow: hidden as the first-paint shell's line (.lp-fp__tw > *): the text then counts
   as the same paint, not a larger one, so first useful content stays the shell's (REQ-FPS-007). */
.lp-title-widget__subline {
	display: flex;
	align-items: center;
	gap: 10px;
	min-width: 0;
	margin: 0;
	overflow: hidden;
	font-size: 15px;
	line-height: 1.2;
	color: var(--color-text-maxcontrast);
}

/* REQ-TTL-010: the sentence with live counts under the heading (board kvk/Dashboard). */
.lp-title-widget__summary {
	margin: 0;
	font-size: var(--lp-title-summary-size, 16px);
	font-weight: 300;
	/* A placement may tighten the sentence (styleConfig.cssVars passes only --cn-* names); the default is unchanged. */
	line-height: var(--cn-title-summary-line-height, 1.4);
	color: var(--color-main-text);
}

.lp-title-widget__line {
	min-width: 0;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

/* The kind of dashboard as a chip, as the page header drew it (REQ-DPD-001). */
.lp-title-widget__kind {
	flex: none;
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 2px 12px 2px 8px;
	border-radius: var(--border-radius-pill, 14px);
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 14px;
	font-weight: 600;
	white-space: nowrap;
}

/* On one column the title is 24px and its line may wrap (LpMobile). */
@media (max-width: 640px) {
	.lp-title-widget__title {
		font-size: 24px;
		line-height: 1.2;
	}

	.lp-title-widget__subline {
		flex-wrap: wrap;
		font-size: 14px;
		line-height: 1.4;
	}

	.lp-title-widget__line {
		white-space: normal;
	}
}
</style>
