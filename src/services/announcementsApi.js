/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Client for the announcements API (engagement-announcements): the list a
 * reader sees, likes and comments, followed categories, authoring with the
 * preview's reach count, and the notices a reader dismissed, kept in the
 * per-user preference `dismissed-notices`.
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const base = () => generateUrl('/apps/launchpad/api/announcements')
const DISMISSED_KEY = 'dismissed-notices'

/**
 * The reader's read state, read once per page: the notice banner and the
 * announcements widget both ask for it while the Workspace loads. A write
 * that can change it (confirm, seen, create, update, publish, remove) drops it.
 *
 * @type {Promise<{confirmed: Array<string>, receipts: Array<string>}>|null}
 */
let readStateRead = null

/**
 * Forget the shared read state, so the next readState() asks the server.
 *
 * @return {void}
 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
 */
export function forgetReadState() {
	readStateRead = null
}

/**
 * Run a write, then forget the shared read state.
 *
 * @template T
 * @param {Promise<T>} write The request.
 * @return {Promise<T>} The request's answer.
 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
 */
async function changingReadState(write) {
	try {
		return await write
	} finally {
		forgetReadState()
	}
}

/**
 * How long one list read is shared: the page's first load, not later visits.
 */
export const LIST_SHARE_MS = 5000

/**
 * The announcements list, read once while the page loads: the notice banner
 * takes the read the page carries and the widget used to GET it again from
 * the network as the last read of the boot, which put the page's largest
 * paint behind it. Each caller gets its own copy.
 *
 * @type {{read: Promise<object>, at: number}|null}
 */
let listRead = null

/**
 * Forget the shared list, so the next list() asks the server.
 *
 * @return {void}
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
 */
export function forgetList() {
	listRead = null
}

/**
 * Run a write that changes the list (likes, comments, follows), then forget it.
 *
 * @template T
 * @param {Promise<T>} write The request.
 * @return {Promise<T>} The request's answer.
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
 */
async function changingList(write) {
	try {
		return await write
	} finally {
		forgetList()
	}
}

