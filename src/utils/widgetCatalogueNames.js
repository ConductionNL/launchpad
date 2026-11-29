/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The names of every widget an admin can allow or disallow per group (board
 * LpBeheerRollen, 'Allowed widgets per group'): LaunchPad's own widget types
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
	if (registry) {
		for (const type of registry.listWidgetTypes()) {
			const entry = registry.getWidgetTypeEntry(type)
			byId.set(type, { id: type, name: entry?.displayName || type })
		}
	}
	for (const widget of Array.isArray(ncWidgets) ? ncWidgets : []) {
		if (widget && widget.id && !byId.has(widget.id)) {
			byId.set(widget.id, { id: widget.id, name: widget.title || widget.id })
		}
	}
	return [...byId.values()]
}
