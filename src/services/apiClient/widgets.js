/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { baseUrl } from './base.js'

/**
 * Sharing, widgets, placements, conditional rules and operations endpoints.
 * Merged into `api` by src/services/api.js; import `api` from there.
 */
export const widgetApi = {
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
		return axios.post(
			`${baseUrl}/api/dashboard/${dashboardId}/tiles/import`,
			data,
		)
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

	getAdminHealth() {
		return axios.get(`${baseUrl}/api/admin/health`)
	},
}
