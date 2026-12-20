<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<section
		class="announcements-widget"
		:class="{
			'announcements-widget--compact': compact,
			'announcements-widget--cards': cards,
			'announcements-widget--single': single,
		}"
		data-test="announcements-widget">
		<div
			v-if="!compact && !cards && !single && showFilter"
			class="announcements-widget__toolbar">
			<NcSelect
				v-model="category"
				:options="categoryOptions"
				:inputLabel="t('launchpad', 'Category')"
				:reduce="(option) => option.value"
				label="label"
				:clearable="false"
				data-test="announcements-category" />
			<!-- REQ-ANN-010: the widget only shows; a manager manages on the
			     Announcements tab of the admin settings page. -->
			<NcButton
				v-if="canAuthor"
				variant="secondary"
				:href="manageUrl"
				data-test="announcements-manage">
				{{ t('launchpad', 'Manage') }}
			</NcButton>
		</div>

		<p v-if="error" class="announcements-widget__empty" role="alert">
			{{ error }}
		</p>
		<p
			v-else-if="!loading && shown.length === 0"
			class="announcements-widget__empty">
			{{ t('launchpad', 'No announcements') }}
		</p>

		<!-- REQ-ANN-010 compact: one row per item, title and "category · day";
		     the row opens the view, where the read row is. -->
		<ul
			v-if="compact"
			class="announcements-widget__compact"
			:class="{ 'announcements-widget__compact--marked': marked }"
			data-test="announcements-compact">
			<li v-for="item in shown" :key="item.uuid">
				<button
					type="button"
					class="announcements-widget__row"
					:disabled="preview"
					data-test="announcement-row"
					@click="open(item.uuid)">
					<!-- REQ-ANN-013 itemLayout 'marked': a straight bar before the text. -->
					<span
						v-if="marked"
						class="announcements-widget__row-mark"
						data-test="announcement-row-mark" />
					<span class="announcements-widget__row-text">
						<span class="announcements-widget__row-title">{{
							item.title
						}}</span>
						<span
							v-if="rowMeta(item)"
							class="announcements-widget__row-meta"
							>{{ rowMeta(item) }}</span
						>
					</span>
				</button>
			</li>
		</ul>

		<!-- display 'cards': one card per item side by side, a picture band
		     with the category, then title and lede; the card opens the view. -->
		<ul
			v-else-if="cards"
			class="announcements-widget__cards"
			:style="{ '--announcements-card-columns': cardColumns }"
			data-test="announcements-cards">
			<li v-for="item in shown" :key="item.uuid">
				<!-- An article, not a button: the card is a framed box with a
				     chip in it. The title is the one control; its ::after spans
				     the card, so a click anywhere opens the item. -->
				<article
					class="announcements-widget__card"
					:class="{ 'announcements-widget__card--preview': preview }"
					data-test="announcement-tile">
					<span v-if="cardMedia" class="announcements-widget__card-media">
						<span
							v-if="item.category && !categoryInMeta"
							class="announcements-widget__card-chip"
							>{{ categoryLabel(item) }}</span
						>
					</span>
					<span class="announcements-widget__card-body">
						<span
							v-if="!cardMedia && item.category && !categoryInMeta"
							class="announcements-widget__card-chip announcements-widget__card-chip--inline"
							>{{ categoryLabel(item) }}</span
						>
						<button
							type="button"
							class="announcements-widget__card-title"
							:disabled="preview"
							@click.stop="open(item.uuid)">
							{{ item.title }}
						</button>
						<span
							v-if="item.body"
							class="announcements-widget__card-lede"
							>{{ cardLede(item) }}</span
						>
						<span
							v-if="
								(!cardMedia || cardMetaAuthor || categoryInMeta)
								&& cardMeta(item)
							"
							class="announcements-widget__card-meta"
							data-test="announcement-card-meta"
							>{{ cardMeta(item) }}</span
						>
					</span>
				</article>
			</li>
		</ul>

		<!-- REQ-ANN-014 single: one announcement as board LpIntranet's card. -->
		<AnnouncementFeatureCard
			v-else-if="single && shown.length > 0"
			:announcement="shown[0]"
			:dayLabel="featureDayLabel(shown[0])"
			:confirmed="readState.confirmed.includes(shown[0].uuid)"
			:receipt="canAuthor ? receipt : null"
			:manageUrl="canAuthor ? manageUrlOf(shown[0].uuid) : ''"
			:preview="preview"
			:small="content.cardSize === 'small'"
			@confirm="confirm"
			@open="open" />

		<ul v-else-if="!single" class="announcements-widget__list">
			<li v-for="item in shown" :key="item.uuid">
				<AnnouncementCard
					:announcement="item"
					:confirmed="readState.confirmed.includes(item.uuid)"
					:manageUrl="canAuthor ? manageUrlOf(item.uuid) : ''"
					:preview="preview"
					@confirm="confirm"
					@open="open" />
			</li>
		</ul>

		<AnnouncementModal
			:announcement="openItem"
			:reactions="openItem ? reactionsOf(openItem.uuid) : undefined"
			:followed="followed"
			:confirmed="
				openItem ? readState.confirmed.includes(openItem.uuid) : false
			"
			:manageUrl="openItem && canAuthor ? manageUrlOf(openItem.uuid) : ''"
			@close="openUuid = ''"
			@confirm="confirm"
			@update:reactions="setReactions"
			@update:followed="followed = $event" />
	</section>
