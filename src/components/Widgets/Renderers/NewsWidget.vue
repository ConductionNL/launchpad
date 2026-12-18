<!--
  - SPDX-FileCopyrightText: 2026 LaunchPad Contributors
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="news-widget" :class="layoutClass">
		<div
			v-if="failedCount > 0"
			class="news-widget__badge"
			:title="failedTooltip">
			{{ failedBadgeLabel }}
		</div>

		<template v-if="!loading">
			<BlockedSiteNotice
				v-for="feed in blocked"
				:key="feed.host + feed.reason"
				class="news-widget__blocked"
				:reason="feed.reason"
				:url="feed.host"
				:iconSize="20"
				purpose="fetch" />
		</template>

		<div v-if="loading" class="news-widget__state news-widget__state--loading">
			<CnWidgetPlaceholder shape="rows" :count="3" />
			<span class="hidden-visually">{{
				t('launchpad', 'Loading news…')
			}}</span>
		</div>

		<div
			v-else-if="hasError"
			class="news-widget__state news-widget__state--error">
			{{ t('launchpad', 'Unable to load news. Please try again later.') }}
		</div>

		<CnWidgetEmptyState
			v-else-if="items.length === 0 && blocked.length === 0"
			class="news-widget__empty"
			:icon="rssIcon"
			:name="emptyState.name"
			:description="emptyState.description"
			data-testid="news-widget-empty" />

		<template v-else>
			<WidgetRowFilter v-model="rowFilter" />
			<div
				v-if="layout === 'carousel' && shownItems.length > 1"
				class="news-widget__carousel-nav">
				<NcButton
					variant="tertiary"
					:aria-label="t('launchpad', 'Previous item')"
					:disabled="carouselIndex === 0"
					@click="showSlide(carouselIndex - 1)">
					<template #icon>
						<ChevronLeft :size="20" />
					</template>
				</NcButton>
				<NcButton
					variant="tertiary"
					:aria-label="t('launchpad', 'Next item')"
					:disabled="carouselIndex >= shownItems.length - 1"
					@click="showSlide(carouselIndex + 1)">
					<template #icon>
						<ChevronRight :size="20" />
					</template>
				</NcButton>
			</div>
			<ul ref="list" class="news-widget__list">
				<li
					v-for="item in shownItems"
					:key="item.guid"
					class="news-widget__item">
					<a
						v-if="safeLink(item)"
						:href="safeLink(item)"
						target="_blank"
						rel="noopener noreferrer"
						class="news-widget__item-link"
						@click="onItemClick($event, item)">
						<img
							v-if="showThumbnails && item.thumbnailUrl"
							class="news-widget__thumb"
							:src="item.thumbnailUrl"
							alt="" />
						<div class="news-widget__body">
							<h4 class="news-widget__title">{{ item.title }}</h4>
							<!-- Feed summaries carry inline markup REQ-NEWS-005
							     deliberately preserves. This is third-party RSS,
							     so it is sanitised twice: server-side on fetch
							     by NewsWidgetService::sanitiseSummaryHtml(), and
							     again through DOMPurify in formattedSummary()
							     after truncation. -->
							<!-- eslint-disable vue/no-v-html -->
							<p
								v-if="showSummary && item.summary"
								class="news-widget__summary"
								v-html="formattedSummary(item)" />
							<!-- eslint-enable vue/no-v-html -->
							<div class="news-widget__meta">
								<span class="news-widget__source">{{
									item.sourceTitle
								}}</span>
								<span class="news-widget__date">{{
									formatDate(item.pubDate)
								}}</span>
							</div>
						</div>
					</a>
					<div
						v-else
						class="news-widget__item-link news-widget__item-link--inert">
						<!-- Decorative: the headline beside it carries the meaning,
						     and this card is inert, so there is no link for the
						     image to name. aria-hidden states that explicitly
						     rather than leaving alt="" to imply it. -->
						<img
							v-if="showThumbnails && item.thumbnailUrl"
							class="news-widget__thumb"
							:src="item.thumbnailUrl"
							alt=""
							aria-hidden="true" />
						<div class="news-widget__body">
							<h4 class="news-widget__title">
								{{ item.title }}
							</h4>
							<!-- Feed summaries carry inline markup REQ-NEWS-005
							     deliberately preserves. This is third-party RSS,
							     so it is sanitised twice: server-side on fetch
							     by NewsWidgetService::sanitiseSummaryHtml(), and
							     again through DOMPurify in formattedSummary()
							     after truncation. -->
							<!-- eslint-disable vue/no-v-html -->
							<p
								v-if="showSummary && item.summary"
								class="news-widget__summary"
								v-html="formattedSummary(item)" />
							<!-- eslint-enable vue/no-v-html -->
							<div class="news-widget__meta">
								<span class="news-widget__source">{{
									item.sourceTitle
								}}</span>
								<span class="news-widget__date">{{
									formatDate(item.pubDate)
								}}</span>
							</div>
						</div>
					</div>
				</li>
			</ul>
		</template>
	</div>
