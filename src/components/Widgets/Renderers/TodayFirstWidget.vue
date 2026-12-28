<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<section
		class="today-first"
		:class="{
			'today-first--card-light': lightCard,
			'today-first--hexwave': hexWave,
		}"
		:style="accentStyle"
		:aria-labelledby="headingId"
		data-testid="today-first-widget">
		<!-- The heartbeat hex grid behind the whole banner (board
		     conduction/LpTodayAnimated), behind the `hexWave` setting. -->
		<CnHexWaveBackground
			v-if="hexWave"
			:cell="34"
			:originX="hexWaveOrigin.x"
			:originY="hexWaveOrigin.y"
			:emblem="hexWaveEmblem"
			data-testid="today-first-hexwave" />
		<svg
			v-else-if="content?.mesh === true"
			class="today-first__mesh"
			aria-hidden="true"
			focusable="false"
			viewBox="0 0 720 300"
			preserveAspectRatio="xMaxYMin slice"
			data-testid="today-first-mesh">
			<path
				class="today-first__mesh-line"
				:d="meshPath"
				data-testid="today-first-mesh-grid" />
			<polygon
				class="today-first__mesh-solid"
				points="664.57,6 720,38 720,102 664.57,134 609.14,102 609.14,38" />
			<polygon
				class="today-first__mesh-solid today-first__mesh-solid--second"
				points="581.43,54 609.14,70 609.14,102 581.43,118 553.72,102 553.72,70" />
			<polygon
				class="today-first__mesh-solid today-first__mesh-solid--third"
				points="47.71,246 75.42,262 75.42,294 47.71,310 20,294 20,262" />
		</svg>
		<div class="today-first__intro">
			<p
				v-if="dateLine !== ''"
				class="today-first__date"
				data-testid="today-first-date">
				{{ dateLine }}
			</p>
			<h2
				:id="headingId"
				class="today-first__greeting"
				data-testid="today-first-greeting">
				{{ greeting }}
			</h2>
			<p
				v-if="summary !== ''"
				class="today-first__summary"
				data-testid="today-first-summary">
				{{ summary }}
			</p>
			<div v-if="actions.length > 0" class="today-first__actions">
				<a
					v-for="action in actions"
					:key="action.href + action.label"
					:href="action.url"
					class="today-first__action"
					:class="`today-first__action--${action.variant}`"
					:data-testid="`today-first-action-${action.variant}`">
					{{ action.label }}
				</a>
			</div>
		</div>

		<div class="today-first__card" data-testid="today-first-card">
			<h3 class="today-first__card-title">
				{{ firstTitle }}
			</h3>
			<div
				v-if="state === 'loading'"
				class="today-first__state"
				data-testid="today-first-loading">
				<CnWidgetPlaceholder shape="rows" :count="limit" />
				<span class="today-first__sr">{{
					t('launchpad', 'Checking your apps…')
				}}</span>
			</div>
			<p
				v-else-if="state === 'error'"
				class="today-first__state"
				role="alert"
				data-testid="today-first-error">
				{{
					t(
						'launchpad',
						'This list could not be loaded. Reload the page to try again.',
					)
				}}
			</p>
			<p
				v-else-if="state === 'clear'"
				class="today-first__state"
				data-testid="today-first-clear">
				{{ t('launchpad', 'Nothing needs you first today.') }}
			</p>
			<ol v-else class="today-first__list" data-testid="today-first-list">
				<li
					v-for="(item, index) in visibleItems"
					:key="item.key"
					class="today-first__item"
					:class="`today-first__item--${severityOf(item)}`"
					:style="{ '--today-first-index': index }"
					:data-testid="`today-first-item-${index}`">
					<a class="today-first__row" :href="item.href">
						<span class="today-first__mark" aria-hidden="true">{{
							index + 1
						}}</span>
						<span class="today-first__title" :title="item.title">
							<span class="today-first__sr">{{
								severityLabel(item)
							}}</span>
							{{ item.title }}
						</span>
						<span
							v-if="metaOf(item) !== ''"
							class="today-first__meta"
							data-testid="today-first-meta"
							>{{ metaOf(item) }}</span
						>
					</a>
				</li>
			</ol>
		</div>
		<!-- The page's More menu docks here (headerActionsDock.js), at the
		     hero's top right on its ground, as board conduction/LpToday draws;
		     floating, it hung over the hero's edge and the card's corner. -->
		<div
			:class="dockClass"
			class="today-first__controls"
			data-testid="today-first-controls" />
	</section>
</template>

