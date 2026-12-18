<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="wiki-pages-widget" data-testid="wiki-pages-widget">
		<p
			v-if="
				(state === 'not-connected' || state === 'unavailable')
				&& !showsPagesWhenNotConnected
			"
			class="wiki-pages-widget__state"
			data-testid="wiki-pages-not-connected">
			{{
				state === 'not-connected'
					? t(
							'launchpad',
							'The wiki is not connected yet. Ask your administrator to connect XWiki.',
						)
					: t(
							'launchpad',
							'The wiki needs OpenRegister. Ask your administrator to enable it.',
						)
			}}
		</p>

		<template v-else>
			<!-- content.layout "compact": the board's search field, a magnifier
			     before a placeholder and a visually hidden label. -->
			<form
				v-if="compact"
				role="search"
				class="wiki-pages-widget__search"
				@submit.prevent>
				<label :for="searchId" class="wiki-pages-widget__search-label">
					{{ t('launchpad', 'Search the wiki') }}
				</label>
				<Magnify
					:size="16"
					class="wiki-pages-widget__search-icon"
					aria-hidden="true" />
				<input
					:id="searchId"
					:value="query"
					class="wiki-pages-widget__search-input"
					type="search"
					:placeholder="t('launchpad', 'Search the wiki')"
					data-testid="wiki-pages-search"
					@input="onQuery($event.target.value)" />
			</form>
			<NcTextField
				v-else
				:modelValue="query"
				:label="t('launchpad', 'Search the wiki')"
				type="search"
				:showTrailingButton="query !== ''"
				trailingButtonIcon="close"
				data-testid="wiki-pages-search"
				@update:modelValue="onQuery"
				@trailingButtonClick="onQuery('')" />

			<section
				v-for="section in sections"
				:key="section.key"
				class="wiki-pages-widget__section"
				:data-testid="`wiki-pages-${section.key}`">
				<h3 class="wiki-pages-widget__heading">
					{{ section.title }}
				</h3>
				<!-- content.layout "compact": favourites as starred links, the
				     other lists as one-line rows with the detail at the end. -->
				<template v-if="compact && !section.loading">
					<p
						v-if="section.pages.length === 0"
						class="wiki-pages-widget__empty">
						{{ section.emptyLabel }}
					</p>
					<ul
						v-else-if="section.key === 'favourites'"
						class="wiki-pages-widget__links"
						data-testid="wiki-pages-links">
						<li
							v-for="page in section.pages"
							:key="page.reference"
							class="wiki-pages-widget__link-row">
							<Star
								:size="14"
								class="wiki-pages-widget__star"
								aria-hidden="true" />
							<a
								v-if="page.url"
								:href="page.url"
								class="wiki-pages-widget__link"
								target="_blank"
								rel="noopener noreferrer"
								>{{ page.title }}</a
							>
							<span v-else class="wiki-pages-widget__link">{{
								page.title
							}}</span>
						</li>
					</ul>
					<ul
						v-else
						class="wiki-pages-widget__rows"
						data-testid="wiki-pages-rows">
						<li
							v-for="page in section.pages"
							:key="page.reference"
							class="wiki-pages-widget__row">
							<a
								v-if="page.url"
								:href="page.url"
								class="wiki-pages-widget__row-title"
								target="_blank"
								rel="noopener noreferrer"
								>{{ page.title }}</a
							>
							<span v-else class="wiki-pages-widget__row-title">{{
								page.title
							}}</span>
							<span
								v-if="page.space"
								class="wiki-pages-widget__row-meta"
								>{{ page.space }}</span
							>
						</li>
					</ul>
				</template>
				<CnStatusList
					v-else
					:items="items(section.pages)"
					:loading="section.loading"
					:emptyLabel="section.emptyLabel">
					<template #actions="{ item }">
						<NcButton
							variant="tertiary"
							:aria-label="favouriteLabel(item)"
							:pressed="isFavourite(item.id)"
							@click="toggleFavourite(item.id)">
							<template #icon>
								<Star v-if="isFavourite(item.id)" :size="18" />
								<StarOutline v-else :size="18" />
							</template>
						</NcButton>
					</template>
				</CnStatusList>
			</section>
		</template>
	</div>
</template>

<script>
import { CnStatusList } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcTextField } from '@nextcloud/vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import Star from 'vue-material-design-icons/Star.vue'
import StarOutline from 'vue-material-design-icons/StarOutline.vue'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import {
	readWikiFavourites,
	saveWikiFavourites,
	searchWikiPages,
} from '../../../services/wikiPages.js'
import { logger } from '../../../utils/logger.js'