</template>

<script>
import { CnWidgetEmptyState, CnWidgetPlaceholder } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import DOMPurify from 'dompurify'
import { markRaw } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import ChevronLeft from 'vue-material-design-icons/ChevronLeft.vue'
import ChevronRight from 'vue-material-design-icons/ChevronRight.vue'
import RssIcon from 'vue-material-design-icons/Rss.vue'
import BlockedSiteNotice from '../BlockedSiteNotice.vue'
import WidgetRowFilter from '../WidgetRowFilter.vue'
import {
	NULLABLE_OBJECT_PROP,
	OBJECT_PROP,
} from '../../../constants/propDefinitions.js'
import { filterRows } from '../../../utils/rowFilter.js'

const ALLOWED_LAYOUTS = ['list', 'grid', 'carousel']
const DEFAULT_LAYOUT = 'list'
const DEFAULT_LIMIT = 10

/**
 * Mirror of `NewsWidgetService::ALLOWED_SUMMARY_TAGS` (REQ-NEWS-005). The
 * server is the primary sanitiser; this list re-applies the same allow-list
 * client-side after the summary is truncated for display.
 */
const ALLOWED_SUMMARY_TAGS = ['p', 'a', 'strong', 'em', 'br', 'ul', 'ol', 'li']

/** Attributes permitted on the surviving summary tags. */
const ALLOWED_SUMMARY_ATTR = ['href', 'rel', 'target']

/**
 * Discard everything past `state.remaining` characters of visible text,
 * walking the subtree in document order and trimming in place. Element
 * boundaries are respected, so the result is always well-formed markup.
 *
 * @param {Node} node Subtree root to trim in place.
 * @param {{remaining: number}} state Character budget, decremented as text is kept.
 * @return {void}
 */
function trimToBudget(node, state) {
	for (const child of Array.from(node.childNodes)) {
		if (state.remaining <= 0) {
			child.remove()
			continue
		}
		if (child.nodeType === 3) {
			const text = child.textContent ?? ''
			if (text.length > state.remaining) {
				child.textContent = text.slice(0, state.remaining)
				state.remaining = 0
			} else {
				state.remaining -= text.length
			}
			continue
		}
		trimToBudget(child, state)
	}
}

/**
 * Truncate a server-sanitised summary to a budget of VISIBLE characters and
 * re-sanitise the result before it reaches `v-html`.
 *
 * Slicing the HTML string by raw offset (the previous behaviour) cuts
 * through tags and attributes: `<a href="…" rel="noopener noreferrer">`
 * truncated mid-attribute still parses as an anchor but loses the `rel`
 * hardening REQ-NEWS-005 forces, and leaves unbalanced tags that bleed
 * formatting into the rest of the widget. Budgeting on text nodes keeps the
 * markup well-formed, and REQ-NEWS-005 explicitly allows the `rel`
 * guarantee to be enforced "during sanitisation or template rendering" —
 * so it is re-asserted here after trimming.
 *
 * @param {string} html Server-sanitised summary HTML.
 * @param {number} maxChars Visible-character budget.
 * @return {string} Truncated, re-sanitised summary HTML.
 */
