<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="recent-work" data-testid="recent-work-widget">
		<div
			v-if="loading"
			class="recent-work__state"
			data-testid="recent-work-loading">
			<CnWidgetPlaceholder shape="rows" :count="3" />
			<span class="hidden-visually">{{
				t('launchpad', 'Loading your recent work…')
			}}</span>
		</div>
		<p
			v-else-if="unavailable"
			class="recent-work__state"
			data-testid="recent-work-unavailable">
			{{ t('launchpad', 'Recent work needs the Activity app.') }}
		</p>
		<CnWidgetEmptyState
			v-else-if="rows.length === 0"
			class="recent-work__empty"
			:name="t('launchpad', 'Nothing you worked on recently.')"
			data-testid="recent-work-empty" />
		<ul v-else class="recent-work__list" data-testid="recent-work-list">
			<li v-for="row in rows" :key="row.key">
				<a
					:href="row.link"
					class="recent-work__row"
					data-testid="recent-work-row">
					<span class="recent-work__text">
						<span class="recent-work__title">{{ row.title }}</span>
						<span class="recent-work__meta">{{ row.meta }}</span>
					</span>
					<ChevronRight
						class="recent-work__chevron"
						:size="16"
						aria-hidden="true" />
				</a>
			</li>
		</ul>
	</div>
</template>

<script>
import { CnWidgetEmptyState, CnWidgetPlaceholder } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import ChevronRight from 'vue-material-design-icons/ChevronRight.vue'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import { readerDateLocale } from '../../../utils/readerDateLocale.js'

/** Milliseconds in a day. */
const DAY_MS = 86400000

/** A name that is only an id (a record's uuid) says nothing to the reader. */
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i

/** App ids the Activity app reports under another name than the reader knows. */
const APP_LABELS = { dav: 'calendar', spreed: 'talk' }

/** Activities asked for per request: enough for the default six rows in one read. */
export const ACTIVITY_PAGE = 50

/** The most activities read in all, the single read the widget made before paging. */
export const ACTIVITY_MAX = 200

/**
 * When something was done, as the boards word it in recent work: this
 * morning, afternoon or evening for today, the weekday within the last week,
 * the day and month before that.
 *
 * @param {string} value ISO date.
 * @param {Date} now The current moment.
 * @param {string} locale BCP 47 locale.
 * @return {string}
 * @spec openspec/specs/widgets/spec.md
 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
 */
export function recentWhen(value, now, locale) {
	const when = new Date(value ?? '')
	if (Number.isNaN(when.getTime())) {
		return ''
	}
	const startOfToday = new Date(now.getFullYear(), now.getMonth(), now.getDate())
	if (when >= startOfToday) {
		if (when.getHours() < 12) {
			return t('launchpad', 'this morning')
		}
		return when.getHours() < 18
			? t('launchpad', 'this afternoon')
			: t('launchpad', 'this evening')
	}
	if (startOfToday - when < 6 * DAY_MS) {
		return when.toLocaleDateString(locale, { weekday: 'long' })
	}
	return when.toLocaleDateString(locale, { day: 'numeric', month: 'short' })
}

/**
 * Whether an activity is the reader removing something.
 *
 * @param {object} activity An Activity API entry.
 * @return {boolean} True for a delete.
 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
 */
function isDeletion(activity) {
	return (
		/deleted|_delete/.test(String(activity.type ?? ''))
		|| /deleted/.test(String(activity.subject ?? ''))
	)
}

/**
 * The two keys one thing is known by: its object, and its name within its
 * app (the same file saved again gets a new id).
 *
 * @param {object} activity An Activity API entry.
 * @param {string} name The thing's name.
 * @return {Array<string>} The object key and the name key.
 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
 */
function thingKeys(activity, name) {
	return [
		`${activity.object_type ?? ''}:${activity.object_id ?? name}`,
		`${activity.app ?? ''}:${name}`,
	]
}

/**
 * Whether an activity names a thing a row can show: a name that is not
 * only an id, a link, and an app the author chose.
 *
 * @param {object} activity An Activity API entry.
 * @param {string} name The thing's name.
 * @param {Array<string>} apps Only these apps' activity, all when empty.
 * @return {boolean} True when it can be a row.
 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
 */