export const announcementsApi = {
	/**
	 * The reader's announcements; one read shared for LIST_SHARE_MS.
	 *
	 * @return {Promise<object>} `{announcements, drafts, followedCategories, canAuthor, reactions}`.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
	 */
	async list() {
		if (listRead === null || Date.now() - listRead.at > LIST_SHARE_MS) {
			const read = axios.get(base()).then((response) => response.data)
			const entry = { read, at: Date.now() }
			listRead = entry
			read.catch(() => {
				if (listRead === entry) {
					forgetList()
				}
			})
		}
		return JSON.parse(JSON.stringify(await listRead.read))
	},

	/**
	 * Like an announcement; the shared list is read again afterwards.
	 *
	 * @param {string} uuid The announcement.
	 * @return {Promise<object>} `{likes, liked}`.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
	 */
	async like(uuid) {
		return (await changingList(axios.post(`${base()}/${uuid}/like`))).data
	},

	/**
	 * Take a like back; the shared list is read again afterwards.
	 *
	 * @param {string} uuid The announcement.
	 * @return {Promise<object>} `{likes, liked}`.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
	 */
	async unlike(uuid) {
		return (await changingList(axios.delete(`${base()}/${uuid}/like`))).data
	},

	/** @param {string} uuid The announcement. @return {Promise<Array>} The comments, oldest first. */
	async comments(uuid) {
		return (await axios.get(`${base()}/${uuid}/comments`)).data.comments ?? []
	},

	/**
	 * Comment on an announcement; the shared list is read again afterwards.
	 *
	 * @param {string} uuid The announcement.
	 * @param {string} message The text.
	 * @return {Promise<object>} The new comment.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
	 */
	async comment(uuid, message) {
		return (
			await changingList(axios.post(`${base()}/${uuid}/comments`, { message }))
		).data
	},

	/**
	 * Follow a category; the shared list is read again afterwards.
	 *
	 * @param {string} category The category.
	 * @return {Promise<Array<string>>} The followed categories.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
	 */
	async follow(category) {
		return (
			(await changingList(axios.post(`${base()}/follows`, { category }))).data
				.followedCategories ?? []
		)
	},

	/**
	 * Stop following a category; the shared list is read again afterwards.
	 *
	 * @param {string} category The category.
	 * @return {Promise<Array<string>>} The followed categories.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
	 */
	async unfollow(category) {
		return (
			(
				await changingList(
					axios.delete(
						`${base()}/follows/${encodeURIComponent(category)}`,
					),
				)
			).data.followedCategories ?? []
		)
	},

	/** @param {object} input The author fields. @return {Promise<object>} The draft. */
	/**
	 * Every announcement for the Announcements tab, managers only (REQ-ANN-008).
	 *
	 * @return {Promise<Array<object>>}
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
	 */
	async manageList() {
		return (await axios.get(`${base()}/manage`)).data.announcements ?? []
	},

	/**
	 * Delete an announcement (REQ-ANN-006).
	 *
	 * @param {string} uuid The announcement.
	 * @return {Promise<object>}
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
	 */
	async remove(uuid) {
		return (
			await changingList(changingReadState(axios.delete(`${base()}/${uuid}`)))
		).data
	},

	/**
	 * Create an announcement; the shared read state is read again afterwards.
	 *
	 * @param {object} input The author fields.
	 * @return {Promise<object>} The announcement.
	 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	 */
	async create(input) {
		return (await changingList(changingReadState(axios.post(base(), input))))
			.data
	},

	/**
	 * Update an announcement; the shared read state is read again afterwards.
	 *
	 * @param {string} uuid The announcement.
	 * @param {object} input The author fields.
	 * @return {Promise<object>} The announcement.
	 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	 */
	async update(uuid, input) {
		return (
			await changingList(
				changingReadState(axios.put(`${base()}/${uuid}`, input)),
			)
		).data
	},

	/**
	 * Publish an announcement; the shared read state is read again afterwards.
	 *
	 * @param {string} uuid The announcement.
	 * @return {Promise<object>} The published announcement.
	 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	 */
	async publish(uuid) {
		return (
			await changingList(
				changingReadState(axios.post(`${base()}/${uuid}/publish`)),
			)
		).data
	},

	/**
	 * The groups the announcement form offers as the target group.
	 *
	 * @return {Promise<Array<object>>} `{id, displayName}`, sorted by name.
	 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
	 */
	/**
	 * Which announcements the reader confirmed, and which read
	 * confirmations the reader may open (REQ-ANN-007).
	 *
	 * @return {Promise<{confirmed: Array<string>, receipts: Array<string>}>}
	 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	 */
	async readState() {
		if (readStateRead === null) {
			const read = axios
				.get(`${base()}/read-state`)
				.then((response) => response.data)
			readStateRead = read
			read.catch(() => {
				if (readStateRead === read) {
					forgetReadState()
				}
			})
		}
		return readStateRead
	},

	/**
	 * The check or the x for the signed-in reader: both confirm, once
	 * (REQ-ANN-007).
	 *
	 * @param {string} uuid The announcement.
	 * @param {string} [via] `check` (default) or `x`.
	 * @return {Promise<object>} `{uuid, confirmed, confirmedAt, confirmedVia}`.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	 */
	async confirmRead(uuid, via = 'check') {
		return (
			await changingReadState(axios.post(`${base()}/${uuid}/confirm`, { via }))
		).data
	},

	/**
	 * Record the announcements that came into view as seen; sent once,
	 * after render, never blocking it (REQ-ANN-009).
	 *
	 * @param {Array<string>} uuids The announcements on screen.
	 * @return {Promise<Array<string>>} The uuids recorded by this call.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	async markSeen(uuids) {
		if (!Array.isArray(uuids) || uuids.length === 0) {
			return []
		}
		return (
			(await changingReadState(axios.post(`${base()}/seen`, { uuids }))).data
				.recorded ?? []
		)
	},

	/**
	 * Seen and confirmed for one announcement, for managers (REQ-ANN-009).
	 *
	 * @param {string} uuid The announcement.
	 * @return {Promise<object>} The report: figures and one row per person.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	async receipts(uuid) {
		return (await axios.get(`${base()}/${uuid}/receipts`)).data
	},

	/**
	 * Seen and confirmed per announcement, for the tab's list (REQ-ANN-008).
	 *
	 * @param {Array<string>} uuids The announcements.
	 * @return {Promise<object>} `{<uuid>: {seen, confirmed}}`.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
	 */
	async receiptCounts(uuids) {
		if (!Array.isArray(uuids) || uuids.length === 0) {
			return {}
		}
		return (
			(await axios.get(`${base()}/receipt-counts`, { params: { uuids } })).data
				.counts ?? {}
		)
	},

	/**
	 * The widgets that ask readers to confirm, with dashboard, counts and
	 * deadline (REQ-ACK-008); for announcement managers.
	 *
	 * @return {Promise<Array<object>>} `{announcementKey, title, dashboard, deadline, overdue, acknowledgedCount, pendingCount}`.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/dashboard-acknowledgements/spec.md#requirement-an-editor-can-see-who-has-confirmed-req-ack-008
	 */
	async acknowledgedWidgets() {
		return (
			(
				await axios.get(
					generateUrl('/apps/launchpad/api/acknowledgements/widgets'),
				)
			).data.widgets ?? []
		)
	},

	/**
	 * The groups that hold the announcements setting through Nextcloud's admin
	 * delegation, for the Roles tab (announcements-managed-in-settings D1).
	 *
	 * @return {Promise<object>} `{available, groups: [{id, displayName}]}`.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/tasks.md#task-3
	 */
	async delegation() {
		return (await axios.get(`${base()}/delegation`)).data
	},

	/**
	 * Send reminder to everyone who has not confirmed; once a day (REQ-ANN-009).
	 *
	 * @param {string} uuid The announcement.
	 * @return {Promise<object>} `{uuid, sent, remindedAt}`.
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	async remind(uuid) {
		return (await axios.post(`${base()}/${uuid}/remind`)).data
	},

	async groups() {
		return (await axios.get(`${base()}/groups`)).data.groups ?? []
	},

	/** @param {Array<string>} groups The target groups. @return {Promise<number>} How many people they reach. */
	async reach(groups) {
		return (
			(await axios.get(`${base()}/reach`, { params: { groups } })).data.reach
			?? 0
		)
	},

	/**
	 * "Preview as": the people the targeting reaches whose name matches.
	 *
	 * @param {Array<string>} groups The target groups; none means everyone.
	 * @param {string} query The typed text.
	 * @return {Promise<Array<{id: string, displayName: string}>>}
	 * @spec openspec/changes/announcement-form-explains-itself/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
	 */
	async people(groups, query) {
		return (
			(await axios.get(`${base()}/people`, { params: { groups, query } })).data
				.users ?? []
		)
	},

	/**
	 * "Preview as": the reach and whether the targeting reaches one person.
	 *
	 * @param {Array<string>} groups The target groups.
	 * @param {string} user The person.
	 * @return {Promise<object>} `{reach, reachesUser}`.
	 */
	async reachFor(groups, user) {
		return (await axios.get(`${base()}/reach`, { params: { groups, user } }))
			.data
	},

	/** @return {Promise<Array<string>>} The uuids of the notices this reader dismissed. */
	async dismissedNotices() {
		const { data } = await axios.get(
			generateUrl(`/apps/launchpad/api/preferences/${DISMISSED_KEY}`),
		)
		try {
			const parsed = JSON.parse(data?.value ?? '[]')
			return Array.isArray(parsed)
				? parsed.filter((uuid) => typeof uuid === 'string')
				: []
		} catch {
			return []
		}
	},

	/** @param {Array<string>} uuids The dismissed notices to store. @return {Promise<void>} */
	async saveDismissedNotices(uuids) {
		await axios.put(
			generateUrl(`/apps/launchpad/api/preferences/${DISMISSED_KEY}`),
			{ value: JSON.stringify(uuids) },
		)
	},
}