function truncateSummaryHtml(html, maxChars) {
	const doc = new DOMParser().parseFromString(`<body>${html}</body>`, 'text/html')
	const body = doc.body

	if ((body.textContent ?? '').length > maxChars) {
		trimToBudget(body, { remaining: maxChars })
		body.append(doc.createTextNode('…'))
	}

	for (const anchor of body.querySelectorAll('a')) {
		anchor.setAttribute('rel', 'noopener noreferrer')
	}

	return DOMPurify.sanitize(body.innerHTML, {
		ALLOWED_TAGS: ALLOWED_SUMMARY_TAGS,
		ALLOWED_ATTR: ALLOWED_SUMMARY_ATTR,
		ALLOW_DATA_ATTR: false,
		ALLOW_ARIA_ATTR: false,
	})
}

/**
 * NewsWidget — renders merged RSS/Atom feed items returned by
 * `GET /api/widgets/news/{placementId}/items`. Three layout modes are
 * supported (list, grid, carousel) — switched purely via a CSS class
 * on the wrapper. The backend response shape is:
 *
 *   {
 *     items: [{guid, title, summary, link, pubDate, sourceUrl, sourceTitle, thumbnailUrl}],
 *     feedsFailed: <int>,
 *     failedUrls: [<string>, …]
 *   }
 *
 * REQ-NEWS-008/010: a single feed failure does NOT break the widget;
 * successful sources still render and the failure count surfaces in
 * a top-right badge with a tooltip listing the failed URLs.
 *
 * REQ-NEWS-011: item links open in a new tab with `noopener,noreferrer`.
 * The `<a>` tag carries the rel attributes natively so middle-click /
 * cmd-click also stay safe; the JavaScript handler is a defence-in-depth
 * `window.open` for environments that intercept anchor clicks.
 */