<script>
import { CnHexWaveBackground, CnWidgetPlaceholder } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl, imagePath } from '@nextcloud/router'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import {
	expandToRecords,
	loadAttentionFeed,
	orderByWhen,
	orderFirst,
	whenDate,
} from '../../../services/attentionFeed.js'
import { resolveTileCount } from '../../../services/tileCount.js'
import { subscribeToSources } from '../../../services/widgetSubscriptions.js'
import { HERO_DOCK_CLASS } from '../../../utils/headerActionsDock.js'
import { logger } from '../../../utils/logger.js'
import { meshHexPath } from '../../../utils/meshHexes.js'
import { readerDateLocale } from '../../../utils/readerDateLocale.js'
import {
	countSource,
	summaryCounts,
	summaryText,
} from '../../../utils/titleSummary.js'
import { greetingHeading } from '../../../utils/titleWidget.js'

const DEFAULT_LIMIT = 3
const MAX_LIMIT = 5
const VARIANTS = ['primary', 'secondary']
const SEVERITIES = ['error', 'warning', 'info']

/**
 * The reader's display name and uid, empty when unknown.
 *
 * @return {{displayName: string, uid: string}}
 */
function reader() {
	try {
		const user = getCurrentUser()
		return {
			displayName: String(user?.displayName ?? ''),
			uid: String(user?.uid ?? ''),
		}
	} catch {
		return { displayName: '', uid: '' }
	}
}

/**
 * The reader's locale, undefined when unknown.
 *
 * @return {string|undefined}
 */
function readerLocale() {
	try {
		return readerDateLocale() || undefined
	} catch {
		return undefined
	}
}

/**
 * The actions a content names: at most one primary and one secondary, each a
 * label and a path on this Nextcloud.
 *
 * @param {unknown} raw The `content.actions` value.
 * @return {Array<{label: string, href: string, url: string, variant: string}>}
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-003-the-hero-carries-at-most-two-actions
 */
export function heroActions(raw) {
	const seen = new Set()
	return (Array.isArray(raw) ? raw : [])
		.filter(
			(action) =>
				action
				&& typeof action === 'object'
				&& typeof action.label === 'string'
				&& action.label.trim() !== ''
				&& typeof action.href === 'string'
				&& /^\/(?!\/)/.test(action.href),
		)
		.map((action) => ({
			label: action.label.trim(),
			href: action.href,
			url: action.href.startsWith('/index.php/')
				? action.href
				: generateUrl(action.href),
			variant: VARIANTS.includes(action.variant)
				? action.variant
				: 'secondary',
		}))
		.filter((action) => {
			if (seen.has(action.variant)) {
				return false
			}
			seen.add(action.variant)
			return true
		})
		.sort((a, b) => VARIANTS.indexOf(a.variant) - VARIANTS.indexOf(b.variant))
}

/**
 * TodayFirstWidget: the `today-first` widget, the hero a start page opens
 * with. The date, a greeting with the reader's first name, one sentence of
 * live counts, up to two actions, and a card with the first things of today
 * (at most five, three by default), each numbered and marked by severity.
 *
 * The page's h1 stays the title widget (REQ-TTL-002), so the greeting is an
 * h2 and the card's title an h3.
 *
 * Nothing in it names an app or an organisation: the counts are the title
 * widget's summary counts (a register query or a Nextcloud dashboard widget),
 * the card's rows are attention sources (`content.sources`, a register or the
 * reader's calendar), and the look comes from the theme's tokens.
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
 */
// A stamp at midnight, in UTC or with any offset, is a date without a time: a
// CalDAV due date served as `2026-12-27T00:00:00+00:00` would show as 01:00, and
// one served as `2026-12-27T00:00:00+01:00` as 12:00 AM.
const DATE_ONLY_STAMP = /T00:00(:00(\.0+)?)?(Z|[+-]\d{2}:?\d{2})?$/