</template>

<script>
import { t } from '@nextcloud/l10n'
import { NcButton, NcSelect } from '@nextcloud/vue'
import AnnouncementModal from '../../../modals/AnnouncementModal.vue'
import AnnouncementCard from '../../Announcements/AnnouncementCard.vue'
import AnnouncementFeatureCard from '../../Announcements/AnnouncementFeatureCard.vue'
import { announcementsApi } from '../../../services/announcementsApi.js'
import { adminPageUrl } from '../../../utils/adminPage.js'
import {
	announcementCategories,
	categoryLabel,
} from '../../../utils/announcementCategory.js'
import { logger } from '../../../utils/logger.js'
import { readerDateLocale } from '../../../utils/readerDateLocale.js'

/**
 * The reader's receipt state of the list: the uuids seen, confirmed and
 * closed with the x (REQ-ANN-007, REQ-ANN-009).
 *
 * @param {object|undefined} state `{seen, confirmed, closed}` from the server.
 * @return {{seen: Array<string>, confirmed: Array<string>, closed: Array<string>}}
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
 */
export function readConfirmationState(state) {
	const list = (value) =>
		Array.isArray(value) ? value.filter((uuid) => typeof uuid === 'string') : []
	return {
		seen: list(state?.seen),
		confirmed: list(state?.confirmed),
		closed: list(state?.closed),
	}
}

/**
 * The day an announcement was published, as a compact row shows it: "today",
 * the weekday within the past week, otherwise the date (REQ-ANN-010). With
 * `yesterdayWithTime` the day before today reads as the locale's own word for
 * yesterday plus the time ("gisteren 17:20"), from Intl, so no catalogue entry.
 *
 * @param {string} iso The publication moment.
 * @param {Date} now The current moment.
 * @param {string} locale The reader's locale.
 * @param {boolean} yesterdayWithTime Name yesterday with its time instead of the weekday.
 * @return {string} The label, or '' without a valid date.
 * @spec openspec/changes/archive/2026-12-04-announcement-meta-author-and-time/specs/announcements/spec.md
 */
export function publishedDayLabel(
	iso,
	now = new Date(),
	locale = readerDateLocale(),
	yesterdayWithTime = false,
) {
	const date = iso ? new Date(iso) : null
	if (!date || Number.isNaN(date.getTime())) {
		return ''
	}
	const startOf = (value) =>
		new Date(value.getFullYear(), value.getMonth(), value.getDate()).getTime()
	const days = Math.round((startOf(now) - startOf(date)) / 86400000)
	if (days <= 0) {
		return t('launchpad', 'today')
	}
	if (days === 1 && yesterdayWithTime) {
		const yesterday = new Intl.RelativeTimeFormat(locale, {
			numeric: 'auto',
		}).format(-1, 'day')
		return (
			yesterday
			+ ' '
			+ date.toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' })
		)
	}
	if (days < 7) {
		return date.toLocaleDateString(locale, { weekday: 'long' })
	}
	return date.toLocaleDateString(locale, { day: 'numeric', month: 'long' })
}