export default {
	name: 'NewsWidget',

	components: {
		CnWidgetEmptyState,
		CnWidgetPlaceholder,
		BlockedSiteNotice,
		ChevronLeft,
		ChevronRight,
		NcButton,
		WidgetRowFilter,
	},

	props: {
		/**
		 * The widget is a miniature in Add widget (REQ-WDG-048): it draws
		 * `content.sampleItems` and fetches no feed.
		 */
		preview: { type: Boolean, default: false },

		/** Persisted widget content blob (placement.styleConfig.content). */
		content: OBJECT_PROP,

		/** Placement entity carrying the id we hit the API with. */
		placement: NULLABLE_OBJECT_PROP,
	},

	data() {
		return {
			// The empty state's icon, a component passed as a prop (#3761).
			rssIcon: markRaw(RssIcon),
			items: [],
			failedCount: 0,
			failedUrls: [],
			blocked: [],
			loading: false,
			hasError: false,
			// REQ-DWMS-008: the row filter is view state only. Never saved,
			// never shared, gone after a reload.
			rowFilter: '',
			// The item the carousel layout shows.
			carouselIndex: 0,
		}
	},

	computed: {
		/**
		 * The items the person's row filter keeps; the fetched items themselves
		 * and the widget's settings are never touched.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md#requirement-req-dwms-008-search-inside-a-widgets-results
		 */
		shownItems() {
			return filterRows(this.items, this.rowFilter, [
				'title',
				'summary',
				'sourceTitle',
			])
		},

		/** @spec openspec/specs/news-widget/spec.md */
		feedUrls() {
			const value = this.content && this.content.feedUrls
			return Array.isArray(value) ? value : []
		},

		/** @spec openspec/specs/news-widget/spec.md */
		layout() {
			const value = this.content && this.content.layout
			if (
				typeof value !== 'string'
				|| ALLOWED_LAYOUTS.includes(value) === false
			) {
				return DEFAULT_LAYOUT
			}
			return value
		},

		/** @spec openspec/specs/news-widget/spec.md */
		layoutClass() {
			return `news-widget--${this.layout}`
		},

		/** @spec openspec/specs/news-widget/spec.md */
		itemLimit() {
			const value = this.content && this.content.itemLimit
			if (typeof value !== 'number' || value < 1 || value > 50) {
				return DEFAULT_LIMIT
			}
			return value
		},

		/** @spec openspec/specs/news-widget/spec.md */
		showThumbnails() {
			const value = this.content && this.content.showThumbnails
			return value === undefined ? true : value === true
		},

		/** @spec openspec/specs/news-widget/spec.md */
		showSummary() {
			const value = this.content && this.content.showSummary
			return value === undefined ? true : value === true
		},

		/** @spec openspec/specs/news-widget/spec.md */
		summaryMaxChars() {
			const value = this.content && this.content.summaryMaxChars
			if (typeof value !== 'number' || value < 0) {
				return 200
			}
			return value
		},

		/** @spec openspec/specs/news-widget/spec.md */
		dateFormat() {
			const value = this.content && this.content.dateFormat
			return value === 'absolute' ? 'absolute' : 'relative'
		},

		/** @spec openspec/specs/news-widget/spec.md */
		placementId() {
			return this.placement && this.placement.id ? this.placement.id : null
		},

		/**
		 * What the empty widget says, by why it is empty (#3758): no feeds
		 * set, every feed failed, or the feeds have no items.
		 *
		 * @return {{name: string, description: string}}
		 * @spec openspec/specs/news-widget/spec.md
		 */
		emptyState() {
			if (this.feedUrls.length === 0) {
				return {
					name: t('launchpad', 'No news yet.'),
					description: t(
						'launchpad',
						'Try adding feeds in the widget settings.',
					),
				}
			}
			if (this.failedCount >= this.feedUrls.length) {
				return {
					name: t(
						'launchpad',
						'Unable to load news. Please try again later.',
					),

					description: this.failedBadgeLabel,
				}
			}
			return {
				name: t('launchpad', 'No news articles right now.'),
				description: '',
			}
		},

		/** @spec openspec/specs/news-widget/spec.md */
		failedBadgeLabel() {
			const allFailed =
				this.items.length === 0
				&& this.feedUrls.length > 0
				&& this.failedCount >= this.feedUrls.length
			if (allFailed && this.failedCount > 1) {
				return t('launchpad', 'All {count} feeds failed').replace(
					'{count}',
					String(this.failedCount),
				)
			}
			if (this.failedCount === 1) {
				return t('launchpad', '1 feed failed')
			}
			return t('launchpad', '{count} feeds failed').replace(
				'{count}',
				String(this.failedCount),
			)
		},

		/** @spec openspec/specs/news-widget/spec.md */
		failedTooltip() {
			if (this.failedUrls.length === 0) {
				return ''
			}
			return t('launchpad', 'Failed: {urls}').replace(
				'{urls}',
				this.failedUrls.join(', '),
			)
		},
	},

	watch: {
		placementId: {
			immediate: true,
			/**
			 * Load feed items whenever this renderer is bound to a
			 * different placement.
			 *
			 * @param {number|string|null} newId The new placement id.
			 * @spec openspec/specs/news-widget/spec.md
			 */
			handler(newId) {
				if (newId !== null && newId !== undefined && !this.preview) {
					this.loadItems()
				}
			},
		},
	},

	/**
	 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-a-widgets-miniature-is-the-widget-itself-scaled-down-req-wdg-048
	 */
	created() {
		if (this.preview) {
			// REQ-WDG-048: a miniature draws its sample headlines.
			this.items = Array.isArray(this.content?.sampleItems)
				? this.content.sampleItems
				: []
		}
	},

	methods: {
		/**
		 * The item's link when it is an http(s) URL; null otherwise, so a
		 * `javascript:`, `data:` or other scheme renders as an inert card.
		 *
		 * @param {object} item News item.
		 * @return {string|null} The link to bind, or null.
		 * @spec openspec/specs/news-widget/spec.md
		 */
		safeLink(item) {
			const link =
				item && typeof item.link === 'string' ? item.link.trim() : ''
			return /^https?:\/\//i.test(link) ? link : null
		},

		/**
		 * Scroll the carousel to one item.
		 *
		 * @param {number} index The item to show.
		 * @return {void}
		 * @spec openspec/specs/news-widget/spec.md
		 */
		showSlide(index) {
			const last = this.shownItems.length - 1
			this.carouselIndex = Math.max(0, Math.min(last, index))
			const list = this.$refs.list
			const slide = list && list.children[this.carouselIndex]
			if (slide) {
				list.scrollTo({
					left: slide.offsetLeft - list.offsetLeft,
					behavior: 'smooth',
				})
			}
		},

		/** @spec openspec/specs/news-widget/spec.md */
		async loadItems() {
			if (this.placementId === null) {
				return
			}

			this.loading = true
			this.hasError = false

			try {
				const url = generateUrl(
					'/apps/launchpad/api/widgets/news/{placementId}/items',
					{
						placementId: this.placementId,
					},
				)
				const response = await axios.get(url, {
					params: { limit: this.itemLimit },
				})
				const data = response && response.data ? response.data : {}
				this.items = Array.isArray(data.items) ? data.items : []
				this.carouselIndex = 0
				this.failedCount =
					typeof data.feedsFailed === 'number' ? data.feedsFailed : 0
				this.failedUrls = Array.isArray(data.failedUrls)
					? data.failedUrls
					: []
				this.blocked = Array.isArray(data.blocked) ? data.blocked : []
			} catch {
				this.hasError = true
				this.items = []
			} finally {
				this.loading = false
			}
		},

		/**
		 * Defence-in-depth click handler. The native `<a target="_blank"
		 * rel="noopener noreferrer">` already opens safely; this handler
		 * exists so unit tests can assert the expected `window.open`
		 * contract without relying on jsdom's anchor-click behaviour.
		 *
		 * @param {Event}  event MouseEvent
		 * @param {object} item  the rendered news item
		 * @spec openspec/specs/news-widget/spec.md
		 */
		onItemClick(event, item) {
			const link = this.safeLink(item)
			if (link === null) {
				return
			}
			// Keep the native anchor behaviour; the `window.open` below is
			// only needed when consumers preventDefault() the anchor.
			if (event && event.defaultPrevented) {
				window.open(link, '_blank', 'noopener,noreferrer')
			}
		},

		/**
		 * Truncate the (already server-sanitised) summary HTML to the
		 * placement's `summaryMaxChars` budget, counting visible characters
		 * rather than raw markup bytes, and re-sanitise before render.
		 * See `truncateSummaryHtml` for why byte-slicing was unsafe.
		 *
		 * @param {object} item News item as returned by the items endpoint.
		 * @return {string} Truncated, re-sanitised summary HTML.
		 * @spec openspec/specs/news-widget/spec.md
		 */
		formattedSummary(item) {
			const raw = typeof item.summary === 'string' ? item.summary : ''
			if (raw === '') {
				return ''
			}
			return truncateSummaryHtml(raw, this.summaryMaxChars)
		},

		/**
		 * Format ISO 8601 publication dates per the placement's
		 * `dateFormat` setting. `relative` produces "2 hours ago" style;
		 * `absolute` produces a locale-aware date+time string. Invalid
		 * input falls back to the empty string so the meta line stays
		 * visually intact.
		 *
		 * @param {string} pubDate ISO 8601 date string
		 * @return {string} formatted date label
		 * @spec openspec/specs/news-widget/spec.md
		 */
		formatDate(pubDate) {
			if (typeof pubDate !== 'string' || pubDate === '') {
				return ''
			}
			const ts = Date.parse(pubDate)
			if (Number.isNaN(ts)) {
				return ''
			}
			if (this.dateFormat === 'absolute') {
				return new Date(ts).toISOString().slice(0, 16).replace('T', ' ')
			}
			const diffSeconds = Math.max(0, Math.floor((Date.now() - ts) / 1000))
			if (diffSeconds < 60) {
				return t('launchpad', 'just now')
			}
			const diffMinutes = Math.floor(diffSeconds / 60)
			if (diffMinutes < 60) {
				return diffMinutes === 1
					? t('launchpad', '1 minute ago')
					: t('launchpad', '{n} minutes ago').replace(
							'{n}',
							String(diffMinutes),
						)
			}
			const diffHours = Math.floor(diffMinutes / 60)
			if (diffHours < 24) {
				return diffHours === 1
					? t('launchpad', '1 hour ago')
					: t('launchpad', '{n} hours ago').replace(
							'{n}',
							String(diffHours),
						)
			}
			const diffDays = Math.floor(diffHours / 24)
			return diffDays === 1
				? t('launchpad', '1 day ago')
				: t('launchpad', '{n} days ago').replace('{n}', String(diffDays))
		},
	},
}
</script>