export default {
	name: 'TodayFirstWidget',

	components: { CnHexWaveBackground, CnWidgetPlaceholder },

	props: {
		/** The widget is a miniature in Add widget: it draws its sample content and sends no request. */
		preview: { type: Boolean, default: false },
		/** The placement, whose id a calendar source reads its events through. */
		placement: { type: Object, default: null },
		/**
		 * Persisted content: `{showDate, dateLineWeek, summary, actions, firstTitle,
		 * limit, sources, appSources, order, whenField, internalCalendars, mesh, card,
		 * hexWave, hexWaveEmblem}`. `hexWave: true` draws the animated hex grid instead of the mesh.
		 */
		content: OBJECT_PROP,
		/** The moment the greeting and the date are written for; now when left out. */
		now: { type: Date, default: null },
	},

	data() {
		return {
			loading: true,
			loadFailed: false,
			items: [],
			summaryValues: null,
			dockClass: HERO_DOCK_CLASS,
			narrow: false,
		}
	},

	computed: {
		/**
		 * The id that ties the section to its greeting.
		 *
		 * @return {string}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		headingId() {
			return `today-first-${this.placement?.id ?? 'preview'}`
		},

		/**
		 * The mesh grid as one path: full hexagons only, thinning out towards the
		 * start edge by leaving hexagons out (seeded, so it never changes).
		 *
		 * @return {string}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-006-the-hero-moves-a-little-and-never-under-reduced-motion
		 */
		meshPath() {
			return meshHexPath({ width: 720, height: 300 })
		},

		/**
		 * Whether the card is drawn light: on the main background, with hex numbers.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-007-the-hero-keeps-its-own-text-colour-and-can-draw-a-light-card
		 */
		/**
		 * The primary action's own colour, from `content.accent` (a #rrggbb
		 * hex): a house style whose primary action is not the ground's
		 * opposite, such as orange on cobalt. The label turns white on it.
		 *
		 * @return {object} Custom properties for the hero, or none.
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		accentStyle() {
			const accent = this.content?.accent
			if (typeof accent !== 'string' || !/^#[0-9a-fA-F]{6}$/.test(accent)) {
				return {}
			}
			return {
				'--today-first-action': accent,
				'--today-first-action-text': '#ffffff',
				// The ground's own text colour: white on a dark ground, dark on the
				// light primary of the dark theme, where white fails contrast.
				'--today-first-ghost-text': 'var(--today-first-text)',
			}
		},

		/**
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		lightCard() {
			return this.content?.card === 'light'
		},

		/**
		 * Whether the banner draws the heartbeat hex grid (setting `hexWave`).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/today-first-widget/spec.md
		 */
		hexWave() {
			return this.content?.hexWave === true
		},

		/**
		 * The grid's origin cell, leading the greeting as the board draws it:
		 * at the left, mid-height; above the greeting on a narrow screen.
		 *
		 * @return {{x: string, y: string}}
		 * @spec openspec/specs/today-first-widget/spec.md#requirement-the-welcome-banner-may-draw-the-heartbeat-hex-grid
		 */
		hexWaveOrigin() {
			return this.narrow ? { x: '50px', y: '54px' } : { x: '62px', y: '50%' }
		},

		/**
		 * The image in the origin cell: an app image (`/apps/<app>/img/<file>`, resolved to the app's
		 * web root), another root-relative path or an https address, else none.
		 *
		 * @return {string}
		 * @spec openspec/specs/today-first-widget/spec.md#requirement-the-welcome-banner-may-draw-the-heartbeat-hex-grid
		 */
		hexWaveEmblem() {
			const emblem = String(this.content?.hexWaveEmblem ?? '').trim()
			// An app image resolves through the app's real web root (custom_apps, apps-extra).
			const appImage = emblem.match(/^\/apps\/([a-z0-9_]+)\/img\/([\w./-]+)$/)
			if (appImage && !appImage[2].includes('..')) {
				return imagePath(appImage[1], appImage[2])
			}
			return /^(\/(?!\/)|https:\/\/)/.test(emblem) ? emblem : ''
		},

		/**
		 * The greeting and the date line, written by the title widget's helper.
		 *
		 * @return {{heading: string, dateLine: string}}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-001-the-hero-greets-the-reader-by-first-name
		 */
		greetingParts() {
			const content = {
				showDate: this.content?.showDate !== false,
				dateLineWeek: this.content?.dateLineWeek === true,
			}
			return greetingHeading(content, {
				displayName: reader().displayName,
				now: this.now ?? new Date(),
				locale: readerLocale(),
			})
		},

		/**
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		greeting() {
			return this.greetingParts.heading
		},

		/**
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		dateLine() {
			return this.greetingParts.dateLine
		},

		/**
		 * The summary sentence; '' until every count is read, or when one does not answer.
		 *
		 * @return {string}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-002-one-sentence-of-live-counts
		 */
		summary() {
			if (this.preview) {
				return String(this.content?.sampleSummary ?? '')
			}
			return summaryText(
				this.content?.summary,
				this.summaryValues,
				readerLocale(),
			)
		},

		/**
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		actions() {
			return heroActions(this.content?.actions)
		},

		/**
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		firstTitle() {
			const title = this.content?.firstTitle
			return typeof title === 'string' && title.trim() !== ''
				? title
				: t('launchpad', 'First today')
		},

		/**
		 * How many rows the card shows: the content's limit, 1 to 5, 3 by default.
		 *
		 * @return {number}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		limit() {
			const asked = Number(this.content?.limit)
			return Number.isInteger(asked) && asked >= 1
				? Math.min(asked, MAX_LIMIT)
				: DEFAULT_LIMIT
		},

		/**
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		visibleItems() {
			return this.items.slice(0, this.limit)
		},

		/**
		 * The card's state: `loading`, `error`, `items` or `clear`.
		 *
		 * @return {string}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-004-the-card-lists-the-first-things-of-today
		 */
		state() {
			if (this.loading) {
				return 'loading'
			}
			if (this.loadFailed) {
				return 'error'
			}
			return this.items.length > 0 ? 'items' : 'clear'
		},
	},

	watch: {
		'content.summary': function () {
			this.loadSummary()
		},
	},

	/**
	 * Load the summary counts and the first things, or the sample in a preview.
	 *
	 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-004-the-card-lists-the-first-things-of-today
	 */
	async created() {
		if (this.preview) {
			Object.assign(this.$data, {
				loading: false,
				items: this.content?.sampleData?.items ?? [],
			})
			return
		}
		this.followSources()
		await Promise.all([this.loadSummary(), this.loadItems()])
	},

	/**
	 * Follow the narrow layout, where the origin cell moves above the greeting.
	 *
	 * @spec openspec/specs/today-first-widget/spec.md#requirement-the-welcome-banner-may-draw-the-heartbeat-hex-grid
	 */
	mounted() {
		if (
			typeof window !== 'undefined'
			&& typeof window.matchMedia === 'function'
		) {
			this.narrowQuery = window.matchMedia('(max-width: 720px)')
			this.narrow = this.narrowQuery.matches
			this.onNarrow = (event) => {
				this.narrow = event.matches
			}
			this.narrowQuery.addEventListener?.('change', this.onNarrow)
		}
	},

	/**
	 * Stop following the narrow layout and the sources the card shows.
	 *
	 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-a-widget-reads-again-when-a-source-it-shows-changes
	 */
	beforeUnmount() {
		this.narrowQuery?.removeEventListener?.('change', this.onNarrow)
		this.stopFollowing?.()
		this.stopFollowing = null
	},

	methods: {
		t,

		/**
		 * Read the counts and rows again when a source the card shows changes
		 * elsewhere on the board: a task ticked in a list leaves the rows and
		 * the sentence recounts, without a page reload.
		 *
		 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-a-widget-reads-again-when-a-source-it-shows-changes
		 */
		followSources() {
			this.stopFollowing = subscribeToSources(
				() => [
					...summaryCounts(this.content?.summary).filter(
						(count) => count.type !== 'nc-widget',
					),
					...(Array.isArray(this.content?.sources)
						? this.content.sources.map((s) => s?.source ?? s)
						: []),
					...(this.readSources ?? []),
				],
				() => Promise.all([this.loadSummary(), this.loadItems(true)]),
			)
		},

		/**
		 * Read every count the summary names.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-002-one-sentence-of-live-counts
		 */
		async loadSummary() {
			const asked = this.content?.summary
			const counts = summaryCounts(asked)
			this.summaryValues = null
			if (counts.length === 0) {
				return
			}
			const { uid } = reader()
			const values = await Promise.all(
				counts.map((count) => resolveTileCount(countSource(count), uid)),
			)
			if (this.content?.summary !== asked) {
				return
			}
			this.summaryValues = Object.fromEntries(
				counts.map((count, i) => [count.name, values[i]]),
			)
		},

		/**
		 * Read the card's rows: one per record of each source, earliest first
		 * when `order` is `when`, else as the sources rank them.
		 *
		 * @param {boolean} [quiet] Keep the rows shown while reading (a reread after a change).
		 * @return {Promise<void>}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-004-the-card-lists-the-first-things-of-today
		 */
		async loadItems(quiet = false) {
			// A reread after a change keeps the rows on screen until the
			// new ones arrive, so the card does not flash its loading state.
			this.loading = !quiet
			this.loadFailed = false
			try {
				const feed = await loadAttentionFeed({
					perSource: this.limit,
					sources: this.content?.sources,
					placementId: this.placement?.id,
					appSources: this.content?.appSources === true,
				})
				this.readSources = feed.read ?? []
				const items = expandToRecords(feed.items, () =>
					t('launchpad', 'Open'),
				)
				if (this.content?.order === 'first') {
					this.items = orderFirst(items, this.now ?? new Date())
				} else {
					this.items =
						this.content?.order === 'when'
							? orderByWhen(items, this.content?.whenField)
							: items
				}
			} catch (error) {
				logger.error('Failed to load the first things of today:', error)
				this.loadFailed = true
			} finally {
				this.loading = false
			}
		},

		/**
		 * The severity a row is marked with; `info` for an unknown one.
		 *
		 * @param {object} item The row.
		 * @return {string}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		severityOf(item) {
			return SEVERITIES.includes(item?.severity) ? item.severity : 'info'
		},

		/**
		 * The words for a row's severity, for assistive technology.
		 *
		 * @param {object} item The row.
		 * @return {string}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
		 */
		severityLabel(item) {
			const labels = {
				error: t('launchpad', 'Urgent:'),
				warning: t('launchpad', 'Soon:'),
				info: t('launchpad', 'For today:'),
			}
			return labels[this.severityOf(item)]
		},

		/**
		 * What stands at the right of a row: the time when its date falls
		 * today and has one, else its per-record line (a reference, say).
		 *
		 * @param {object} item The row.
		 * @return {string}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-004-the-card-lists-the-first-things-of-today
		 */
		metaOf(item) {
			const date = whenDate(item, this.content?.whenField)
			const now = this.now ?? new Date()
			const field = item?.whenField || this.content?.whenField
			const raw = String(item?.record?.[field] ?? '')
			if (
				date
				&& date.toDateString() === now.toDateString()
				&& raw.includes('T')
				&& !DATE_ONLY_STAMP.test(raw)
			) {
				return date.toLocaleTimeString(readerLocale(), {
					hour: '2-digit',
					minute: '2-digit',
				})
			}
			return item?.record ? String(item.reason ?? '') : ''
		},
	},
}
</script>

