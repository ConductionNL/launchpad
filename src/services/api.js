/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const baseUrl = generateUrl('/apps/launchpad')

// The admin settings read in flight, shared by every caller that asks while
// it runs (the General tab mounts several sections that each read it).
let adminSettingsRead = null

export const api = {
	// Dashboard endpoints
	getDashboards() {
		return axios.get(`${baseUrl}/api/dashboards`)
	},

	/**
	 * REQ-DASH-013: deduplicated union of personal, group and default dashboards.
	 *
	 * @param {object|null} metadata Optional `{key: value}` detail filter (REQ-MDUI-003).
	 * @return {Promise<object>} The axios response.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	getVisibleDashboards(metadata = null) {
		// dashboard-language-and-details-tabs: `metadata[<key>]=<value>`
		// filters the list server-side (REQ-MDUI-003).
		if (metadata && Object.keys(metadata).length > 0) {
			return axios.get(`${baseUrl}/api/dashboards/visible`, {
				params: { metadata },
			})
		}
		return axios.get(`${baseUrl}/api/dashboards/visible`)
	},

	/**
	 * Create a dashboard shared with a Nextcloud group (REQ-DASH-014).
	 *
	 * @param {string} groupId Nextcloud group id that will own the dashboard.
	 * @param {object} data Dashboard attributes (name, description, icon, …).
	 * @return {Promise} Axios response resolving to the created dashboard.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	createGroupDashboard(groupId, data) {
		return axios.post(
			`${baseUrl}/api/dashboards/group/${encodeURIComponent(groupId)}`,
			data,
		)
	},

	/**
	 * Update one of a group's shared dashboards (REQ-DASH-014).
	 *
	 * @param {string} groupId Nextcloud group id owning the dashboard.
	 * @param {string} uuid UUID of the dashboard to update.
	 * @param {object} data Changed dashboard attributes.
	 * @return {Promise} Axios response resolving to the updated dashboard.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	updateGroupDashboard(groupId, uuid, data) {
		return axios.put(
			`${baseUrl}/api/dashboards/group/${encodeURIComponent(groupId)}/${encodeURIComponent(uuid)}`,
			data,
		)
	},

	/**
	 * Delete one of a group's shared dashboards (REQ-DASH-014).
	 *
	 * @param {string} groupId Nextcloud group id owning the dashboard.
	 * @param {string} uuid UUID of the dashboard to delete.
	 * @return {Promise} Axios response for the delete call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	deleteGroupDashboard(groupId, uuid) {
		return axios.delete(
			`${baseUrl}/api/dashboards/group/${encodeURIComponent(groupId)}/${encodeURIComponent(uuid)}`,
		)
	},

	getActiveDashboard() {
		return axios.get(`${baseUrl}/api/dashboard`)
	},

	/**
	 * Persist the user's active-dashboard preference (REQ-DASH-019).
	 *
	 * The endpoint does NOT validate that the UUID exists — the resolver's
	 * stale-pref path discards unknown UUIDs on the next page load.
	 *
	 * @param {string} uuid Dashboard UUID to make active; the empty string
	 *   clears the preference so the resolver falls back through its
	 *   7-step chain on the next render.
	 * @return {Promise} Axios response for the preference write.
	 */
	setActiveDashboardPreference(uuid) {
		return axios.post(`${baseUrl}/api/dashboards/active`, { uuid })
	},

	/**
	 * Pin the user's EXPLICIT default-dashboard choice (Wave3.7).
	 *
	 * Distinct from `setActiveDashboardPreference`, which auto-overwrites on
	 * every switch — this is only written when the user clicks "Set as
	 * default" on a row's cog menu. The resolver checks it BEFORE the active
	 * preference, so the pin survives across switches.
	 *
	 * @param {string} uuid Dashboard UUID to pin as the user's default.
	 * @return {Promise} Axios response for the preference write.
	 */
	setDefaultDashboardPreference(uuid) {
		return axios.post(`${baseUrl}/api/dashboards/default`, { uuid })
	},
	/** @spec openspec/specs/dashboards/spec.md */
	clearDefaultDashboardPreference() {
		return axios.post(`${baseUrl}/api/dashboards/default`, { uuid: '' })
	},
	getDefaultDashboardPreference() {
		return axios.get(`${baseUrl}/api/dashboards/default`)
	},

	/**
	 * Create a personal dashboard.
	 *
	 * @param {object} data Dashboard attributes (name, description, icon, …).
	 * @return {Promise} Axios response resolving to the created dashboard.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	createDashboard(data) {
		return axios.post(`${baseUrl}/api/dashboard`, data)
	},

	/**
	 * Update an existing dashboard.
	 *
	 * @param {number|string} id Numeric id of the dashboard to update.
	 * @param {object} data Changed dashboard attributes.
	 * @return {Promise} Axios response resolving to the updated dashboard.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	updateDashboard(id, data) {
		return axios.put(`${baseUrl}/api/dashboard/${id}`, data)
	},

	/**
	 * Delete a dashboard and its placements.
	 *
	 * @param {number|string} id Numeric id of the dashboard to delete.
	 * @param cascade
	 * @return {Promise} Axios response for the delete call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	deleteDashboard(id, cascade = false) {
		if (cascade) {
			// REQ-DASH-030: also delete the dashboards under it.
			return axios.delete(`${baseUrl}/api/dashboard/${id}`, {
				params: { cascade: true },
			})
		}
		return axios.delete(`${baseUrl}/api/dashboard/${id}`)
	},

	/**
	 * Make a dashboard the caller's active dashboard server-side.
	 *
	 * @param {number|string} id Numeric id of the dashboard to activate.
	 * @return {Promise} Axios response for the activate call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	activateDashboard(id) {
		return axios.post(`${baseUrl}/api/dashboard/${id}/activate`)
	},

	/**
	 * Fetch a single dashboard by its numeric id.
	 *
	 * @param {number|string} id Numeric id of the dashboard to fetch.
	 * @return {Promise} Axios response resolving to the dashboard.
	 */
	getDashboardById(id) {
		return axios.get(`${baseUrl}/api/dashboard/${id}`)
	},

	/**
	 * List a group's shared dashboards (REQ-DASH-014).
	 *
	 * @param {string} groupId Nextcloud group id to list dashboards for.
	 * @return {Promise} Axios response resolving to the group's dashboards.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	listGroupDashboards(groupId) {
		return axios.get(
			`${baseUrl}/api/dashboards/group/${encodeURIComponent(groupId)}`,
		)
	},

	/**
	 * Promote one group-shared dashboard to the group's default
	 * (REQ-DASH-015). Admin-only — the backend enforces the admin guard and
	 * runs the flip in a single transaction.
	 *
	 * @param {string} groupId Nextcloud group id owning the dashboard.
	 * @param {string} uuid UUID of the dashboard to promote.
	 * @return {Promise} Axios response for the promotion call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	setGroupDashboardDefault(groupId, uuid) {
		return axios.post(
			`${baseUrl}/api/dashboards/group/${encodeURIComponent(groupId)}/default`,
			{ uuid },
		)
	},

	/**
	 * Fork any visible dashboard into a brand-new personal copy
	 * (REQ-DASH-020).
	 *
	 * @param {string} sourceUuid UUID of the dashboard to copy.
	 * @param {string} [name] Name for the copy; when omitted (or empty) the
	 *   backend applies the localised default `My copy of {source name}`.
	 * @return {Promise} Axios response resolving to the new dashboard.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	forkDashboard(sourceUuid, name) {
		const payload =
			name === undefined || name === null || name === '' ? {} : { name }
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(sourceUuid)}/fork`,
			payload,
		)
	},

	/**
	 * Acquire the editing lock on a dashboard (REQ-LOCK-001). A 409 carries
	 * `{error, code: 'lock_conflict', lock: {displayName, acquiredAt, ...}}`.
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @return {Promise} Axios response resolving to the held lock.
	 * @spec openspec/specs/dashboard-locking/spec.md
	 */
	acquireLock(uuid) {
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/lock`,
		)
	},

	/**
	 * Refresh the editing lock (REQ-LOCK-002). 404 means the lock is gone.
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @return {Promise} Axios response resolving to the refreshed lock.
	 * @spec openspec/specs/dashboard-locking/spec.md
	 */
	heartbeatLock(uuid) {
		return axios.put(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/lock`,
		)
	},

	/**
	 * Release the editing lock (REQ-LOCK-003).
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @return {Promise} Axios response (204).
	 * @spec openspec/specs/dashboard-locking/spec.md
	 */
	releaseLock(uuid) {
		return axios.delete(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/lock`,
		)
	},

	/**
	 * Release the editing lock while the page is closing. A DELETE cannot
	 * use `sendBeacon`, so the request goes through axios' fetch adapter
	 * with `keepalive`, which keeps the request token interceptor.
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @return {Promise} Axios response (204), usually never read.
	 * @spec openspec/specs/dashboard-locking/spec.md
	 */
	releaseLockOnPageHide(uuid) {
		return axios.delete(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/lock`,
			{ adapter: 'fetch', fetchOptions: { keepalive: true } },
		)
	},

	/**
	 * Announce or renew editing a dashboard; resolves to
	 * `{editors: [{displayName, since}]}`, the colleagues editing it.
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @return {Promise} Axios response.
	 * @spec openspec/changes/archive/2026-11-19-building-edit-a-dashboard-together/tasks.md#task-1.1
	 */
	joinPresence(uuid) {
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/presence`,
		)
	},

	/**
	 * Stop editing a dashboard. With `onPageHide` the request survives the
	 * page closing (fetch adapter with `keepalive`).
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @param {boolean} [onPageHide] Whether the page is closing.
	 * @return {Promise} Axios response (204).
	 * @spec openspec/changes/archive/2026-11-19-building-edit-a-dashboard-together/tasks.md#task-1.1
	 */
	leavePresence(uuid, onPageHide = false) {
		return axios.delete(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/presence`,
			onPageHide ? { adapter: 'fetch', fetchOptions: { keepalive: true } } : undefined,
		)
	},

	/**
	 * Force-release another person's lock; administrators only (REQ-LOCK-005).
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @return {Promise} Axios response resolving to `{status: 'ok'}`.
	 * @spec openspec/specs/dashboard-locking/spec.md
	 */
	forceReleaseLock(uuid) {
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/lock/force-release`,
		)
	},

	/**
	 * List a dashboard's saved versions (REQ-VERS-004). Resolves to
	 * `{versions, modeSupported}`; `modeSupported` is false when the
	 * dashboard's storage cannot keep versions (REQ-VERS-009).
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @return {Promise} Axios response.
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	listVersions(uuid) {
		return axios.get(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/versions`,
		)
	},

	/**
	 * Save the dashboard as it is now, with an optional note (REQ-VERS-002).
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @param {string|null} note Optional note shown in the history.
	 * @return {Promise} Axios response resolving to `{version}` (201).
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	createVersion(uuid, note) {
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/versions`,
			{ note },
		)
	},

	/**
	 * Restore a saved version. The server saves the current state as a
	 * `pre-restore` version first (REQ-VERS-006).
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @param {number} versionNumber Version to restore.
	 * @return {Promise} Axios response resolving to `{version, snapshot}`.
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	restoreVersion(uuid, versionNumber) {
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/versions/${encodeURIComponent(versionNumber)}/restore`,
		)
	},

	/**
	 * Publish a dashboard (REQ-DASH-032). Owner-or-admin only on the
	 * backend; a 403 envelope surfaces here when the caller lacks permission.
	 *
	 * @param {string} uuid UUID of the dashboard to publish.
	 * @return {Promise} Axios response for the publish call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	publishDashboard(uuid) {
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/publish`,
		)
	},

	/**
	 * Unpublish a dashboard, returning it to draft (REQ-DASH-033). The
	 * backend preserves `publishedAt` for audit history.
	 *
	 * @param {string} uuid UUID of the dashboard to unpublish.
	 * @return {Promise} Axios response for the unpublish call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	unpublishDashboard(uuid) {
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/unpublish`,
		)
	},

	/**
	 * Schedule a dashboard for automatic publication (REQ-DASH-034).
	 *
	 * @param {string} uuid UUID of the dashboard to schedule.
	 * @param {string|null} publishAt Future ISO-8601 timestamp, or null
	 *   with only a take-down time; the backend rejects past dates.
	 * @param {string|null} [unpublishAt] Future take-down time, or null.
	 * @return {Promise} Axios response for the schedule call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	scheduleDashboard(uuid, publishAt, unpublishAt = null) {
		// sharing-dashboard-schedule-screen: a take-down time, alone or with
		// the go-live time (REQ-SCHEDUI-002).
		const body = { publishAt }
		if (unpublishAt) {
			body.unpublishAt = unpublishAt
		}
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/schedule`,
			body,
		)
	},

	/**
	 * Read one saved version with its snapshot (REQ-VERSUI-006).
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @param {number} versionNumber The version.
	 * @return {Promise} Axios response resolving to `{version, snapshot}`; the snapshot is a JSON string.
	 * @spec openspec/changes/publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
	 */
	fetchVersion(uuid, versionNumber) {
		return axios.get(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/versions/${encodeURIComponent(versionNumber)}`,
		)
	},

	/**
	 * Cancel the scheduled publication of a dashboard's draft.
	 *
	 * @param {string} uuid UUID of the dashboard.
	 * @return {Promise} Axios response resolving to `{dashboard}`.
	 * @spec openspec/changes/publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
	 */
	cancelSchedule(uuid) {
		return axios.delete(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/schedule`,
		)
	},

	/**
	 * Record a dashboard view event (REQ-ANLT-002). Authenticated users
	 * only; the server short-circuits to 204 silently when the user has
	 * opted out (REQ-ANLT-004) or analytics is globally disabled
	 * (REQ-ANLT-005).
	 *
	 * @param {string} uuid UUID of the dashboard that was viewed.
	 * @return {Promise} Axios response for the (empty-bodied) event post.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	recordDashboardViewEvent(uuid) {
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/view-event`,
			{},
		)
	},

	/**
	 * Record a tile click (REQ-TANLT-002). Authenticated users only; the
	 * server short-circuits to 204 silently when the user has opted out or
	 * analytics is globally disabled — the same gates as the dashboard
	 * view-event above.
	 *
	 * @param {number|string} placementId Id of the clicked tile placement.
	 * @return {Promise} Axios response for the (empty-bodied) click post.
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	recordTileClick(placementId) {
		return axios.post(
			`${baseUrl}/api/tile-click/${encodeURIComponent(placementId)}`,
			{},
		)
	},

	// REQ-TANLT-003: whether tile-click tracking is currently active
	// for the calling user (globally enabled AND not opted out).
	/** @spec openspec/specs/dashboard-view-analytics/spec.md */
	getTileAnalyticsConfig() {
		return axios.get(`${baseUrl}/api/tile-analytics/config`)
	},

	/**
	 * Top-N tiles by click count for the given period (REQ-TANLT-004).
	 *
	 * @param {string} [period] Reporting window, e.g. `7d` / `30d` / `90d`.
	 * @param {number} [limit] Maximum tiles to return.
	 * @return {Promise} Axios response resolving to the ranked tile list.
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	getAnalyticsTopTiles(period = '30d', limit = 10) {
		return axios.get(`${baseUrl}/api/admin/analytics/tiles/top`, {
			params: { period, limit },
		})
	},

	/**
	 * Per-dashboard tile-click breakdown for the given period
	 * (REQ-TANLT-004).
	 *
	 * @param {string} uuid UUID of the dashboard to break down.
	 * @param {string} [period] Reporting window, e.g. `7d` / `30d` / `90d`.
	 * @return {Promise} Axios response resolving to the per-tile breakdown.
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	getAnalyticsTileDashboardBreakdown(uuid, period = '30d') {
		return axios.get(
			`${baseUrl}/api/admin/analytics/tiles/by-dashboard/${encodeURIComponent(uuid)}`,
			{ params: { period } },
		)
	},

	/**
	 * Top-N dashboards by view count for the given period (REQ-ANLT-006).
	 *
	 * @param {string} [period] Reporting window, e.g. `7d` / `30d` / `90d`.
	 * @param {number} [limit] Maximum dashboards to return.
	 * @return {Promise} Axios response resolving to the ranked dashboard list.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	getAnalyticsTopDashboards(period = '30d', limit = 10) {
		return axios.get(`${baseUrl}/api/admin/analytics/dashboards/top`, {
			params: { period, limit },
		})
	},

	/**
	 * Instance-wide analytics totals plus the top-5 dashboards
	 * (REQ-ANLT-008).
	 *
	 * @param {string} [period] Reporting window, e.g. `7d` / `30d` / `90d`.
	 * @return {Promise} Axios response resolving to the summary payload.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	getAnalyticsInstanceSummary(period = '30d') {
		return axios.get(`${baseUrl}/api/admin/analytics/summary`, {
			params: { period },
		})
	},

	/**
	 * The instance footer settings (REQ-FTR-001, REQ-FTR-010).
	 *
	 * @return {Promise} Axios response resolving to the footer settings.
	 * @spec openspec/specs/footer-customization/spec.md
	 */
	getFooterSettings() {
		return axios.get(`${baseUrl}/api/admin/footer-settings`)
	},

	/**
	 * Patch the instance footer settings; the server validates the
	 * structured config and sanitises HTML (REQ-FTR-001..003).
	 *
	 * @param {object} patch Any subset of the footer settings.
	 * @return {Promise} Axios response resolving to the stored settings.
	 * @spec openspec/specs/footer-customization/spec.md
	 */
	updateFooterSettings(patch) {
		return axios.put(`${baseUrl}/api/admin/footer-settings`, patch)
	},

	/**
	 * The view-data retention window and its bounds (REQ-ANLT-009).
	 *
	 * @return {Promise} Axios response resolving to `{ days, min, max }`.
	 * @spec openspec/specs/dashboard-view-analytics/spec.md#requirement-req-anlt-009-analytics-data-retention-and-purge
	 */
	getAnalyticsRetention() {
		return axios.get(`${baseUrl}/api/admin/analytics/retention`)
	},

	/**
	 * Store the view-data retention window; the server clamps it to its
	 * bounds and answers what is now in force (REQ-ANLT-009).
	 *
	 * @param {number} days The retention window in days.
	 * @return {Promise} Axios response resolving to `{ days, min, max }`.
	 * @spec openspec/specs/dashboard-view-analytics/spec.md#requirement-req-anlt-009-analytics-data-retention-and-purge
	 */
	updateAnalyticsRetention(days) {
		return axios.put(`${baseUrl}/api/admin/analytics/retention`, { days })
	},

	/**
	 * Download dashboard analytics as CSV (REQ-ANLT-010). Returns the raw
	 * blob response so the caller can stream it to disk or hand it to
	 * `URL.createObjectURL` for an in-browser download.
	 *
	 * @param {string} [period] Reporting window, e.g. `7d` / `30d` / `90d`.
	 * @return {Promise} Axios response whose `data` is a CSV Blob.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	getAnalyticsCsvExport(period = '30d') {
		return axios.get(`${baseUrl}/api/admin/analytics/export`, {
			params: { period },
			responseType: 'blob',
		})
	},

	/**
	 * Download tile analytics as CSV (REQ-TANLT-005).
	 *
	 * @param {string} [period] Reporting window, e.g. `7d` / `30d` / `90d`.
	 * @return {Promise} Axios response whose `data` is a CSV Blob.
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	getTileAnalyticsCsvExport(period = '30d') {
		return axios.get(`${baseUrl}/api/admin/analytics/tiles/export`, {
			params: { period },
			responseType: 'blob',
		})
	},

	// Fetch the nested dashboard tree (REQ-DASH-026).
	getDashboardTree() {
		return axios.get(`${baseUrl}/api/dashboards/tree`)
	},

	/**
	 * Resolve a slug-chain path to a dashboard (REQ-DASH-027).
	 *
	 * @param {string} path Slug chain, e.g. `marketing/campaigns`. Segments
	 *   are forwarded verbatim; the backend folds case and strips trailing
	 *   slashes, but callers SHOULD pass lowercase without leading/trailing
	 *   `/` to maximise the cache hit rate.
	 * @return {Promise} Axios response resolving to the matched dashboard.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	getDashboardByPath(path) {
		const cleanPath = String(path || '')
			.replace(/^\/+/, '')
			.replace(/\/+$/, '')
		return axios.get(`${baseUrl}/api/dashboards/by-path/${cleanPath}`)
	},

	/**
	 * Reverse lookup: dashboard UUID to canonical slug-chain path. Used by
	 * the sidebar after every switch to keep `window.location.pathname` in
	 * sync with the active dashboard.
	 *
	 * @param {string} uuid UUID of the dashboard to resolve.
	 * @return {Promise} Axios response resolving to `{path: string}`. An
	 *   empty path is valid — the dashboard has no slug and therefore no
	 *   addressable URL.
	 * @spec openspec/specs/dashboard-deeplinking/spec.md#requirement-req-ddl-003-canonical-path-round-trip
	 */
	getDashboardPath(uuid) {
		return axios.get(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/path`,
		)
	},

	// Sharing endpoints

	/**
	 * List the shares currently attached to a dashboard.
	 *
	 * @param {number|string} dashboardId Numeric id of the dashboard.
	 * @return {Promise} Axios response resolving to the share list.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	listShares(dashboardId) {
		return axios.get(`${baseUrl}/api/dashboard/${dashboardId}/shares`)
	},

	/**
	 * Replace a dashboard's entire share list in one call.
	 *
	 * @param {number|string} dashboardId Numeric id of the dashboard.
	 * @param {Array<object>} shares Full desired share set; any existing
	 *   share absent from this array is removed.
	 * @return {Promise} Axios response resolving to the stored share list.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	replaceShares(dashboardId, shares) {
		return axios.put(`${baseUrl}/api/dashboard/${dashboardId}/shares`, {
			shares,
		})
	},

	/**
	 * Search users and groups eligible to receive a dashboard share.
	 *
	 * @param {string} query Free-text search term typed by the user.
	 * @return {Promise} Axios response resolving to matching sharees.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	searchSharees(query) {
		return axios.get(`${baseUrl}/api/sharees`, { params: { query } })
	},

	// Widget endpoints
	getAvailableWidgets() {
		return axios.get(`${baseUrl}/api/widgets`)
	},

	/**
	 * Fetch items for a list of Nextcloud widget IDs (REQ-WDG-021).
	 * The limit parameter is passed explicitly so callers can rely on the
	 * URL including `limit=<n>` regardless of server-side defaults.
	 *
	 * @param {string[]} widgetIds Widget IDs to fetch items for.
	 * @param {number} limit Maximum items per widget (default 7 per REQ-WDG-021).
	 * @return {Promise} Axios response promise.
	 *
	 * @spec openspec/changes/nc-dashboard-widget-proxy/specs/widgets/spec.md#req-wdg-021
	 */
	getWidgetItems(widgetIds, limit = 7) {
		const params = new URLSearchParams()
		widgetIds.forEach((id) => params.append('widgets[]', id))
		params.append('limit', String(limit))
		return axios.get(`${baseUrl}/api/widgets/items?${params.toString()}`)
	},

	/**
	 * List the current user's calendars for the calendar widget's config-form
	 * picker (REQ-CAL-002).
	 *
	 * @return {Promise} resolves to `{ calendars: [{key, name, color}] }`.
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	getCalendarWidgetCalendars() {
		return axios.get(`${baseUrl}/api/widgets/calendar/calendars`)
	},

	/**
	 * Place a widget on a dashboard.
	 *
	 * @param {number|string} dashboardId Numeric id of the target dashboard.
	 * @param {object} data Placement payload (widget type, grid geometry,
	 *   content, …).
	 * @return {Promise} Axios response resolving to the created placement.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	addWidget(dashboardId, data) {
		return axios.post(`${baseUrl}/api/dashboard/${dashboardId}/widgets`, data)
	},

	/**
	 * Place a launcher tile on a dashboard.
	 *
	 * @param {number|string} dashboardId Numeric id of the target dashboard.
	 * @param {object} data Tile payload (title, icon, link target, colours, …).
	 * @return {Promise} Axios response resolving to the created tile placement.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	addTile(dashboardId, data) {
		return axios.post(`${baseUrl}/api/dashboard/${dashboardId}/tile`, data)
	},

	/**
	 * Import chosen browser bookmarks onto a dashboard as containers and tiles.
	 *
	 * @param {number|string} dashboardId Numeric id of the target dashboard.
	 * @param {{folders: Array<object>, bookmarks: Array<object>}} data The chosen folders and loose bookmarks.
	 * @return {Promise} Axios response with `{placements, skipped}`; 409 when the import does not fit the quota.
	 * @spec openspec/changes/launcher-bookmark-import/specs/tiles/spec.md
	 */
	importBookmarks(dashboardId, data) {
		return axios.post(`${baseUrl}/api/dashboard/${dashboardId}/tiles/import`, data)
	},

	/**
	 * The apps this server runs for the current user, to place as tiles.
	 *
	 * @return {Promise} Axios response resolving to `{ apps: [{ appId, name, href, icon }] }`.
	 * @spec openspec/changes/archive/2026-11-19-launcher-discover-server-services/specs/tiles/spec.md#requirement-the-add-flow-lists-the-apps-this-server-runs-for-the-user-req-disc-001
	 */
	discoverApps() {
		return axios.get(`${baseUrl}/api/tiles/discover`)
	},
	/**
	 * The services an administrator allowed for discovery that answered (REQ-TILE-044).
	 *
	 * @return {Promise} `{services: [{name, url, port, state, foundAt}]}`.
	 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-tiles-for-services-found-on-the-server-req-tile-044
	 */
	foundServices() {
		return axios.get(`${baseUrl}/api/tiles/found-services`)
	},


	/**
	 * The app catalogue entries the current user's groups may see.
	 *
	 * @return {Promise} Axios response resolving to `{ apps: [{ uuid, name, description, icon, iconType, linkType, linkValue }] }`.
	 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/specs/app-catalogue/spec.md#requirement-users-add-catalogue-apps-as-tiles-from-the-add-flow-req-acat-002
	 */
	catalogueApps() {
		return axios.get(`${baseUrl}/api/catalogue`)
	},

	/**
	 * Ask IT for an app the catalogue lacks.
	 *
	 * @param {{appName: string, purpose: string}} request The app and what it is needed for.
	 * @return {Promise} Axios response resolving to `{ request }`; a 429 carries `code: 'request_limit'`.
	 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/specs/app-catalogue/spec.md#requirement-users-can-ask-for-a-missing-app-req-acat-003
	 */
	requestCatalogueApp(request) {
		return axios.post(`${baseUrl}/api/catalogue/requests`, request)
	},

	/**
	 * Whether the server has a text-to-text assistant for the widget picker.
	 *
	 * @return {Promise} Axios response resolving to `{ available }`.
	 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
	 */
	widgetAssistant() {
		return axios.get(`${baseUrl}/api/widget-picker/assistant`)
	},

	/**
	 * Ask the assistant which offered widget fits a described need.
	 *
	 * @param {{need: string, cards: Array<{key: string, name: string, description: string}>}} request The need and the cards on offer.
	 * @return {Promise} Axios response resolving to `{ proposal: {key, name, reason}|null }`.
	 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
	 */
	proposeWidget(request) {
		return axios.post(`${baseUrl}/api/widget-picker/proposal`, request)
	},

	/**
	 * The office tile pack for the current user: a "New ..." tile per file
	 * creator the server's office apps register, and the enabled office apps.
	 *
	 * @return {Promise} Axios response resolving to `{ tiles: [{ title, linkType, linkValue, icon, iconType }] }`.
	 * @spec openspec/changes/integrations-office-tiles/specs/office-tiles/spec.md#requirement-the-add-flow-offers-an-office-tile-pack-built-from-what-the-server-has-req-oft-001
	 */
	officeTilePack() {
		return axios.get(`${baseUrl}/api/office-tiles`)
	},

	/**
	 * Create a file from an office app's blank template under a free name.
	 *
	 * @param {{creatorId: string, name: string, folder: string}} request The creator, the name without extension and the folder.
	 * @return {Promise} Axios response resolving to `{ fileId, path, url }`.
	 * @spec openspec/changes/integrations-office-tiles/specs/office-tiles/spec.md#requirement-a-new-tile-creates-a-real-document-and-never-overwrites-req-oft-002
	 */
	createOfficeFile(request) {
		return axios.post(`${baseUrl}/api/office-tiles/create`, request)
	},

	/**
	 * Update an existing widget placement.
	 *
	 * @param {number|string} placementId Id of the placement to update.
	 * @param {object} data Changed placement fields (geometry, content, …).
	 * @return {Promise} Axios response resolving to the updated placement.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	updateWidgetPlacement(placementId, data) {
		return axios.put(`${baseUrl}/api/widgets/${placementId}`, data)
	},

	/**
	 * Remove a widget placement from its dashboard.
	 *
	 * @param {number|string} placementId Id of the placement to remove.
	 * @return {Promise} Axios response for the delete call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	removeWidget(placementId) {
		return axios.delete(`${baseUrl}/api/widgets/${placementId}`)
	},

	// Conditional rules endpoints

	/**
	 * List the conditional-visibility rules attached to a placement.
	 *
	 * @param {number|string} placementId Id of the placement to inspect.
	 * @return {Promise} Axios response resolving to `{rules: [...]}`.
	 */
	getWidgetRules(placementId) {
		return axios.get(`${baseUrl}/api/widgets/${placementId}/rules`)
	},

	/**
	 * Attach a new conditional-visibility rule to a placement.
	 *
	 * @param {number|string} placementId Id of the placement to rule on.
	 * @param {object} data Rule payload (`ruleType`, `ruleConfig`, `isInclude`).
	 * @return {Promise} Axios response resolving to the created rule.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	addWidgetRule(placementId, data) {
		return axios.post(`${baseUrl}/api/widgets/${placementId}/rules`, data)
	},

	/**
	 * Delete a conditional-visibility rule.
	 *
	 * @param {number|string} ruleId Id of the rule to delete.
	 * @return {Promise} Axios response for the delete call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	deleteRule(ruleId) {
		return axios.delete(`${baseUrl}/api/rules/${ruleId}`)
	},

	/**
	 * Edit an existing conditional-visibility rule through the UI
	 * (REQ-CVUI-001).
	 *
	 * @param {number|string} ruleId Id of the rule to update.
	 * @param {object} data Only the changed field(s) — `ruleType`,
	 *   `ruleConfig` and/or `isInclude`; the backend preserves the rest.
	 * @return {Promise} Axios response resolving to the updated rule.
	 * @spec openspec/specs/conditional-visibility-editor/spec.md#requirement-req-cvui-001-rule-builder-in-placement-settings
	 */
	updateRule(ruleId, data) {
		return axios.put(`${baseUrl}/api/rules/${ruleId}`, data)
	},

	/**
	 * Read-only, non-persisting "preview as audience/date" evaluation
	 * (REQ-CVUI-004/005). Runs the SAME evaluation pipeline used at render
	 * time, so a preview result always matches live behaviour.
	 *
	 * @param {object} data `{rules, context}` — the in-editor rule set plus
	 *   the hypothetical audience/date to evaluate it against.
	 * @return {Promise} Axios response resolving to the visibility verdict
	 *   and the matched include/exclude rule ids.
	 * @spec openspec/specs/conditional-visibility-editor/spec.md#requirement-req-cvui-005-preview-endpoint-reuses-the-render-time-evaluation-path-and-never-persists
	 */
	previewVisibility(data) {
		return axios.post(`${baseUrl}/api/visibility/preview`, data)
	},

	// Admin conditional-visibility overview (Beheer ▸ Versioning & Audit).
	/** @spec openspec/specs/conditional-visibility/spec.md */
	getAdminWidgetsWithRules() {
		return axios.get(`${baseUrl}/api/admin/widgets/with-rules`)
	},

	// Operations tab — Prometheus metrics + health (prometheus-metrics spec).
	/** @spec openspec/specs/prometheus-metrics/spec.md */
	getMetrics() {
		return axios.get(`${baseUrl}/api/metrics`, { responseType: 'text' })
	},

	/** @spec openspec/specs/prometheus-metrics/spec.md */
	getHealth() {
		return axios.get(`${baseUrl}/api/health`)
	},

	// Admin endpoints
	getAdminTemplates() {
		return axios.get(`${baseUrl}/api/admin/templates`)
	},

	/**
	 * List the templates LaunchPad ships with, and whether each is installed.
	 *
	 * @return {Promise} Axios response resolving to the shipped templates.
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-018
	 */
	getShippedTemplates() {
		return axios.get(`${baseUrl}/api/admin/templates/shipped`)
	},

	/**
	 * Add a shipped template as an admin template.
	 *
	 * @param {string} id Shipped template id, for example `mijn-werkdag`.
	 * @return {Promise} Axios response resolving to the installed template.
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-018
	 */
	installShippedTemplate(id) {
		return axios.post(`${baseUrl}/api/admin/templates/shipped/${id}/install`)
	},

	/**
	 * Update an installed shipped template to the version LaunchPad ships
	 * now, in place. With `dryRun` the server only reports what would change.
	 *
	 * @param {string} id Shipped template id, for example `mijn-werkdag`.
	 * @param {object} [options] Call options.
	 * @param {boolean} [options.dryRun] Report the changes, write nothing.
	 * @return {Promise} Axios response resolving to the widgets added,
	 *   removed and changed.
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-020
	 */
	updateShippedTemplate(id, { dryRun = false } = {}) {
		return axios.post(`${baseUrl}/api/admin/templates/shipped/${id}/update`, {
			dryRun,
		})
	},

	/**
	 * Create an admin dashboard template.
	 *
	 * @param {object} data Template attributes (name, layout, widgets, …).
	 * @return {Promise} Axios response resolving to the created template.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	createAdminTemplate(data) {
		return axios.post(`${baseUrl}/api/admin/templates`, data)
	},

	/**
	 * Update an admin dashboard template.
	 *
	 * @param {number|string} id Numeric id of the template to update.
	 * @param {object} data Changed template attributes.
	 * @return {Promise} Axios response resolving to the updated template.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	updateAdminTemplate(id, data) {
		return axios.put(`${baseUrl}/api/admin/templates/${id}`, data)
	},

	/**
	 * Delete an admin dashboard template.
	 *
	 * @param {number|string} id Numeric id of the template to delete.
	 * @return {Promise} Axios response for the delete call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	deleteAdminTemplate(id) {
		return axios.delete(`${baseUrl}/api/admin/templates/${id}`)
	},

	/**
	 * Push a template's current layout to the copies users already hold.
	 *
	 * @param {number|string} id Numeric id of the template to re-sync.
	 * @param {object} options Re-sync options.
	 * @param {string} options.strategy `overwrite` replaces each copy's
	 *   layout; `merge` keeps user-added widgets.
	 * @param {boolean} options.dryRun When true the backend reports what
	 *   WOULD change without writing anything.
	 * @return {Promise} Axios response resolving to the affected-copy plan.
	 * @spec openspec/specs/admin-templates/spec.md
	 */
	resyncAdminTemplate(id, { strategy, dryRun }) {
		return axios.post(`${baseUrl}/api/admin/templates/${id}/resync`, {
			strategy,
			dryRun,
		})
	},

	/**
	 * Read the admin settings. Callers that ask while a read is in flight
	 * share that read, so a tab whose sections each need the settings sends
	 * one request; a call after it settled reads afresh.
	 *
	 * @return {Promise} Axios response resolving to the admin settings.
	 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/tasks.md
	 */
	getAdminSettings() {
		if (adminSettingsRead === null) {
			adminSettingsRead = axios.get(`${baseUrl}/api/admin/settings`)
				.finally(() => {
					adminSettingsRead = null
				})
		}
		return adminSettingsRead
	},

	/**
	 * Read the public start page: whether it is on, the chosen link, whether
	 * it can be shown and why not, and the links that may be chosen.
	 * Admin-only on the server (sharing-public-start-page REQ-PSP-001).
	 *
	 * @return {Promise} Axios response resolving to
	 *   `{ enabled, token, active, reason, candidates }`.
	 */
	getPublicStart() {
		return axios.get(`${baseUrl}/api/admin/public-start`)
	},

	/**
	 * Choose the public start page's link and switch it on or off. Admin-only
	 * on the server; a link with a password or a past expiry answers 400
	 * (sharing-public-start-page REQ-PSP-001).
	 *
	 * @param {{enabled: boolean, token: string}} data The choice.
	 * @return {Promise} The axios response, the new status.
	 */
	updatePublicStart(data) {
		return axios.put(`${baseUrl}/api/admin/public-start`, data)
	},

	/**
	 * Read the external hosts image widgets may load pictures from.
	 * Admin-only on the server (REQ-IMG-006).
	 *
	 * @return {Promise} Axios response resolving to `{ hosts }`.
	 * @spec openspec/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
	 */
	getImageHosts() {
		return axios.get(`${baseUrl}/api/admin/image-hosts`)
	},

	/**
	 * Replace the image host allow-list. Admin-only on the server; an entry
	 * that is not a bare host name answers 400 with `{ message }` (REQ-IMG-006).
	 *
	 * @param {string[]} hosts The host names.
	 * @return {Promise} Axios response resolving to the stored `{ hosts }`.
	 * @spec openspec/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
	 */
	updateImageHosts(hosts) {
		return axios.put(`${baseUrl}/api/admin/image-hosts`, { hosts })
	},

	/**
	 * Read the allowed websites, each `{host, embed, fetch}`. Admin-only on
	 * the server (REQ-ASET-021).
	 *
	 * @return {Promise} Axios response resolving to `{ sites }`.
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 */
	getAllowedSites() {
		return axios.get(`${baseUrl}/api/admin/allowed-sites`)
	},

	/**
	 * Replace the allowed websites. Admin-only on the server; an entry that is
	 * not a host, or has no purpose, answers 400 with `{ message }` (REQ-ASET-021).
	 *
	 * @param {Array<{host: string, embed: boolean, fetch: boolean}>} sites The sites.
	 * @param {string} [mode] `all`, `none` or `list`; left out keeps the stored mode.
	 * @return {Promise} Axios response resolving to the stored `{ mode, sites }`.
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 * @spec openspec/changes/admin-security-tab/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-behind-a-mode-req-aset-021
	 */
	updateAllowedSites(sites, mode) {
		return axios.put(`${baseUrl}/api/admin/allowed-sites`, mode ? { sites, mode } : { sites })
	},
	/**
	 * The services an administrator allowed for discovery (REQ-TILE-044).
	 *
	 * @return {Promise} `{services: [{name, url}]}`.
	 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-tiles-for-services-found-on-the-server-req-tile-044
	 */
	getDiscoverableServices() {
		return axios.get(`${baseUrl}/api/admin/discoverable-services`)
	},

	/**
	 * Replace the services an administrator allowed for discovery.
	 *
	 * @param {Array<{name: string, url: string}>} services The services.
	 * @return {Promise} `{services}` as stored, or 400 `{message}`.
	 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-tiles-for-services-found-on-the-server-req-tile-044
	 */
	updateDiscoverableServices(services) {
		return axios.put(`${baseUrl}/api/admin/discoverable-services`, { services })
	},


	/**
	 * Read the dashboard registry connection. Admin-only on the server.
	 *
	 * The response never carries the token, only `tokenConfigured`.
	 *
	 * @return {Promise} Axios response resolving to
	 *   `{ registryUrl, registryRegister, tokenConfigured, available }`.
	 * @spec openspec/changes/store-plane-dashboard-sharing/specs/dashboard-store/spec.md#requirement-req-store-009-an-administrator-must-be-able-to-connect-a-registry-without-a-shell
	 */
	getStoreConfig() {
		return axios.get(`${baseUrl}/api/store/config`)
	},

	/**
	 * Write the dashboard registry connection. Admin-only on the server.
	 *
	 * Omit a key to leave it unchanged. Send `registryToken: ''` to clear the
	 * token; any other string replaces it.
	 *
	 * @param {object} data Any of `registryUrl`, `registryRegister`, `registryToken`.
	 * @return {Promise} Axios response resolving to the redacted connection.
	 * @spec openspec/changes/store-plane-dashboard-sharing/specs/dashboard-store/spec.md#requirement-req-store-009-an-administrator-must-be-able-to-connect-a-registry-without-a-shell
	 */
	updateStoreConfig(data) {
		return axios.put(`${baseUrl}/api/store/config`, data)
	},

	/**
	 * Persist changed instance-wide admin settings.
	 *
	 * @param {object} data Changed settings keys and their new values.
	 * @return {Promise} Axios response resolving to the stored settings.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	updateAdminSettings(data) {
		return axios.put(`${baseUrl}/api/admin/settings`, data)
	},

	/**
	 * Set who may share (`everyone`, `groups`, `none`) and whether public
	 * links may be created. Admin-only on the server; a partial patch.
	 *
	 * @param {{sharingAllowed?: string, publicLinksAllowed?: boolean}} data The policy fields to change.
	 * @return {Promise} The axios response.
	 * @spec openspec/changes/archive/2026-11-25-sharing-policy-board-sync/specs/dashboard-sharing/spec.md#requirement-administrators-can-stop-sharing-and-limit-public-links-req-share-015
	 */
	updateSharingPolicy(data) {
		return axios.put(`${baseUrl}/api/admin/sharing-policy`, data)
	},

	/**
	 * Set where a leaver's dashboards go: their manager or not, and the person
	 * otherwise ('' for nobody). Admin-only on the server.
	 *
	 * @param {{manager: boolean, fallbackUid: string}} data The handover.
	 * @return {Promise} The axios response.
	 * @spec openspec/changes/archive/2026-11-25-sharing-policy-board-sync/specs/dashboard-sharing/spec.md#requirement-administrators-choose-where-a-leavers-dashboards-go-req-share-016
	 */
	updateLeaverHandover(data) {
		return axios.put(`${baseUrl}/api/admin/leaver-handover`, data)
	},

	/**
	 * Read the administrator CSS for all of LaunchPad. Admin-only on the server.
	 *
	 * @return {Promise} Axios response resolving to `{ customCss }`.
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	getCustomCss() {
		return axios.get(`${baseUrl}/api/admin/custom-css`)
	},

	/**
	 * Save the administrator CSS for all of LaunchPad; the server cleans and scopes it.
	 *
	 * @param {string} customCss The CSS; '' clears it.
	 * @return {Promise} Axios response resolving to `{ customCss, removed }`.
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	updateCustomCss(customCss) {
		return axios.put(`${baseUrl}/api/admin/custom-css`, { customCss })
	},

	// Admin group-priority order (REQ-ASET-012/013/014).
	// Both endpoints are admin-only on the server side; the UI gates
	// rendering of the section behind the same admin check.
	getAdminGroups() {
		return axios.get(`${baseUrl}/api/admin/groups`)
	},

	/**
	 * Persist the admin group-priority order (REQ-ASET-012/013/014).
	 *
	 * @param {string[]} groups Nextcloud group ids in priority order; the
	 *   first entry wins when a user belongs to several groups.
	 * @return {Promise} Axios response resolving to the stored order.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	updateAdminGroupOrder(groups) {
		return axios.post(`${baseUrl}/api/admin/groups`, { groups })
	},

	// ADR-023 action-authorization matrix. Both endpoints are admin-only
	// on the server side via #[AuthorizedAdminSetting]; the UI gates the
	// section behind the same admin check.
	getActionMatrix() {
		return axios.get(`${baseUrl}/api/admin/action-matrix`)
	},

	/**
	 * Persist the ADR-023 action-authorization matrix. Admin-only on the
	 * server via `#[AuthorizedAdminSetting]`.
	 *
	 * @param {object} matrix Action-to-role permission map to store.
	 * @return {Promise} Axios response resolving to the stored matrix.
	 * @spec openspec/architecture/adr-023-action-authorization.md
	 */
	updateActionMatrix(matrix) {
		return axios.put(`${baseUrl}/api/admin/action-matrix`, { matrix })
	},

	// Setup wizard endpoints (REQ-WIZ-008, REQ-WIZ-009, REQ-WIZ-003).
	// All three are admin-only on the server side; the UI gates the
	// banner + modal behind the same check via `getSetupWizardState`.
	getSetupWizardState() {
		return axios.get(`${baseUrl}/api/admin/setup-wizard/state`)
	},

	/** @spec openspec/specs/dashboards/spec.md */
	completeSetupWizard() {
		return axios.post(`${baseUrl}/api/admin/setup-wizard/complete`)
	},

	/**
	 * Export dashboards as a downloadable archive (REQ-EXIM-002..004).
	 * Requires Nextcloud-admin, gated server-side; the admin UI renders the
	 * control behind the same check.
	 *
	 * @param {object} [options] Export options.
	 * @param {string} [options.scope] `site` exports everything; any other
	 *   scope narrows the export.
	 * @param {string|null} [options.dashboardUuid] Restrict the export to a
	 *   single dashboard; omitted when exporting the whole scope.
	 * @return {Promise} Axios response whose `data` is the archive Blob.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	exportDashboards({ scope = 'site', dashboardUuid = null } = {}) {
		const params = { scope }
		if (dashboardUuid) {
			params.dashboardUuid = dashboardUuid
		}
		return axios.post(`${baseUrl}/api/admin/export`, null, {
			params,
			responseType: 'blob',
		})
	},

	/**
	 * Import dashboards from a previously exported archive
	 * (REQ-EXIM-002..004). Admin-only, gated server-side.
	 *
	 * @param {File} file Archive selected in the admin UI, sent multipart.
	 * @param {object} [options] Import options.
	 * @param {boolean} [options.preserveUuids] Keep the UUIDs recorded in the
	 *   archive instead of minting fresh ones — used when round-tripping a
	 *   dashboard back onto the instance it came from.
	 * @return {Promise} Axios response resolving to the import summary.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	importDashboards(file, { preserveUuids = false } = {}) {
		const form = new FormData()
		form.append('file', file)
		return axios.post(`${baseUrl}/api/admin/import`, form, {
			params: { preserveUuids },
			headers: { 'Content-Type': 'multipart/form-data' },
		})
	},

	/**
	 * Preview a Confluence HTML export without touching the database
	 * (REQ-CFLI-001..012). Admin-only server-side.
	 *
	 * @param {File} file Confluence HTML export archive, sent multipart.
	 * @return {Promise} Axios response resolving to the parse preview.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	confluenceImportDryRun(file) {
		const form = new FormData()
		form.append('file', file)
		return axios.post(`${baseUrl}/api/admin/import/confluence/dry-run`, form, {
			headers: { 'Content-Type': 'multipart/form-data' },
		})
	},

	/**
	 * Import a Confluence HTML export, creating one LaunchPad dashboard per
	 * Confluence page (REQ-CFLI-001..012). Admin-only server-side.
	 *
	 * @param {File} file Confluence HTML export archive, sent multipart.
	 * @param {object} [options] Import options.
	 * @param {string|null} [options.parentUuid] Dashboard to nest the
	 *   imported tree under; omitted imports at the top level.
	 * @return {Promise} Axios response resolving to the import summary.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	confluenceImport(file, { parentUuid = null } = {}) {
		const form = new FormData()
		form.append('file', file)
		const params = {}
		if (parentUuid) {
			params.parentUuid = parentUuid
		}
		return axios.post(`${baseUrl}/api/admin/import/confluence`, form, {
			params,
			headers: { 'Content-Type': 'multipart/form-data' },
		})
	},

	/**
	 * Language versions of a dashboard, for its owner (REQ-DASH-038).
	 *
	 * @param {string} uuid Dashboard UUID.
	 * @return {Promise} Axios response resolving to `{translations: [...]}`.
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	listTranslations(uuid) {
		return axios.get(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/translations`,
		)
	},

	/**
	 * Add a language version, blank or copied from another language.
	 *
	 * @param {string} uuid Dashboard UUID.
	 * @param {object} body `{languageCode, name?, description?, copyFrom?}`.
	 * @return {Promise} Axios response (201) with the new variant.
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	createTranslation(uuid, body) {
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/translations`,
			body,
		)
	},

	/**
	 * Change a language version's name or description.
	 *
	 * @param {string} uuid Dashboard UUID.
	 * @param {string} lang Language code.
	 * @param {object} body `{name?, description?}`.
	 * @return {Promise} Axios response with the variant.
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	updateTranslation(uuid, lang, body) {
		return axios.put(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/translations/${encodeURIComponent(lang)}`,
			body,
		)
	},

	/**
	 * Delete a language version that is not the primary or the only one.
	 *
	 * @param {string} uuid Dashboard UUID.
	 * @param {string} lang Language code.
	 * @return {Promise} Axios response.
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	deleteTranslation(uuid, lang) {
		return axios.delete(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/translations/${encodeURIComponent(lang)}`,
		)
	},

	/**
	 * Make a language version the primary one.
	 *
	 * @param {string} uuid Dashboard UUID.
	 * @param {string} lang Language code.
	 * @return {Promise} Axios response.
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	setPrimaryTranslation(uuid, lang) {
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/translations/${encodeURIComponent(lang)}/set-primary`,
		)
	},

	/**
	 * The dashboard in the reader's language (REQ-DASH-039).
	 *
	 * @param {string} uuid Dashboard UUID.
	 * @return {Promise} Axios response `{dashboard, translation, currentLanguage, isFallback, availableLanguages}`.
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	getResolvedDashboard(uuid) {
		return axios.get(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/resolved`,
		)
	},

	/**
	 * Detail field definitions, readable by any logged-in user.
	 *
	 * @return {Promise} Axios response `{fields: [...]}`.
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	getMetadataFieldDefinitions() {
		return axios.get(`${baseUrl}/api/metadata-fields`)
	},

	/**
	 * Create a detail field (administrators).
	 *
	 * @param {object} field `{key, label, type, options?, required?, sortOrder?}`.
	 * @return {Promise} Axios response (201) with the field.
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	createMetadataField(field) {
		return axios.post(`${baseUrl}/api/admin/metadata-fields`, field)
	},

	/**
	 * Change a detail field (administrators).
	 *
	 * @param {number} id Field id.
	 * @param {object} field Changed attributes.
	 * @return {Promise} Axios response with the field.
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	updateMetadataField(id, field) {
		return axios.put(
			`${baseUrl}/api/admin/metadata-fields/${encodeURIComponent(id)}`,
			field,
		)
	},

	/**
	 * Delete a detail field (administrators).
	 *
	 * @param {number} id Field id.
	 * @return {Promise} Axios response.
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	deleteMetadataField(id) {
		return axios.delete(
			`${baseUrl}/api/admin/metadata-fields/${encodeURIComponent(id)}`,
		)
	},

	// Dashboard metadata-fields admin CRUD (REQ-MDFL-001..003).
	getMetadataFields() {
		return axios.get(`${baseUrl}/api/admin/metadata-fields`)
	},

	/**
	 * Read the metadata field values recorded against one dashboard.
	 *
	 * @param {string} uuid UUID of the dashboard whose metadata to read.
	 * @return {Promise} Axios response resolving to the field/value map.
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md#requirement-dashboard-metadata-read-req-mdfl-004
	 */
	getDashboardMetadata(uuid) {
		return axios.get(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/metadata`,
		)
	},

	/**
	 * Write a dashboard's metadata-field values
	 * (REQ-MDFL-004..006, REQ-MDFL-008).
	 *
	 * @param {string} uuid UUID of the dashboard to annotate.
	 * @param {object} metadata Field-key to value map.
	 * @return {Promise} Axios response resolving to the stored metadata.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	updateDashboardMetadata(uuid, metadata) {
		return axios.put(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/metadata`,
			{ metadata },
		)
	},

	// Org-wide navigation editor (REQ-ONAV-001..012). The GET endpoint
	// is accessible to any logged-in user (the backend filters the tree
	// by group visibility); the PUT endpoint is admin-only on the
	// server. The position endpoints follow the same pattern. The lang
	// query parameter selects which per-language JSON file is read or
	// written; defaults to 'nl' on the backend.
	getOrgNavigation(lang = 'nl') {
		return axios.get(`${baseUrl}/api/admin/org-navigation`, { params: { lang } })
	},

	/**
	 * Read the whole org-navigation tree for the editor, nodes in groups the
	 * administrator is not in included, so its Save never drops them.
	 * Administrators only on the server.
	 *
	 * @param {string} [lang] Which per-language tree to read.
	 * @return {Promise} Axios response resolving to `{tree, language}`.
	 * @spec openspec/specs/navigation-editor-org/spec.md#requirement-req-onav-007-admin-editor
	 */
	getEditableOrgNavigation(lang = 'nl') {
		return axios.get(`${baseUrl}/api/admin/org-navigation/editor`, { params: { lang } })
	},

	/**
	 * Replace the org-wide navigation tree for one language
	 * (REQ-ONAV-001..012). Admin-only server-side.
	 *
	 * @param {Array<object>} tree Nested navigation entries to store.
	 * @param {string} [lang] Which per-language JSON file to write.
	 * @return {Promise} Axios response resolving to the stored tree.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	updateOrgNavigation(tree, lang = 'nl') {
		return axios.put(
			`${baseUrl}/api/admin/org-navigation`,
			{ tree },
			{ params: { lang } },
		)
	},

	getOrgNavigationPosition() {
		return axios.get(`${baseUrl}/api/admin/org-navigation/position`)
	},

	/**
	 * Set where the org navigation rail is rendered (REQ-ONAV-001..012).
	 *
	 * @param {string} position Placement keyword for the rail.
	 * @return {Promise} Axios response resolving to the stored position.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	updateOrgNavigationPosition(position) {
		return axios.put(`${baseUrl}/api/admin/org-navigation/position`, {
			position,
		})
	},

	// Dashboard bulk operations (REQ-BULK-001..011). All four endpoints
	// are admin-only on the server side; the UI gates the controls behind
	// the same admin check. Each accepts `dryRun` to preview outcomes
	// without mutating the database, and returns
	// `{deletedCount|movedCount|updatedCount|reindexedCount, skippedCount, errors, dryRun}`
	// (or the `wouldX` variants in dry-run mode).

	/**
	 * Delete many dashboards in one call (REQ-BULK-001..011).
	 *
	 * @param {string[]} dashboardUuids UUIDs of the dashboards to delete.
	 * @param {object} [options] Bulk options.
	 * @param {boolean} [options.dryRun] Preview the outcome without deleting.
	 * @param {boolean} [options.cascade] Also delete nested child dashboards.
	 * @return {Promise} Axios response resolving to the bulk-result envelope.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	bulkDeleteDashboards(dashboardUuids, { dryRun = false, cascade = false } = {}) {
		return axios.post(`${baseUrl}/api/admin/dashboards/bulk-delete`, {
			dashboardUuids,
			dryRun,
			cascade,
		})
	},

	/**
	 * Re-parent many dashboards in one call (REQ-BULK-001..011).
	 *
	 * @param {string[]} dashboardUuids UUIDs of the dashboards to move.
	 * @param {string|null} parentUuid New parent dashboard UUID; null moves
	 *   them to the top level.
	 * @param {object} [options] Bulk options.
	 * @param {boolean} [options.dryRun] Preview the outcome without moving.
	 * @return {Promise} Axios response resolving to the bulk-result envelope.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	bulkMoveDashboards(dashboardUuids, parentUuid, { dryRun = false } = {}) {
		return axios.post(`${baseUrl}/api/admin/dashboards/bulk-move`, {
			dashboardUuids,
			parentUuid,
			dryRun,
		})
	},

	/**
	 * Change the publication status of many dashboards in one call
	 * (REQ-BULK-001..011).
	 *
	 * @param {string[]} dashboardUuids UUIDs of the dashboards to update.
	 * @param {string} publicationStatus Target status — `draft`,
	 *   `published` or `scheduled`.
	 * @param {object} [options] Bulk options.
	 * @param {string|null} [options.publishAt] ISO-8601 timestamp, required
	 *   when the target status is `scheduled`.
	 * @param {boolean} [options.dryRun] Preview the outcome without writing.
	 * @return {Promise} Axios response resolving to the bulk-result envelope.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	bulkStatusDashboards(
		dashboardUuids,
		publicationStatus,
		{ publishAt = null, dryRun = false } = {},
	) {
		return axios.post(`${baseUrl}/api/admin/dashboards/bulk-status`, {
			dashboardUuids,
			publicationStatus,
			publishAt,
			dryRun,
		})
	},

	/**
	 * Rebuild the search index for many dashboards in one call
	 * (REQ-BULK-001..011).
	 *
	 * @param {string[]} dashboardUuids UUIDs of the dashboards to reindex.
	 * @param {object} [options] Bulk options.
	 * @param {boolean} [options.dryRun] Report what would be reindexed only.
	 * @return {Promise} Axios response resolving to the bulk-result envelope.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	bulkReindexDashboards(dashboardUuids, { dryRun = false } = {}) {
		return axios.post(`${baseUrl}/api/admin/dashboards/bulk-reindex`, {
			dashboardUuids,
			dryRun,
		})
	},

	// Demo showcase install / list / uninstall (REQ-DEMO-002..006).
	// All three endpoints are admin-only on the server side; the UI
	// only renders the controls behind the same admin check.
	/** @spec openspec/specs/dashboards/spec.md */
	listDemoShowcases() {
		return axios.get(`${baseUrl}/api/admin/demo-showcases`)
	},

	/**
	 * Install a demo showcase bundle (REQ-DEMO-002..006). Admin-only.
	 *
	 * @param {string} id Identifier of the showcase to install.
	 * @param {object} [options] Install options.
	 * @param {string} [options.lang] Language variant to install.
	 * @param {boolean} [options.force] Reinstall even when already present.
	 * @return {Promise} Axios response resolving to the install summary.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	installDemoShowcase(id, { lang = 'nl', force = false } = {}) {
		const params = { lang }
		if (force) {
			params.force = true
		}
		return axios.post(
			`${baseUrl}/api/admin/demo-showcases/${encodeURIComponent(id)}/install`,
			null,
			{ params },
		)
	},

	/**
	 * Remove a previously installed demo showcase (REQ-DEMO-002..006).
	 *
	 * @param {string} id Identifier of the showcase to uninstall.
	 * @return {Promise} Axios response for the uninstall call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	uninstallDemoShowcase(id) {
		return axios.delete(
			`${baseUrl}/api/admin/demo-showcases/${encodeURIComponent(id)}`,
		)
	},

	/**
	 * Give a Nextcloud group the LaunchPad admin role (REQ-WIZ-006). Admin-only.
	 *
	 * @param {string} groupId The group id.
	 * @return {Promise} Axios response resolving to the created assignment.
	 * @spec openspec/specs/setup-wizard/spec.md#req-wiz-006
	 */
	assignAdminRoleToGroup(groupId) {
		return axios.post(`${baseUrl}/api/admin/roles`, { groupId, role: 'admin' })
	},

	// Tile endpoints
	getTiles() {
		return axios.get(`${baseUrl}/api/tiles`)
	},

	/**
	 * Create a reusable launcher tile.
	 *
	 * @param {object} data Tile attributes (title, icon, link target, …).
	 * @return {Promise} Axios response resolving to the created tile.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	createTile(data) {
		return axios.post(`${baseUrl}/api/tiles`, data)
	},

	/**
	 * Update a reusable launcher tile.
	 *
	 * @param {number|string} id Numeric id of the tile to update.
	 * @param {object} data Changed tile attributes.
	 * @return {Promise} Axios response resolving to the updated tile.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	updateTile(id, data) {
		return axios.put(`${baseUrl}/api/tiles/${id}`, data)
	},

	/**
	 * Delete a reusable launcher tile.
	 *
	 * @param {number|string} id Numeric id of the tile to delete.
	 * @return {Promise} Axios response for the delete call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	deleteTile(id) {
		return axios.delete(`${baseUrl}/api/tiles/${id}`)
	},

	// Dashboard reaction endpoints (REQ-RXN-001..004).

	/**
	 * Read the aggregated reaction summary for one dashboard.
	 *
	 * @param {string} uuid UUID of the dashboard whose reactions to read.
	 * @return {Promise} Axios response resolving to the per-emoji counts.
	 * @spec openspec/specs/dashboard-reactions/spec.md#requirement-req-rxn-003-get-reactions-summary
	 */
	getDashboardReactions(uuid) {
		return axios.get(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/reactions`,
		)
	},

	/**
	 * Add the calling user's emoji reaction to a dashboard (REQ-RXN-001..004).
	 *
	 * @param {string} uuid UUID of the dashboard being reacted to.
	 * @param {string} emoji The reaction emoji.
	 * @return {Promise} Axios response resolving to the updated reaction set.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	addDashboardReaction(uuid, emoji) {
		return axios.post(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/reactions`,
			{ emoji },
		)
	},

	/**
	 * Withdraw the calling user's emoji reaction (REQ-RXN-001..004).
	 *
	 * @param {string} uuid UUID of the dashboard to un-react to.
	 * @param {string} emoji The reaction emoji to withdraw.
	 * @return {Promise} Axios response for the delete call.
	 * @spec openspec/specs/dashboards/spec.md
	 */
	/**
	 * Who reacted with one emoji, first page (REQ-RXN-004).
	 *
	 * @param {string} uuid Dashboard UUID.
	 * @param {string} emoji The emoji.
	 * @return {Promise} Axios response with `{reactors, total, ...}`.
	 * @spec openspec/specs/dashboard-reactions/spec.md
	 */
	getDashboardReactors(uuid, emoji) {
		return axios.get(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/reactions/${encodeURIComponent(emoji)}/users`,
		)
	},

	removeDashboardReaction(uuid, emoji) {
		return axios.delete(
			`${baseUrl}/api/dashboards/${encodeURIComponent(uuid)}/reactions/${encodeURIComponent(emoji)}`,
		)
	},

	// Mandatory-read acknowledgement endpoints (REQ-ACK-002..006).

	/**
	 * Record the current user's sign-off for an announcement. Idempotent
	 * server-side.
	 *
	 * @param {string} announcementKey Key identifying the announcement.
	 * @param {number} [contentVersion] Version of the text the user signed
	 *   off; a later version re-prompts them.
	 * @return {Promise} Axios response for the acknowledgement write.
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	acknowledge(announcementKey, contentVersion = 1) {
		return axios.post(`${baseUrl}/api/acknowledgements`, {
			announcementKey,
			contentVersion,
		})
	},

	/** @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md */
	getPendingAcknowledgements() {
		return axios.get(`${baseUrl}/api/acknowledgements/pending`)
	},

	/**
	 * Admin read-receipt report for one announcement — who has signed off
	 * and who is still outstanding (REQ-ACK-004).
	 *
	 * @param {string} announcementKey Key identifying the announcement.
	 * @return {Promise} Axios response resolving to the report payload.
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	getAcknowledgementReport(announcementKey) {
		return axios.get(
			`${baseUrl}/api/acknowledgements/report/${encodeURIComponent(announcementKey)}`,
		)
	},

	/**
	 * URL of the read-receipt CSV export (REQ-ACK-006). Returned as a plain
	 * string rather than fetched, so it can be used as an `<a href>` target
	 * and let the browser stream the DataDownloadResponse directly.
	 *
	 * @param {string} announcementKey Key identifying the announcement.
	 * @return {string} Download URL for the report CSV.
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	getAcknowledgementReportCsvUrl(announcementKey) {
		return `${baseUrl}/api/acknowledgements/report/${encodeURIComponent(announcementKey)}/csv`
	},
}