/** How long the search waits after the last key before it asks the wiki. */
const SEARCH_DELAY_MS = 300

/**
 * WikiPagesWidget: the `wiki-pages` widget (board LpWorkspace "Wiki"). A
 * search field over the wiki, the person's favourite pages and the most
 * recent pages, each a link into the wiki. The pages come from
 * OpenRegister's XWiki integration, so the wiki's address and credentials
 * stay on the server; the favourites are the person's own.
 *
 * `content`: `{ space, limit, pagesWhenNotConnected }`. `space` keeps only
 * the pages of one wiki space ("Vergunningen"); `limit` is how many
 * favourites and recent pages show (default 3). `pagesWhenNotConnected`
 * (`{ favourites, recent }`, each a list of `{ title, url?, meta? }`) are
 * the pages a placement shows while no wiki is connected, instead of the
 * "not connected" line (an example set; unset keeps that line).
 * `layout: 'compact'` draws the favourites as starred links and the recent
 * pages and search results as one-line rows with the detail at the end;
 * unset keeps the status list with star buttons. `recentTitle` replaces
 * the "Recent" heading (a placement string, translated with the seed).
 * The compact layout also draws the search field compact: a magnifier
 * before the placeholder, the label visually hidden (REQ-WIKI-006).
 *
 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md
 */