<style scoped>
/* The hero on the theme's primary ground: the greeting at the left, the card
   of first things at the right. Every colour is a theme token, so each house
   style draws it in its own colours; the custom properties let a theme set
   the card and the primary action apart. */
.today-first {
	--today-first-ground: var(--color-primary-element);
	--today-first-text: var(--color-primary-element-text);
	--today-first-card: var(--color-primary-element-hover);
	--today-first-row: var(--color-primary-element);
	--today-first-action: var(--color-main-background);
	--today-first-action-text: var(--color-primary-element);
	--today-first-mesh-line: var(--today-first-card);
	--today-first-mesh-solid: var(--today-first-card);
	/* Digits on the red and orange severity hexes. Nextcloud's
	   --color-error-text and --color-warning-text are text colours for the
	   page ground (dark red, dark brown), not for text on those colours, so
	   they painted the digit dark on its hex. The board draws white. */
	--today-first-severity-text: #ffffff;
	position: relative;
	overflow: hidden;
	display: grid;
	/* Board conduction/TodayFirst (.cn-tf): the intro 1.3 parts, the card 1
	   part and at least 360px wide. */
	grid-template-columns: minmax(0, 1.3fr) minmax(360px, 1fr);
	/* One row, held to the banner's height: a compact header (Ruben, 21 Dec;
	   cloud Vandaag is 4 grid rows, 218px at 1728 wide). Its content never
	   grows the row past the cell, so nothing is cut off at the bottom edge;
	   a longer list scrolls inside the card instead. */
	grid-template-rows: minmax(0, 1fr);
	gap: 24px;
	align-items: center;
	height: 100%;
	box-sizing: border-box;
	padding: 20px 28px;
	border-radius: var(--border-radius-container-large, 12px);
	background: var(--today-first-ground);
	color: var(--today-first-text);
}