/**
 * The first sentence of a text: up to and including the first `.`, `!` or
 * `?` that ends a word and is followed by white space; the whole text
 * (trimmed) when it has no such end.
 *
 * @param {string} text The text.
 * @return {string}
 * @spec openspec/changes/archive/2026-12-04-kvk-team-lead-rhythm/specs/announcements/spec.md
 */
export function firstSentence(text) {
	const value = String(text ?? '').trim()
	const match = value.match(/^.*?[^\s.!?][.!?](?=\s)/s)
	return match ? match[0] : value
}

/**
 * AnnouncementsWidget — the news announcements that reach the reader,
 * newest first, with a category filter (REQ-ANN-010). The widget only shows:
 * each item has the read row of REQ-ANN-007 (the check marks it read and
 * keeps it; the x confirms it and hides it for this reader) and Open, which
 * opens the announcement's own view with likes, comments and follow
 * (REQ-ANN-011). A manager gets Manage, which opens the Announcements tab of
 * the admin settings page, on the item or in general. The items on screen are
 * recorded as seen in one call after render (REQ-ANN-009). Notices are not
 * listed here; they show as banners above the grid (REQ-ANN-005). With
 * `content.display: 'compact'` each item is one row, its title and "category ·
 * day", that opens the view; no filter, read row or Manage (LpIntranet's
 * "Nieuws").
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
 */