export default {
	name: 'WikiPagesWidget',

	components: { CnStatusList, Magnify, NcButton, NcTextField, Star, StarOutline },

	props: {
		/**
		 * The widget is a miniature in Add widget (REQ-WDG-048): it draws
		 * its sample content and sends no request.
		 */
		preview: { type: Boolean, default: false },

		/** Persisted widget content: `{ space, limit }`. */
		content: OBJECT_PROP,

		/** The placement row; declared so it does not fall through as an attribute. */
		// eslint-disable-next-line vue/no-unused-properties
		placement: OBJECT_PROP,
	},

	data() {
		return {
			state: 'loading',
			recent: [],
			favourites: [],
			query: '',
			results: [],
			searchId: `wiki-pages-search-${Math.random().toString(36).slice(2, 10)}`,
			searching: false,
			searchTimer: null,
		}
	},

	computed: {
		/**
		 * The lists the widget shows: the search results while a search runs,
		 * else the favourites and the recent pages.
		 *
		 * @return {Array<{key: string, title: string, pages: Array<object>, loading: boolean, emptyLabel: string}>}
		 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-wiki-widget-shows-favourites-recent-pages-and-search-req-wiki-001
		 */
		sections() {
			if (this.query.trim() !== '') {
				return [
					{
						key: 'results',
						title: t('launchpad', 'Search results'),
						pages: this.results,
						loading: this.searching,
						emptyLabel: t('launchpad', 'No page matches your search'),
					},
				]
			}
			return [
				{
					key: 'favourites',
					title: t('launchpad', 'Favourites'),
					pages: this.shownFavourites,
					loading: false,
					emptyLabel: t('launchpad', 'Star a page to keep it here'),
				},
				{
					key: 'recent',
					title: this.recentTitle,
					pages: this.recent,
					loading: this.state === 'loading',
					emptyLabel: t('launchpad', 'No pages yet'),
				},
			]
		},

		/**
		 * @return {boolean} Whether the placement asks for the compact layout (`content.layout: 'compact'`).
		 * @spec openspec/changes/wiki-compact-layout/specs/wiki-widget/spec.md#requirement-a-placement-can-draw-the-wiki-lists-compact-req-wiki-005
		 */
		compact() {
			return this.content?.layout === 'compact'
		},

		/**
		 * @return {string} The recent pages' heading: the placement's `content.recentTitle`, else "Recent".
		 * @spec openspec/changes/wiki-compact-layout/specs/wiki-widget/spec.md#requirement-a-placement-can-draw-the-wiki-lists-compact-req-wiki-005
		 */
		recentTitle() {
			const title = this.content?.recentTitle
			return typeof title === 'string' && title.trim() !== ''
				? title.trim()
				: t('launchpad', 'Recent')
		},

		/**
		 * @return {number} How many favourites and recent pages show.
		 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-a-team-wiki-shows-one-space-req-wiki-003
		 */
		limit() {
			const limit = Number(this.content?.limit)
			return Number.isInteger(limit) && limit > 0 ? Math.min(limit, 20) : 3
		},

		/**
		 * @return {string} The one space to show, '' for every space.
		 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-a-team-wiki-shows-one-space-req-wiki-003
		 */
		space() {
			return String(this.content?.space || '').trim()
		},

		/**
		 * @return {Array<object>} The favourites in this widget's space, at most `limit`.
		 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-a-person-keeps-favourite-pages-req-wiki-002
		 */
		shownFavourites() {
			const favourites = this.showsPagesWhenNotConnected
				? this.favourites
				: this.inSpace(this.favourites)
			return favourites.slice(0, this.limit)
		},

		/**
		 * The placement's pages for while no wiki is connected, as wiki
		 * pages; null when it sets none.
		 *
		 * @return {{favourites: Array<object>, recent: Array<object>}|null}
		 * @spec openspec/changes/wiki-pages-when-not-connected/specs/wiki-widget/spec.md#requirement-a-placement-can-show-pages-while-no-wiki-is-connected-req-wiki-004
		 */
		pagesWhenNotConnected() {
			const set = this.content?.pagesWhenNotConnected
			if (!set || typeof set !== 'object') {
				return null
			}
			const pages = (list, kind) =>
				(Array.isArray(list) ? list : [])
					.filter(
						(page) =>
							page
							&& typeof page.title === 'string'
							&& page.title.trim() !== '',
					)
					.slice(0, this.limit)
					.map((page, index) => ({
						reference: `${kind}-${index}`,
						title: page.title,
						url:
							typeof page.url === 'string' && page.url !== ''
								? page.url
								: undefined,
						space: typeof page.meta === 'string' ? page.meta : '',
					}))
			const favourites = pages(set.favourites, 'favourite')
			const recent = pages(set.recent, 'recent')
			return favourites.length === 0 && recent.length === 0
				? null
				: { favourites, recent }
		},

		/**
		 * @return {boolean} Whether the placement's pages stand in for a wiki that is not connected.
		 * @spec openspec/changes/wiki-pages-when-not-connected/specs/wiki-widget/spec.md#requirement-a-placement-can-show-pages-while-no-wiki-is-connected-req-wiki-004
		 */
		showsPagesWhenNotConnected() {
			return (
				this.state === 'not-connected' && this.pagesWhenNotConnected !== null
			)
		},
	},

	/**
	 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-wiki-widget-shows-favourites-recent-pages-and-search-req-wiki-001
	 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-a-widgets-miniature-is-the-widget-itself-scaled-down-req-wdg-048
	 */
	async created() {
		if (this.preview) {
			return
		}
		const [recent, favourites] = await Promise.all([
			searchWikiPages('', this.space ? 50 : this.limit),
			readWikiFavourites(),
		])
		this.state = recent.state
		if (this.showsPagesWhenNotConnected) {
			this.favourites = this.pagesWhenNotConnected.favourites
			this.recent = this.pagesWhenNotConnected.recent
			return
		}
		this.favourites = favourites
		this.recent = this.inSpace(recent.pages).slice(0, this.limit)
	},

	beforeUnmount() {
		clearTimeout(this.searchTimer)
	},

	methods: {
		t,

		/**
		 * The pages of this widget's space; every page without one.
		 *
		 * @param {Array<object>} pages The pages.
		 * @return {Array<object>}
		 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-a-team-wiki-shows-one-space-req-wiki-003
		 */
		inSpace(pages) {
			return this.space === ''
				? pages
				: pages.filter((page) => page.space === this.space)
		},

		/**
		 * Pages as list items: a link into the wiki, opening in a new tab, with the space as detail.
		 *
		 * @param {Array<object>} pages The pages.
		 * @return {Array<object>}
		 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-wiki-widget-shows-favourites-recent-pages-and-search-req-wiki-001
		 */
		items(pages) {
			return pages.map((page) => ({
				id: page.reference,
				title: page.title,
				href: page.url,
				external: true,
				meta: page.space,
			}))
		},

		/**
		 * Search the wiki once typing pauses.
		 *
		 * @param {string} value The search text.
		 * @return {void}
		 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-wiki-widget-shows-favourites-recent-pages-and-search-req-wiki-001
		 */
		onQuery(value) {
			this.query = String(value ?? '')
			clearTimeout(this.searchTimer)
			if (this.query.trim() === '') {
				this.results = []
				this.searching = false
				return
			}
			this.searching = true
			this.searchTimer = setTimeout(
				() => this.search(this.query.trim()),
				SEARCH_DELAY_MS,
			)
		},

		/**
		 * Ask the wiki for pages matching a query; a later query wins.
		 *
		 * @param {string} query The search text.
		 * @return {Promise<void>}
		 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-wiki-widget-shows-favourites-recent-pages-and-search-req-wiki-001
		 */
		async search(query) {
			const found = await searchWikiPages(query, 10)
			if (this.query.trim() !== query) {
				return
			}
			this.results = this.inSpace(found.pages)
			this.searching = false
		},

		/**
		 * @param {string} reference The page reference.
		 * @return {boolean} Whether the page is a favourite.
		 */
		isFavourite(reference) {
			return this.favourites.some((page) => page.reference === reference)
		},

		/**
		 * The star button's name for a page.
		 *
		 * @param {{id: string, title: string}} item The list item.
		 * @return {string}
		 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-a-person-keeps-favourite-pages-req-wiki-002
		 */
		favouriteLabel(item) {
			return this.isFavourite(item.id)
				? t('launchpad', 'Remove {title} from favourites', {
						title: item.title,
					})
				: t('launchpad', 'Add {title} to favourites', { title: item.title })
		},

		/**
		 * Star or unstar a page; a new favourite comes first.
		 *
		 * @param {string} reference The page reference.
		 * @return {Promise<void>}
		 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-a-person-keeps-favourite-pages-req-wiki-002
		 */
		async toggleFavourite(reference) {
			const before = this.favourites
			if (this.isFavourite(reference)) {
				this.favourites = before.filter(
					(page) => page.reference !== reference,
				)
			} else {
				const page = [...this.results, ...this.recent].find(
					(entry) => entry.reference === reference,
				)
				if (!page) {
					return
				}
				this.favourites = [page, ...before]
			}
			try {
				this.favourites = await saveWikiFavourites(this.favourites)
			} catch (error) {
				logger.error('The wiki favourites could not be saved', { error })
				this.favourites = before
			}
		},
	},
}
</script>