/* With the hex grid the greeting makes room for the origin cell that leads
   it (board conduction/LpTodayAnimated): 84px at the left, 76px above it on a
   narrow screen. The grid lies under the content in the banner's own stacking
   context; the card stays a white surface on top. */
.today-first--hexwave {
	isolation: isolate;
	/* The heartbeat fades out with the distance from the emblem (design-system
	   #1559/#1562): unitless px, inherited by CnHexWaveBackground's grid; a
	   nextcloud-vue without the fade ignores it. */
	--cn-hex-wave-fade-radius: 900;
}

.today-first--hexwave .today-first__intro {
	position: relative;
	padding-inline-start: 84px;
}

@media (max-width: 720px) {
	.today-first--hexwave {
		--cn-hex-wave-fade-radius: 480;
	}

	.today-first--hexwave .today-first__intro {
		padding-inline-start: 0;
		padding-top: 76px;
	}
}

/* The mesh: hex outlines that stay still and three solid hexes that drift
   out of step (REQ-TFW-006). Decoration only, under the content. */
.today-first__mesh {
	position: absolute;
	top: 0;
	inset-inline-end: 0;
	width: min(720px, 100%);
	height: 100%;
	pointer-events: none;
}

.today-first__mesh-line {
	fill: none;
	animation: today-first-parallax calc(var(--lp-motion-ambient, 9s) * 2)
		ease-in-out infinite alternate;
	stroke: var(--today-first-mesh-line);
	stroke-width: 1.5;
}

