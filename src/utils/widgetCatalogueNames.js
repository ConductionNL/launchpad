/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The names of every widget an admin can allow or disallow per group (board
 * LpAdminRoles, 'Allowed widgets per group'): LaunchPad's own widget types
 * with their localised names, then the Nextcloud dashboard widgets with their
 * titles. The widget registry loads as its own chunk, so the admin settings
 * page does not wait for it before its first paint.
 */

import { api } from '../services/api.js'

/**
 * Read the widget catalogue as id and name pairs. A source that fails is
 * left out; the caller shows the ids it cannot name.
 *
 * @return {Promise<Array<{id: string, name: string}>>} The widgets, LaunchPad's first.
 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-001-feature-presence-visibility-by-role
 */
export async function loadWidgetCatalogueNames() {
	const [registry, available] = await Promise.allSettled([
		import('../constants/widgetRegistry.js'),
		api.getAvailableWidgets(),
	])
	return catalogueNames(
		registry.status === 'fulfilled' ? registry.value : null,
		available.status === 'fulfilled' ? available.value?.data : null,
	)
}

/**
 * Merge the registry's types and the Nextcloud widget list into one list,
 * one entry per id, the registry's name first.
 *
 * @param {{listWidgetTypes: function(): string[], getWidgetTypeEntry: function(string): ?{displayName: string}}|null} registry The widget registry module.
 * @param {Array<{id: string, title: string}>|null} ncWidgets The Nextcloud dashboard widgets.
 * @return {Array<{id: string, name: string}>} The widgets.
 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-001-feature-presence-visibility-by-role
 */
export function catalogueNames(registry, ncWidgets) {
	const byId = new Map()
	for (const widget of [...registryNames(registry), ...ncWidgetNames(ncWidgets)]) {
		if (!byId.has(widget.id)) {
			byId.set(widget.id, widget)
		}
	}
	return disambiguate([...byId.values()])
}

/**
 * LaunchPad's widget types with their localised names.
 *
 * @param {{listWidgetTypes: function(): string[], getWidgetTypeEntry: function(string): ?{displayName: string}}|null} registry The widget registry module.
 * @return {Array<{id: string, name: string}>} The widgets.
 */
function registryNames(registry) {
	if (!registry) {
		return []
	}
	return registry.listWidgetTypes().map((type) => ({
		id: type,
		name: registry.getWidgetTypeEntry(type)?.displayName || nameFromId(type),
	}))
}

/**
 * The Nextcloud dashboard widgets with their titles.
 *
 * @param {Array<{id: string, title: string}>|null} ncWidgets The widget list.
 * @return {Array<{id: string, name: string}>} The widgets.
 */
function ncWidgetNames(ncWidgets) {
	return (Array.isArray(ncWidgets) ? ncWidgets : [])
		.filter((widget) => widget && widget.id)
		.map((widget) => ({
			id: widget.id,
			name: widget.title || nameFromId(widget.id),
		}))
}

/**
 * A readable name for a widget id the catalogue cannot name: its words,
 * first letter capital ('stats-block' reads 'Stats block').
 *
 * @param {string} id The widget id.
 * @return {string} The name.
 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-001-feature-presence-visibility-by-role
 */
export function nameFromId(id) {
	const words = String(id)
		.replace(/[-_.]+/g, ' ')
		.trim()
	return words === '' ? String(id) : words.charAt(0).toUpperCase() + words.slice(1)
}

/**
 * Give widgets that share a name their id in brackets, so two 'News'
 * widgets (LaunchPad's and a Nextcloud app's) can be told apart.
 *
 * @param {Array<{id: string, name: string}>} widgets The widgets.
 * @return {Array<{id: string, name: string}>} The widgets with unique names.
 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-001-feature-presence-visibility-by-role
 */
export function disambiguate(widgets) {
	const counts = new Map()
	for (const widget of widgets) {
		counts.set(widget.name, (counts.get(widget.name) ?? 0) + 1)
	}
	return widgets.map((widget) =>
		counts.get(widget.name) > 1
			? { ...widget, name: `${widget.name} (${widget.id})` }
			: widget,
	)
}
