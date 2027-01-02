/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The reader-text path of a placement's own menu action labels
 * (`content.menuActions`, widget-menu-actions). lib/widget-text-paths.json
 * lists the same path.
 *
 * @type {string}
 */
export const MENU_ACTION_TEXT_PATH = 'menuActions[].label'

/**
 * Give every registry entry with chrome the menu action labels as reader
 * texts, in place, and hand back the types the caller passed through.
 *
 * Assigned directly, as widgetRegistry.js does for the translated display
 * names: it is the same entry with one more reader text, not an override.
 *
 * @param {Record<string, object>} registry The shared widget registry, changed in place.
 * @param {string[]} types The types the caller goes on to use.
 * @return {string[]} The same types.
 * @spec openspec/changes/widget-menu-actions/specs/widget-texts-per-language/spec.md
 */
export function withMenuActionTexts(registry, types) {
	for (const [type, entry] of Object.entries(registry)) {
		if (entry) {
			registry[type] = entryWithMenuActionTexts(entry)
		}
	}
	return types
}

/**
 * A registry entry with the menu action labels among its reader texts; an
 * entry without chrome, or one that lists them already, is returned as it is.
 *
 * @param {object} entry The registry entry.
 * @return {object}
 */
export function entryWithMenuActionTexts(entry) {
	const declared = Array.isArray(entry.translatable) ? entry.translatable : []
	if (entry.noChrome === true || declared.includes(MENU_ACTION_TEXT_PATH)) {
		return entry
	}
	return { ...entry, translatable: [...declared, MENU_ACTION_TEXT_PATH] }
}