.today-first__mesh-solid {
	fill: var(--today-first-mesh-solid);
	transform-box: fill-box;
	transform-origin: center;
	animation: today-first-drift var(--lp-motion-ambient, 9s) ease-in-out infinite;
}

.today-first__mesh-solid--second {
	animation-delay: calc(var(--lp-motion-ambient, 9s) / -3);
}

.today-first__mesh-solid--third {
	animation-delay: calc(var(--lp-motion-ambient, 9s) / -1.5);
}

/* The outlines sway a few px, slower than the solid hexes: calm, but alive. */
@keyframes today-first-parallax {
	from {
		transform: translateX(0);
	}

	to {
		transform: translateX(calc(-1 * var(--lp-motion-ambient-rise, 6px)));
	}
}

@keyframes today-first-drift {
	0%,
	100% {
		opacity: 1;
		transform: translateY(0);
	}

	50% {
		opacity: var(--lp-motion-ambient-dim, 0.45);
		transform: translateY(calc(-1 * var(--lp-motion-ambient-rise, 6px)));
	}
}

.today-first__intro,
.today-first__card {
	position: relative;
}

/* Every text in the hero takes its colour from the hero's own properties
   (REQ-TFW-007). A theme's heading, paragraph or link rule often carries an
   id selector (`#app-content h2`, `#content a`) and would paint page ink on
   the hero's ground: the likely reason the greeting, date, summary, secondary
   action and row titles read dark or invisible on the conduction set (pixel
   round 1). `!important` is the only lever that
   outranks an id from a scoped class; it is limited to colour. */
.today-first__date,
.today-first__greeting,
.today-first__summary,
.today-first__action,
.today-first__card-title,
.today-first__row,
.today-first__state {
	color: var(--today-first-text) !important;
}

.today-first__date {
	display: flex;
	align-items: center;
	gap: 8px;
	font-family: var(--today-first-mono, ui-monospace, monospace);
	margin: 0 0 4px;
	font-size: 12px;
	font-weight: 600;
	letter-spacing: 0.08em;
	text-transform: uppercase;
}

.today-first__greeting {
	margin: 0;
	font-family: var(--today-first-display, Figtree, var(--font-face, sans-serif));
	font-size: 26px;
	font-weight: 700;
	line-height: 1.15;
	color: inherit;
}

.today-first__summary {
	margin: 4px 0 0;
	max-width: 60ch;
	font-size: 14px;
	line-height: 1.4;
}

/* The intro sits in the row, vertically centred, and never taller than it. */
.today-first__intro {
	align-self: center;
	min-height: 0;
}

.today-first__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin-top: 12px;
}

/* 36px buttons, inline on one line: the compact header. Still above the
   24px target size of WCAG 2.2 (2.5.8). */
.today-first__action {
	display: inline-flex;
	align-items: center;
	min-height: 36px;
	padding: 0 14px;
	border-radius: var(--border-radius-element, 6px);
	border: 1px solid var(--today-first-text);
	font-weight: 600;
	/* A theme's link rule underlines anchors by id; the actions are buttons. */
	text-decoration: none !important;
	color: var(--today-first-text);
}

.today-first__action--primary {
	background: var(--today-first-action) !important;
	border-color: var(--today-first-action);
	color: var(--today-first-action-text) !important;
	/* Cloud round 1: a theme's link rule (an id selector with !important)
	   still won `color`, painting the label in the link colour on the
	   accent: dark orange on orange. The fill colour is what the glyphs are
	   painted with and no theme rule sets it, so it pins the label. */
	-webkit-text-fill-color: var(--today-first-action-text);
}

/* The secondary action is a white ghost button on the hero's ground: a
   transparent fill, a white edge and its label in white. The label colour
   is set here, past the shared rule above, so a theme's link colour cannot
   leave the button empty-looking (pixel round 2). */