<style scoped>
.news-widget {
	position: relative;
	width: 100%;
	height: 100%;
	overflow: hidden;
	display: flex;
	flex-direction: column;
}

.news-widget__badge {
	position: absolute;
	top: 6px;
	right: 6px;
	padding: 2px 8px;
	font-size: 11px;
	background: var(--color-warning, #ffcc00);
	color: var(--color-main-text, #000);
	border-radius: 12px;
	z-index: 2;
}

.news-widget__empty {
	flex: 1;
}

.news-widget__state {
	flex: 1;
	display: flex;
	flex-direction: column;
	gap: 8px;
	align-items: center;
	justify-content: center;
	padding: 16px;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
	text-align: center;
}

.news-widget__list {
	list-style: none;
	margin: 0;
	padding: 0;
	overflow: auto;
	flex: 1;
}

.news-widget--list .news-widget__list {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.news-widget--grid .news-widget__list {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
	gap: 12px;
}

.news-widget--carousel .news-widget__list {
	display: flex;
	flex-direction: row;
	gap: 12px;
	overflow: hidden;
	scroll-snap-type: x mandatory;
}

.news-widget--carousel .news-widget__item {
	flex: 0 0 100%;
	scroll-snap-align: start;
}

.news-widget__carousel-nav {
	display: flex;
	justify-content: flex-end;
	gap: 4px;
}

.news-widget--grid .news-widget__item-link {
	border: 1px solid var(--color-border);
	box-shadow: 0 1px 3px var(--color-box-shadow);
	background-color: var(--color-main-background);
}

.news-widget__item-link {
	display: flex;
	gap: 8px;
	padding: 8px;
	color: inherit;
	text-decoration: none;
	border-radius: var(--border-radius, 4px);
	transition: background-color 0.15s ease;
}

.news-widget__item-link:hover {
	background-color: var(--color-background-hover);
}

.news-widget__item-link--inert {
	cursor: default;
}

.news-widget--grid .news-widget__item-link,
.news-widget--carousel .news-widget__item-link {
	flex-direction: column;
}

.news-widget__thumb {
	width: 64px;
	height: 64px;
	object-fit: cover;
	border-radius: var(--border-radius, 4px);
	flex-shrink: 0;
}

.news-widget--grid .news-widget__thumb,
.news-widget--carousel .news-widget__thumb {
	width: 100%;
	height: 96px;
}

.news-widget__body {
	flex: 1;
	min-width: 0;
}

.news-widget__title {
	margin: 0 0 4px 0;
	font-size: 14px;
	font-weight: 600;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.news-widget__summary {
	margin: 0 0 4px 0;
	font-size: 12px;
	color: var(--color-text-maxcontrast);
	overflow: hidden;
}

.news-widget__meta {
	display: flex;
	justify-content: space-between;
	gap: 8px;
	font-size: 11px;
	color: var(--color-text-maxcontrast);
}

/* WCAG 2.2 AA SC 2.3.3 (Animation from Interactions). Honour the OS-level
   "reduce motion" setting: the hover colour still changes, only the
   interpolation between the two colours is dropped. `0.01ms` rather than
   `0` keeps `transitionend` firing for any listener that depends on it. */
@media (prefers-reduced-motion: reduce) {
	.news-widget__item-link {
		transition-duration: 0.01ms;
	}
}
</style>
