/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { baseUrl } from './base.js'

// The admin settings read in flight, shared by every caller that asks while
// it runs (the General tab mounts several sections that each read it).
let adminSettingsRead = null

/**
 * Admin settings, templates, groups, action matrix and the setup wizard.
 * Merged into `api` by src/services/api.js; import `api` from there.
 */
export const adminApi = {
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
	 * @param {boolean} [options.publishCopies] When true every changed copy
	 *   publishes its new version; otherwise each copy gets a draft.
	 * @return {Promise} Axios response resolving to the affected-copy plan.
	 * @spec openspec/specs/admin-templates/spec.md
	 */
	resyncAdminTemplate(id, { strategy, dryRun, publishCopies = false }) {
		return axios.post(`${baseUrl}/api/admin/templates/${id}/resync`, {
			strategy,
			dryRun,
			publishCopies,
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
			adminSettingsRead = axios
				.get(`${baseUrl}/api/admin/settings`)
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
	 * @spec openspec/specs/dashboard-public-share/spec.md
	 */
	updatePublicStart(data) {
		return axios.put(`${baseUrl}/api/admin/public-start`, data)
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
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-behind-a-mode-req-aset-021
	 */
	updateAllowedSites(sites, mode) {
		return axios.put(
			`${baseUrl}/api/admin/allowed-sites`,
			mode ? { sites, mode } : { sites },
		)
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
	 * Read the weather provider: its URL template and whether a key is set.
	 * Admin-only on the server; the key itself is never returned (#3790).
	 *
	 * @return {Promise<object>}
	 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
	 */
	getWeatherProvider() {
		return axios.get(`${baseUrl}/api/admin/weather-provider`)
	},

	/**
	 * Write the weather provider. An omitted key leaves that value alone;
	 * an empty string clears it.
	 *
	 * @param {{providerUrl?: string, apiKey?: string}} data The values to change.
	 * @return {Promise<object>}
	 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
	 */
	updateWeatherProvider(data) {
		return axios.put(`${baseUrl}/api/admin/weather-provider`, data)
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
	 * The groups a visibility rule may name: every group for an
	 * administrator, the caller's own groups for anyone else (#97).
	 *
	 * @return {Promise<object>} `{ data: { groups: [{id, displayName}] } }`.
	 * @spec openspec/specs/conditional-visibility-editor/spec.md#requirement-req-cvui-002-per-rule-row-editor-for-all-four-rule-types
	 */
	getVisibilityGroups() {
		return axios.get(`${baseUrl}/api/visibility/groups`)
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
}