/* The fill is the hero's ground, not transparent: over the hex mesh a
   transparent button gave the contrast check no single background to measure
   the label against (axe color-contrast, light and dark). */
.today-first__action--secondary {
	background: var(--today-first-ground) !important;
	border-color: var(--today-first-ghost-text, var(--today-first-text));
	color: var(--today-first-ghost-text, var(--today-first-text)) !important;
	/* Not currentcolor: when a theme's rule wins `color`, currentcolor
	   follows it and the label took the ground's colour (cloud round 1). */
	-webkit-text-fill-color: var(--today-first-ghost-text, var(--today-first-text));
}

/* Pixel round 3: the label was there, but a theme's button or link rule
   painted the box white under a white label, so it read as an empty white
   box. The fill is held transparent past any id selector, as the colour is.
   On hover the board darkens the ground (TodayFirst: #1b3a75 on cobalt),
   the hero's card colour. */
.today-first__action--secondary:hover,
.today-first__action--secondary:focus-visible {
	background: var(--today-first-card) !important;
}

.today-first__action:focus-visible {
	outline: 2px solid var(--today-first-text);
	outline-offset: 2px;
}

.today-first__card {
	display: flex;
	flex-direction: column;
	align-self: center;
	box-sizing: border-box;
	max-height: 100%;
	min-height: 0;
	padding: 12px 16px;
	border-radius: var(--border-radius-container, 10px);
	background: var(--today-first-card);
}

.today-first__card-title {
	margin: 0 0 12px;
	font-size: 13px;
	font-weight: 600;
	letter-spacing: 0.08em;
	text-transform: uppercase;
	color: inherit;
}

.today-first__list {
	display: flex;
	flex-direction: column;
	gap: 6px;
	min-height: 0;
	margin: 0;
	padding: 0;
	overflow-y: auto;
	list-style: none;
}

.today-first__row {
	display: grid;
	grid-template-columns: 24px minmax(0, 1fr) auto;
	gap: 12px;
	align-items: center;
	min-height: 36px;
	padding: 4px 12px;
	box-sizing: border-box;
	border-radius: var(--border-radius-element, 6px);
	background: var(--today-first-row);
	color: inherit;
	text-decoration: none;
}

/* The rows enter once, one after the other; on hover only the number lifts. */
.today-first__item {
	animation: today-first-enter var(--lp-motion-enter, 320ms)
		var(--lp-motion-ease, cubic-bezier(0.2, 0, 0, 1)) backwards;
	animation-delay: calc(
		var(--today-first-index, 0) * var(--lp-motion-stagger-row, 70ms)
	);
}

@keyframes today-first-enter {
	from {
		opacity: 0;
		transform: translateY(var(--lp-motion-rise-row, 6px));
	}
}

.today-first__row:focus-visible {
	outline: 2px solid var(--today-first-text);
	outline-offset: 2px;
}

.today-first__mark {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 22px;
	height: 22px;
	border-radius: 50%;
	font-size: 12px;
	font-weight: 700;
	background: var(--color-main-background);
	color: var(--color-main-text);
	transition: transform var(--lp-motion-fast, 160ms)
		var(--lp-motion-ease, cubic-bezier(0.2, 0, 0, 1));
}

.today-first__row:hover .today-first__mark {
	transform: translateY(calc(-1 * var(--lp-motion-lift, 2px)));
}

.today-first__item--error .today-first__mark {
	background: var(--color-error);
	color: var(--today-first-severity-text);
}

.today-first__item--warning .today-first__mark {
	background: var(--color-warning);
	color: var(--today-first-severity-text);
}