function isShowable(activity, name, apps) {
	if (name === '' || UUID.test(name) || !activity.link) {
		return false
	}
	return apps.length === 0 || apps.includes(activity.app)
}

/**
 * The rows recent work shows for the reader's own activity: one row per
 * thing (its newest activity), named by the thing and not by the action,
 * with the app and when below it. Something the reader removed is not work
 * to pick up again, and neither is its older activity: the feed is newest
 * first, so the delete marks the thing as seen before that comes.
 *
 * @param {Array<object>} activities The Activity API's own-activity entries, newest first.
 * @param {number} limit The most rows to show.
 * @param {Date} now The current moment.
 * @param {string} locale BCP 47 locale.
 * @param {Array<string>} [apps] Only these apps' activity, all when empty.
 * @return {Array<{key: string, title: string, meta: string, link: string}>}
 * @spec openspec/specs/widgets/spec.md
 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
 */
export function recentWorkRows(activities, limit, now, locale, apps = []) {
	const rows = []
	const seen = new Set()
	for (const activity of Array.isArray(activities) ? activities : []) {
		const name =
			String(activity?.object_name ?? '')
				.split('/')
				.filter(Boolean)
				.pop() || ''
		const keys = thingKeys(activity, name)
		if (isDeletion(activity)) {
			if (name !== '') {
				keys.forEach((k) => seen.add(k))
			}
			continue
		}
		if (!isShowable(activity, name, apps) || keys.some((k) => seen.has(k))) {
			continue
		}
		keys.forEach((k) => seen.add(k))
		const app = APP_LABELS[activity.app] ?? activity.app ?? ''
		rows.push({
			key: keys[0],
			title: name,
			meta: [app, recentWhen(activity.datetime, now, locale)]
				.filter(Boolean)
				.join(' · '),
			link: activity.link,
		})
		if (rows.length >= limit) {
			break
		}
	}
	return rows
}

/**
 * Read the reader's own activity a page at a time, newest first, until the
 * rows it gives fill the widget, the feed ends or ACTIVITY_MAX entries are
 * read. One page of ACTIVITY_PAGE is enough for most readers, so the
 * Workspace no longer waits on a 200-entry read on every load (ADR-124).
 * A 304 or a failure on a later page ends the feed with what was read; on
 * the first page it is thrown, so the widget can tell no activity from no app.
 *
 * @param {object} feed What to read and when to stop.
 * @param {object} feed.http The axios instance.
 * @param {string} feed.url The Activity API's own-activity URL.
 * @param {(activities: Array<object>) => boolean} feed.enough Whether these activities fill the widget.
 * @return {Promise<Array<object>>} The activities read, newest first.
 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
 */
export async function readOwnActivity(feed) {
	const activities = []
	let read = { last: null, ended: false }
	while (!read.ended && activities.length < ACTIVITY_MAX) {
		read = await readActivityPage(feed, read.last)
		activities.push(...read.page)
		read.ended = read.ended || feed.enough(activities)
	}
	return activities
}

/**
 * One page of the reader's own activity after `since` (from the start when
 * null). A failure on the first page is thrown; on a later page it ends the
 * feed with an empty page.
 *
 * @param {{http: object, url: string}} feed The axios instance and the URL.
 * @param {number|null} since The last activity id already read.
 * @return {Promise<{page: Array<object>, last: number, ended: boolean}>}
 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
 */
async function readActivityPage(feed, since) {
	const params = { format: 'json', limit: ACTIVITY_PAGE }
	if (since !== null) {
		params.since = since
	}
	const response = await feed.http.get(feed.url, { params }).catch((error) => {
		if (since === null) {
			throw error
		}
		return null
	})
	return activityPage(response)
}

/**
 * The entries of one Activity API answer, the id to read on after and
 * whether the feed ended there.
 *
 * @param {object|null} response The axios response, null after a failed later page.
 * @return {{page: Array<object>, last: number, ended: boolean}}
 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
 */
function activityPage(response) {
	const data = response?.data?.ocs?.data
	const page = Array.isArray(data) ? data : []
	const given = response?.headers?.['x-activity-last-given']
	const last = Number(given ?? page[page.length - 1]?.activity_id)
	const ended = page.length < ACTIVITY_PAGE || !Number.isFinite(last)
	return { page, last, ended }
}