export default {
	name: 'AnnouncementsWidget',

	components: {
		AnnouncementCard,
		AnnouncementFeatureCard,
		AnnouncementModal,
		NcButton,
		NcSelect,
	},

	props: {
		/**
		 * The widget is a miniature in Add widget (REQ-WDG-048): it draws
		 * its sample content and sends no request.
		 */
		preview: { type: Boolean, default: false },

		/** Placement content: `category` (initial filter), `excludeCategories` (categories never shown), `limit`, `display` (`full`, `compact`, `cards` or `single`), `announcement` (the uuid the single display shows), `cardSize` (`small`: the single card as LpToday draws it), `showFilter` (false hides the full display's toolbar), `ledeFirstSentence` (a card shows only the body's first sentence) and `itemLayout` (`marked`: compact rows carry a bar and a one-line title). */
		content: {
			type: Object,
			default: () => ({}),
		},
	},

	data() {
		return {
			loading: true,
			error: '',
			announcements: [],
			reactions: {},
			followed: [],
			canAuthor: false,
			category: this.content?.category ?? '',
			openUuid: '',
			readState: { seen: [], confirmed: [], closed: [] },
			receipt: null,
		}
	},

	computed: {
		/**
		 * @return {boolean} The compact display (REQ-ANN-010).
		 * @spec openspec/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
		 */
		compact() {
			return this.content?.display === 'compact'
		},

		/**
		 * Whether compact rows are marked: a coloured bar before each row and a
		 * one-line title (`content.itemLayout: 'marked'`).
		 *
		 * @return {boolean} The marked row layout (REQ-ANN-013).
		 * @spec openspec/changes/announcements-marked-rows/specs/announcements/spec.md
		 */
		marked() {
			return this.compact && this.content?.itemLayout === 'marked'
		},

		/**
		 * Whether the items show as cards side by side (`content.display:
		 * 'cards'`, board kvk/LpStart's "Nieuws van KVK").
		 *
		 * @return {boolean}
		 * @spec openspec/changes/widget-on-page-ground/specs/announcements/spec.md
		 */
		cards() {
			return this.content?.display === 'cards'
		},

		/**
		 * Whether the placement shows one announcement as board LpIntranet's
		 * card (`content.display: 'single'`).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/announcements/spec.md
		 */
		single() {
			return this.content?.display === 'single'
		},

		/**
		 * Whether the full display shows its toolbar, the category filter and
		 * Manage (`content.showFilter`, default true). Off, a placement that
		 * shows one fixed category reads as the card alone (board LpToday's
		 * announcement); a manager still has Manage on the card.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-12-05-demo-seed-today-announcement-card/specs/announcements/spec.md
		 */
		showFilter() {
			return this.content?.showFilter !== false
		},

		/**
		 * Whether a card opens with its picture band (`content.cardMedia`,
		 * default true). Without it the category chip and the publish day
		 * sit in the card body.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-12-04-announcement-cards-without-media/specs/announcements/spec.md
		 */
		cardMedia() {
			return this.content?.cardMedia !== false
		},

		/**
		 * @return {boolean} `content.cardMetaAuthor`: the meta line names the author after the day, and shows under
		 *   a card with a picture band too (default off: the meta only under a card without one).
		 * @spec openspec/changes/archive/2026-12-04-announcement-meta-author-and-time/specs/announcements/spec.md
		 */
		cardMetaAuthor() {
			return this.content?.cardMetaAuthor === true
		},

		/**
		 * @return {boolean} `content.cardCategory: "meta"`: a card names its category at the start of the meta line
		 *   ("Communicatie · 25 november") instead of in a chip (default "chip": the chip, as before).
		 * @spec openspec/specs/announcements/spec.md
		 */
		categoryInMeta() {
			return this.content?.cardCategory === 'meta'
		},

		/**
		 * The number of cards in a row: `content.columns` (1 to 6), else 3.
		 *
		 * @return {number}
		 */
		cardColumns() {
			const columns = Number(this.content?.columns)
			return Number.isInteger(columns) && columns >= 1 && columns <= 6
				? columns
				: 3
		},

		/**
		 * The Announcements tab of the admin settings page (REQ-ANN-010).
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
		 */
		manageUrl() {
			return adminPageUrl('announcements')
		},

		/**
		 * @return {Array<object>} News items, newest first, filtered, without the closed ones, limited.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
		 */
		shown() {
			const limit =
				Number(this.content?.limit) > 0 ? Number(this.content.limit) : 10
			const open = this.announcements
				.filter((item) => item.kind !== 'notice')
				.filter((item) => !this.readState.closed.includes(item.uuid))
			// REQ-ANN-014: the named announcement, else the first one the placement would list.
			const named =
				this.single && typeof this.content?.announcement === 'string'
					? this.content.announcement
					: ''
			if (named !== '') {
				return open.filter((item) => item.uuid === named).slice(0, 1)
			}
			return (
				open
					.filter(
						(item) =>
							this.category === ''
							|| announcementCategories(item).includes(this.category),
					)
					// REQ-ANN-020: hidden only when every category it has is excluded.
					.filter((item) => {
						const names = announcementCategories(item)
						return (
							names.length === 0
							|| names.some(
								(name) => !this.excludedCategories.includes(name),
							)
						)
					})
					.slice(0, this.single ? 1 : limit)
			)
		},

		/**
		 * Categories this placement never shows (`content.excludeCategories`,
		 * default none), applied before the limit.
		 *
		 * @return {Array<string>}
		 * @spec openspec/changes/archive/2026-12-04-announcements-exclude-categories/specs/announcements/spec.md
		 */
		excludedCategories() {
			const list = this.content?.excludeCategories
			return Array.isArray(list)
				? list.filter((name) => typeof name === 'string' && name !== '')
				: []
		},

		/**
		 * @return {object|null} The announcement whose view is open.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-an-announcement-has-its-own-view-req-ann-011
		 */
		openItem() {
			return (
				this.announcements.find((item) => item.uuid === this.openUuid)
				?? null
			)
		},

		/** @return {Array<string>} The categories of the announcements and the followed ones. */
		categories() {
			const all = new Set(this.followed)
			// The placement's own category is always a choice, so the filter shows it (#3744).
			if (
				typeof this.content?.category === 'string'
				&& this.content.category !== ''
			) {
				all.add(this.content.category)
			}
			this.announcements.forEach((item) =>
				announcementCategories(item).forEach((name) => all.add(name)),
			)
			return [...all].sort()
		},

		/**
		 * @return {Array<object>}
		 *
		 * @spec openspec/specs/announcements/spec.md
		 */
		categoryOptions() {
			return [
				{ value: '', label: t('launchpad', 'All categories') },
				...this.categories.map((name) => ({
					value: name,
					label:
						this.announcements.find((item) => item.category === name)
							?.categoryLabel || name,
				})),
			]
		},
	},

	/**
	 * @spec openspec/changes/engagement-announcements/tasks.md#task-7
	 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-a-widgets-miniature-is-the-widget-itself-scaled-down-req-wdg-048
	 */
	created() {
		if (this.preview) {
			// REQ-WDG-048: a miniature draws its sample state.
			Object.assign(this.$data, {
				loading: false,
				...(this.content?.sampleData || {}),
			})
			return
		}
		this.load()
	},

	methods: {
		categoryLabel,

		t,

		/**
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
		 */
		async load() {
			this.loading = true
			try {
				// The read state is asked beside the list, never after it (REQ-ANN-007).
				const [data, readState] = await Promise.all([
					announcementsApi.list(),
					announcementsApi.readState().catch((error) => {
						logger.error('Failed to load the read confirmations:', error)
						return null
					}),
				])
				this.announcements = Array.isArray(data.announcements)
					? data.announcements
					: []
				this.reactions = data.reactions ?? {}
				this.followed = Array.isArray(data.followedCategories)
					? data.followedCategories
					: []
				this.canAuthor = data.canAuthor === true
				this.readState = readConfirmationState(readState)
				this.error = ''
				this.loadReceipt()
			} catch (error) {
				logger.error('Failed to load announcements:', error)
				this.error = t('launchpad', 'Announcements could not be loaded')
			} finally {
				this.loading = false
			}
			this.$nextTick(() => this.markSeen())
		},

		/**
		 * For a manager, how many of the single announcement's readers
		 * confirmed it (REQ-ANN-014, from REQ-ANN-008's counts). A reader is
		 * never asked for, and a failure only leaves the count out.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/announcements/spec.md
		 */
		async loadReceipt() {
			const item = this.single && this.canAuthor ? this.shown[0] : null
			if (!item || !item.requiresConfirmation) {
				return
			}
			try {
				const counts = await announcementsApi.receiptCounts([item.uuid])
				const row = counts?.[item.uuid]
				this.receipt =
					row && Number.isInteger(row.audience)
						? {
								confirmed: Number(row.confirmed) || 0,
								audience: row.audience,
							}
						: null
			} catch (error) {
				logger.error('Failed to load the read confirmation count:', error)
			}
		},

		/**
		 * @param {object} item The announcement.
		 * @return {string} The publication day with its time ("today 08:30"), as the single card's meta line shows it.
		 * @spec openspec/specs/announcements/spec.md
		 */
		featureDayLabel(item) {
			const day = this.dayLabel(item)
			const date = item.publishAt ? new Date(item.publishAt) : null
			if (!day || !date || Number.isNaN(date.getTime()) || /\d:\d/.test(day)) {
				return day
			}
			return (
				day
				+ ' '
				+ date.toLocaleTimeString(readerDateLocale(), {
					hour: '2-digit',
					minute: '2-digit',
				})
			)
		},

		/**
		 * Record the items on screen that were not seen yet, after render, without waiting.
		 *
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		markSeen() {
			const uuids = this.shown
				.map((item) => item.uuid)
				.filter((uuid) => !this.readState.seen.includes(uuid))
			if (uuids.length === 0) {
				return
			}
			this.readState = {
				...this.readState,
				seen: [...this.readState.seen, ...uuids],
			}
			announcementsApi.markSeen(uuids).catch((error) => {
				logger.error('Failed to record the announcements as seen:', error)
			})
		},

		/**
		 * @param {object} item The announcement.
		 * @return {string} "category · day" under a compact row.
		 * @spec openspec/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
		 */
		rowMeta(item) {
			return [categoryLabel(item), this.dayLabel(item)]
				.filter(Boolean)
				.join(' · ')
		},

		/**
		 * @param {object} item The announcement.
		 * @return {string} The publish day, with the time for yesterday under `content.yesterdayWithTime`.
		 * @spec openspec/changes/archive/2026-12-04-announcement-meta-author-and-time/specs/announcements/spec.md
		 */
		dayLabel(item) {
			return publishedDayLabel(
				item.publishAt,
				new Date(),
				readerDateLocale(),
				this.content?.yesterdayWithTime === true,
			)
		},

		/**
		 * @param {object} item The announcement.
		 * @return {string} The lede on a card: the body, or only its first sentence with `content.ledeFirstSentence`.
		 * @spec openspec/changes/archive/2026-12-04-kvk-team-lead-rhythm/specs/announcements/spec.md
		 */
		cardLede(item) {
			return this.content?.ledeFirstSentence === true
				? firstSentence(item.body)
				: item.body
		},

		/**
		 * @param {object} item The announcement.
		 * @return {string} The publish day under a card without a picture band, then the author's name under
		 *   `content.cardMetaAuthor` ("vandaag · Iris Brouwer"); the category first under `content.cardCategory: "meta"`.
		 * @spec openspec/changes/archive/2026-12-04-announcement-meta-author-and-time/specs/announcements/spec.md
		 */
		cardMeta(item) {
			const author = this.cardMetaAuthor ? item.authorName : ''
			const category = this.categoryInMeta ? categoryLabel(item) : ''
			return [category, this.dayLabel(item), author]
				.filter(Boolean)
				.join(' · ')
		},

		/**
		 * @param {string} uuid The announcement.
		 * @return {string} The Announcements tab on this announcement.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
		 */
		manageUrlOf(uuid) {
			return `${this.manageUrl}/${uuid}`
		},

		/**
		 * @param {string} uuid The announcement.
		 * @return {object} `{likes, comments, liked}`.
		 */
		reactionsOf(uuid) {
			return {
				likes: 0,
				comments: 0,
				liked: false,
				...(this.reactions[uuid] ?? {}),
			}
		},

		/**
		 * @param {string} uuid The announcement.
		 * @param {object} state Its new `{likes, comments, liked}`.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-an-announcement-has-its-own-view-req-ann-011
		 */
		setReactions(uuid, state) {
			this.reactions = { ...this.reactions, [uuid]: state }
		},

		/**
		 * Open the announcement's own view.
		 *
		 * @param {string} uuid The announcement.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-an-announcement-has-its-own-view-req-ann-011
		 */
		open(uuid) {
			this.openUuid = uuid
		},

		/**
		 * The check or the x: both confirm; the check keeps the item, marked
		 * read; the x hides it for this reader (and closes its view).
		 *
		 * @param {string} uuid The announcement.
		 * @param {string} via `check` or `x`.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
		 */
		async confirm(uuid, via = 'check') {
			const before = this.readState
			const confirmed = before.confirmed.includes(uuid)
				? before.confirmed
				: [...before.confirmed, uuid]
			const closed =
				via === 'x' && !before.closed.includes(uuid)
					? [...before.closed, uuid]
					: before.closed
			// A manager's own confirmation counts at once in the single card's line.
			const counted =
				Boolean(this.receipt)
				&& !before.confirmed.includes(uuid)
				&& this.shown[0]?.uuid === uuid
			this.readState = { ...before, confirmed, closed }
			if (counted) {
				this.receipt = {
					...this.receipt,
					confirmed: this.receipt.confirmed + 1,
				}
			}
			if (via === 'x' && this.openUuid === uuid) {
				this.openUuid = ''
			}
			try {
				await announcementsApi.confirmRead(uuid, via)
			} catch (error) {
				logger.error('Failed to confirm the announcement:', error)
				this.readState = before
				if (counted) {
					this.receipt = {
						...this.receipt,
						confirmed: this.receipt.confirmed - 1,
					}
				}
				this.error = t(
					'launchpad',
					'Your read confirmation could not be saved',
				)
			}
		},
	},
}
</script>

