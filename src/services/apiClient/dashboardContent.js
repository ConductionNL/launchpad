/*!
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { baseUrl } from './base.js'

/**
 * Dashboard import/export, translations, metadata, bulk operations, demo showcases and admin roles.
 * Merged into `api` by src/services/api.js; import `api` from there.
 */
export const dashboardContentApi = {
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

	/**
	 * Where the former organisation menu went: the former read answers 410
	 * Gone with the dashboard its Menu widget is on (menu-widget task 6).
	 *
	 * @return {Promise<{dashboardUuid: string, dashboardName: string, dashboardSlug: string}>} The dashboard, '' when none.
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-6
	 */
	async getOrgMenuDashboard() {
		const { data } = await axios.get(`${baseUrl}/api/admin/org-navigation`, {
			validateStatus: (status) => status === 410,
		})
		return {
			dashboardUuid: String(data?.dashboardUuid ?? ''),
			dashboardName: String(data?.dashboardName ?? ''),
			dashboardSlug: String(data?.dashboardSlug ?? ''),
		}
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
	 * Every role assignment (#3460, #3461). Admin-only.
	 *
	 * @return {Promise} Axios response resolving to `[{id, userId, groupId, role}]`.
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	listAdminRoles() {
		return axios.get(`${baseUrl}/api/admin/roles`)
	},

	/**
	 * Remove one role assignment (#3461). Admin-only.
	 *
	 * @param {number} id The assignment id.
	 * @return {Promise} Axios response (204).
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	deleteAdminRole(id) {
		return axios.delete(`${baseUrl}/api/admin/roles/${encodeURIComponent(id)}`)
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
}
