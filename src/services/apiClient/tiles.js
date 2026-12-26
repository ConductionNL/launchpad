/*!
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { baseUrl } from './base.js'

/**
 * Tiles, reactions and mandatory-read acknowledgements.
 * Merged into `api` by src/services/api.js; import `api` from there.
 */
export const tileApi = {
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

	/**
	 * Withdraw the user's reaction with one emoji (REQ-RXN-001..004).
	 *
	 * @param {string} uuid Dashboard UUID.
	 * @param {string} emoji The reaction emoji to withdraw.
	 * @return {Promise} Axios response for the delete call.
	 * @spec openspec/specs/dashboard-reactions/spec.md
	 */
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