<style scoped>
.announcements-widget {
	display: flex;
	flex-direction: column;
	gap: 8px;
	height: 100%;
	overflow: auto;
}

.announcements-widget__toolbar {
	display: flex;
	flex-wrap: wrap;
	/* #3440: Manage centred on the 44px field; room for the field's floating
	   label above and its 2px focus outline at the sides, which the
	   scrolling widget would otherwise clip. */
	align-items: center;
	gap: 8px;
	padding: 6px 2px 0;
}

.announcements-widget__list {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.announcements-widget--compact {
	gap: 0;
}

.announcements-widget__compact {
	display: flex;
	flex-direction: column;
}

.announcements-widget__row {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 2px;
	width: 100%;
	min-height: 0;
	margin: 0;
	padding: 10px 0;
	border: 0;
	border-top: 1px solid var(--color-border);
	border-radius: 0;
	background: none;
	color: var(--color-main-text);
	font-weight: normal;
	text-align: start;
	cursor: pointer;
}

/* The card's header already draws the rule above the first row. */
.announcements-widget__compact li:first-child .announcements-widget__row {
	padding-top: 7px;
	border-top: 0;
}

.announcements-widget__row:hover .announcements-widget__row-title,
.announcements-widget__row:focus-visible .announcements-widget__row-title {
	text-decoration: underline;
}

.announcements-widget__row-title {
	font-size: 15px;
	font-weight: 600;
	line-height: 1.35;
}

.announcements-widget__row-meta {
	font-size: 13px;
	line-height: 1.35;
	color: var(--color-text-maxcontrast);
}

.announcements-widget__row-text {
	display: flex;
	flex-direction: column;
	gap: 2px;
	min-width: 0;
	max-width: 100%;
}

/* itemLayout 'marked' (REQ-ANN-013): a straight 4px bar in
   --cn-announcements-row-mark-color (a placement's styleConfig.cssVars passes
   only --cn-* names; the old --announcements-row-mark-color still works when set
   by a parent), else the primary colour, then a one-line title with an
   ellipsis and the meta line. */
.announcements-widget__compact--marked .announcements-widget__row {
	flex-direction: row;
	align-items: stretch;
	gap: 12px;
	padding: 12px 0;
}

.announcements-widget__compact--marked li:first-child .announcements-widget__row {
	padding-top: 12px;
}

.announcements-widget__row-mark {
	flex: none;
	width: 4px;
	min-height: 36px;
	border-radius: 0;
	background: var(
		--cn-announcements-row-mark-color,
		var(--announcements-row-mark-color, var(--color-primary-element))
	);
}

.announcements-widget__compact--marked .announcements-widget__row-text {
	flex: 1;
}

.announcements-widget__compact--marked .announcements-widget__row-title {
	overflow: hidden;
	font-weight: 500;
	white-space: nowrap;
	text-overflow: ellipsis;
}

.announcements-widget--cards {
	overflow: visible;
}

.announcements-widget__cards {
	display: grid;
	grid-template-columns: repeat(
		var(--announcements-card-columns, 3),
		minmax(0, 1fr)
	);
	gap: 16px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.announcements-widget__card {
	display: flex;
	flex-direction: column;
	width: 100%;
	height: 100%;
	min-height: 0;
	margin: 0;
	padding: 0;
	overflow: hidden;
	border: 1px solid var(--color-border);
	border-bottom: 4px solid
		var(--launchpad-announcement-card-accent, var(--color-primary-element));
	border-radius: 0;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-weight: normal;
	text-align: start;
	cursor: pointer;
	position: relative;
	box-sizing: border-box;
}

.announcements-widget__card--preview {
	cursor: default;
}

.announcements-widget__card-media {
	display: flex;
	align-items: flex-end;
	box-sizing: border-box;
	width: 100%;
	/* --cn-announcements-card-media-height: a placement's styleConfig.cssVars can set it (only --cn-* names pass). */
	height: var(--cn-announcements-card-media-height, 150px);
	padding: 12px 16px;
	background: linear-gradient(
		135deg,
		var(--color-primary-element-light) 0%,
		var(--color-primary-element-light-hover) 100%
	);
}

.announcements-widget__card-chip {
	display: inline-flex;
	align-items: center;
	padding: 3px 10px;
	border-radius: var(--border-radius-pill, 12px);
	background: var(--color-main-background);
	color: var(--color-primary-element-light-text, var(--color-main-text));
	font-size: 13px;
	font-weight: 500;
	/* The chip's own line, not the card's 1.5: 21px high as the boards draw it. */
	line-height: normal;
	white-space: nowrap;
}

.announcements-widget__card-chip--inline {
	align-self: flex-start;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text, var(--color-primary-element));
}

.announcements-widget__card-meta {
	margin-top: 4px;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.announcements-widget__card-body {
	display: flex;
	flex-direction: column;
	gap: 6px;
	padding: 16px 18px 18px;
}

.announcements-widget__card-title {
	all: unset;
	color: inherit;
	font-size: 16px;
	font-weight: 500;
	line-height: 1.3;
	cursor: pointer;
}

.announcements-widget__card-title::after {
	position: absolute;
	inset: 0;
	content: '';
}

.announcements-widget__card-title:disabled {
	cursor: default;
}

.announcements-widget__card:hover .announcements-widget__card-title,
.announcements-widget__card-title:focus-visible {
	text-decoration: underline;
}

.announcements-widget__card-title:focus-visible::after {
	outline: 2px solid var(--color-main-text);
	outline-offset: -2px;
}

.announcements-widget__card-lede {
	font-size: 14px;
	font-weight: 300;
	line-height: 1.45;
}

.announcements-widget__empty {
	color: var(--color-text-maxcontrast);
}
</style>