<style scoped>
.wiki-pages-widget {
	display: flex;
	flex-direction: column;
	gap: 12px;
	height: 100%;
	min-height: 0;
	overflow-y: auto;
}

.wiki-pages-widget__search {
	position: relative;
	flex: none;
	margin: 0;
}

.wiki-pages-widget__search-label {
	position: absolute;
	width: 1px;
	height: 1px;
	overflow: hidden;
	clip-path: inset(50%);
	white-space: nowrap;
}

.wiki-pages-widget__search-icon {
	position: absolute;
	top: 50%;
	inset-inline-start: 10px;
	display: flex;
	color: var(--color-text-maxcontrast);
	transform: translateY(-50%);
	pointer-events: none;
}

/* Nextcloud's input rule (a long :not() chain) outranks this class and sets the clickable-area height, and
   thematiq's nldesign theme sets every field's font size with !important; the board's field keeps its own. */
.wiki-pages-widget__search-input {
	width: 100%;
	height: var(--wiki-pages-search-height, 36px) !important;
	min-height: 0;
	box-sizing: border-box;
	margin: 0;
	padding-block: 0;
	padding-inline: 34px 10px;
	border: 1px solid var(--color-border-maxcontrast);
	border-radius: var(--border-radius-element, 8px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: var(--wiki-pages-search-font-size, 14px) !important;
	font-weight: 400;
}

.wiki-pages-widget__search-input::placeholder {
	color: var(--color-text-maxcontrast);
}

.wiki-pages-widget__section {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.wiki-pages-widget__heading {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.04em;
}

.wiki-pages-widget__links,
.wiki-pages-widget__rows {
	margin: 0;
	padding: 0;
	list-style: none;
}

.wiki-pages-widget__link-row {
	display: flex;
	align-items: center;
	gap: var(--wiki-pages-link-gap, 6px);
	min-height: var(--wiki-pages-link-height, 29px);
	font-size: var(--font-size-small, 13px);
}

.wiki-pages-widget__star {
	flex: none;
	color: var(--color-primary-element);
}

.wiki-pages-widget__link {
	overflow: hidden;
	color: var(--color-primary-element);
	text-overflow: ellipsis;
	white-space: nowrap;
}

.wiki-pages-widget__row {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	min-height: var(--wiki-pages-row-height, 37px);
	border-top: 1px solid var(--color-border);
	font-size: var(--font-size-small, 13px);
}

.wiki-pages-widget__row-title {
	overflow: hidden;
	color: var(--color-main-text);
	text-overflow: ellipsis;
	white-space: nowrap;
}

.wiki-pages-widget__row-meta {
	flex: none;
	color: var(--color-text-maxcontrast);
	font-size: 11px;
}

.wiki-pages-widget__empty,
.wiki-pages-widget__state {
	margin: 0;
	color: var(--color-text-maxcontrast);
}
</style>
