/*!
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { adminApi } from './apiClient/admin.js'
import { baseUrl } from './apiClient/base.js'
import { dashboardContentApi } from './apiClient/dashboardContent.js'
import { dashboardApi } from './apiClient/dashboards.js'
import { tileApi } from './apiClient/tiles.js'
import { widgetApi } from './apiClient/widgets.js'

/**
 * The launchpad REST client: one object with every endpoint, assembled from
 * the domain modules in src/services/apiClient/.
 */
export const api = {
	...dashboardApi,
	...widgetApi,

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
	...adminApi,
	...dashboardContentApi,
	...tileApi,
}