/**
 * RecentWorkWidget: "Verder waar u was" on LpToday. The reader's own
 * recent work from the Activity app (its `self` filter), so what colleagues
 * or other apps did does not show here.
 *
 * @spec openspec/specs/widgets/spec.md
 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
 */
export default {
	name: 'RecentWorkWidget',

	components: { CnWidgetEmptyState, CnWidgetPlaceholder, ChevronRight },

	props: {
		/**
		 * The widget is a miniature in Add widget (REQ-WDG-048): it draws
		 * its sample content and sends no request.
		 */
		preview: { type: Boolean, default: false },

		/** `{limit, apps}`: how many rows to show (default 6), and only these apps' work. */
		content: OBJECT_PROP,
	},

	data() {
		return {
			loading: true,
			unavailable: false,
			activities: [],
		}
	},

	computed: {
		/**
		 * @return {Array<object>} The rows to show.
		 * @spec openspec/specs/widgets/spec.md
		 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
		 */
		rows() {
			return this.rowsOf(this.activities)
		},
	},

	/**
	 * Ask the Activity app for the reader's own recent activity.
	 *
	 * @return {Promise<void>}
	 * @spec openspec/specs/widgets/spec.md
	 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
	 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-a-widgets-miniature-is-the-widget-itself-scaled-down-req-wdg-048
	 */
	async mounted() {
		if (this.preview) {
			// REQ-WDG-048: a miniature draws its sample state.
			Object.assign(this.$data, {
				loading: false,
				...(this.content?.sampleData || {}),
			})
			return
		}
		const [{ default: axios }, { generateOcsUrl }] = await Promise.all([
			import('@nextcloud/axios'),
			import('@nextcloud/router'),
		])
		try {
			this.activities = await readOwnActivity({
				http: axios,
				url: generateOcsUrl('/apps/activity/api/v2/activity/self'),
				enough: (activities) =>
					this.rowsOf(activities).length >= this.rowLimit(),
			})
		} catch (error) {
			// 304 means no activity yet; anything else means the app cannot answer.
			this.unavailable = error?.response?.status !== 304
		} finally {
			this.loading = false
		}
	},

	methods: {
		t,

		/**
		 * The most rows the widget shows: its content's limit, six by default.
		 *
		 * @return {number}
		 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
		 */
		rowLimit() {
			return Number(this.content?.limit) > 0 ? Number(this.content.limit) : 6
		},

		/**
		 * The rows these activities give under the widget's own limit and apps.
		 *
		 * @param {Array<object>} activities Own-activity entries, newest first.
		 * @return {Array<{key: string, title: string, meta: string, link: string}>}
		 * @spec openspec/changes/archive/2026-11-24-recent-work-and-web-search-widgets/specs/widgets/spec.md#requirement-recent-work-shows-where-the-reader-left-off-req-wdg-032
		 */
		rowsOf(activities) {
			const limit = this.rowLimit()
			const apps = Array.isArray(this.content?.apps) ? this.content.apps : []
			return recentWorkRows(
				activities,
				limit,
				new Date(),
				readerDateLocale(),
				apps,
			)
		},
	},
}
</script>

<style scoped>
.recent-work__list {
	margin: 0;
	padding: 0;
	list-style: none;
}

/* The theme colours and underlines every link with id weight; a row reads
   as a list row in the main text colour. */
.recent-work__row:not(#recent-work-a):not(#recent-work-b) {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 7px 0;
	border-top: 1px solid var(--color-border);
	color: var(--color-main-text) !important;
	text-decoration: none !important;
}

.recent-work__text {
	display: flex;
	flex: 1;
	flex-direction: column;
	gap: 1px;
	min-width: 0;
}

.recent-work__title {
	overflow: hidden;
	font-size: 14px;
	font-weight: 600;
	line-height: 1.2;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.recent-work__meta {
	overflow: hidden;
	color: var(--color-text-maxcontrast);
	font-size: 12px;
	line-height: 1.3;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.recent-work__chevron {
	flex: none;
	color: var(--color-primary-element);
}

.recent-work__state {
	margin: 0;
	color: var(--color-text-maxcontrast);
}
</style>