/* One line per row, so three rows always fit the hero; the full title is the tooltip. */
.today-first__title {
	font-weight: 600;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.today-first__meta {
	max-width: 14em;
	overflow: hidden;
	font-size: 13px;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.today-first__state {
	margin: 0;
}
/* A pointy-top hex bullet before the date eyebrow (in the accent) and the
   light card's label (in the primary colour); solid, never rotated. */
.today-first__date::before,
.today-first--card-light .today-first__card-title::before {
	content: '';
	flex: none;
	width: 9px;
	height: 10px;
	clip-path: polygon(50% 0, 100% 25%, 100% 75%, 50% 100%, 0 75%, 0 25%);
	background: var(--today-first-action);
}

.today-first--card-light .today-first__card-title {
	display: flex;
	align-items: center;
	gap: 8px;
}

.today-first--card-light .today-first__card-title::before {
	background: var(--color-primary-element);
}

/* The light card (REQ-TFW-007): main background and text, no frame (board
   conduction/LpToday "Vandaag eerst": border 0, radius 10, 16px 20px in, the
   rows flush with the label), rows parted by a hairline, the number in a
   pointy-top hex in its severity colour, the per-record line in a monospace
   face. The hero's ground and intro stay as they are. */
.today-first--card-light .today-first__card {
	padding: 16px 20px 6px;
	border: 0;
	border-radius: var(--today-first-card-radius, 10px);
	background: var(--color-main-background);
}

.today-first--card-light .today-first__card-title,
.today-first--card-light .today-first__row,
.today-first--card-light .today-first__state {
	color: var(--color-main-text) !important;
}

/* The light card's label is an 11px mono eyebrow (board conduction/LpToday,
   "Vandaag eerst"). A theme's heading rule sets the heading face with
   `!important` on every h1-h6 (thematiq: --nldesign-component-heading-font-
   family), which drew this label in the body face; `!important` on the face
   is the only lever that outranks it from a scoped class. */
.today-first--card-light .today-first__card-title {
	font-family: var(--today-first-mono, ui-monospace, monospace) !important;
	font-size: 11px;
	font-weight: 500;
	line-height: 1.2;
	color: var(--today-first-label, var(--color-text-maxcontrast)) !important;
	margin-bottom: 10px;
}

/* The label's hex is 12px wide with an 8px gap, so the label starts 40px in
   (board: 20px padding + hex + gap). */
.today-first--card-light .today-first__card-title::before {
	width: 12px;
	height: 14px;
}

.today-first--card-light .today-first__row {
	grid-template-columns: 28px minmax(0, 1fr) auto;
	padding-inline: 0;
	background: transparent;
	border-bottom: 1px solid var(--color-border);
	border-radius: 0;
}

.today-first--card-light .today-first__item:last-child .today-first__row {
	border-bottom: 0;
}

.today-first--card-light .today-first__row:hover {
	background: var(--color-background-hover);
}

.today-first--card-light .today-first__mark {
	width: 28px;
	height: 32px;
	border-radius: 0;
	clip-path: polygon(50% 0, 100% 25%, 100% 75%, 50% 100%, 0 75%, 0 25%);
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
}

.today-first--card-light .today-first__item--error .today-first__mark {
	background: var(--color-error);
	color: var(--today-first-severity-text);
}

.today-first--card-light .today-first__item--warning .today-first__mark {
	background: var(--color-warning);
	color: var(--today-first-severity-text);
}

.today-first--card-light .today-first__meta {
	font-family: var(--today-first-mono, ui-monospace, monospace);
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.today-first__sr {
	position: absolute;
	width: 1px;
	height: 1px;
	overflow: hidden;
	clip-path: inset(50%);
	white-space: nowrap;
}

@media (max-width: 900px) {
	.today-first {
		grid-template-columns: minmax(0, 1fr);
		grid-template-rows: none;
		padding: 24px 16px;
		/* Stacked, the hero is as tall as its content (the grid cell follows). */
		height: auto;
		min-height: 100%;
	}

	.today-first__mesh {
		height: 120px;
	}
}

/* The page's More menu, docked at the hero's top right (board
   conduction/LpToday): on the hero's ground in its own text colour, above the
   mesh and clear of the card. The hero gains top room only while it holds it. */
.today-first__controls {
	position: absolute;
	top: 8px;
	inset-inline-end: 12px;
	z-index: 1;
	display: flex;
	align-items: center;
	gap: 8px;
	color: var(--today-first-text);
}

.today-first__controls:empty {
	display: none;
}

/* The docked menu (44px at 8px from the top) sits over the card's column
   only, so only the card moves below it; padding the whole banner 56px on
   top pushed the intro's buttons out of a 4-row header (cloud Vandaag). */
.today-first:has(.today-first__controls:not(:empty)) .today-first__card {
	align-self: end;
	max-height: calc(100% - 36px);
}

.today-first__controls :deep(.button-vue),
.today-first__controls :deep(.launchpad-status-slot) {
	color: var(--today-first-text) !important;
}

.today-first__controls :deep(.button-vue:not(:hover):not(:focus-visible)) {
	background-color: transparent !important;
}

.today-first__controls :deep(.button-vue:hover) {
	background-color: var(--today-first-card) !important;
}

@media (prefers-reduced-motion: reduce) {
	.today-first__mesh-solid,
	.today-first__mesh-line,
	.today-first__item {
		animation: none;
	}

	.today-first__mark {
		transition: none;
	}

	.today-first__row:hover .today-first__mark {
		transform: none;
	}
}
</style>
