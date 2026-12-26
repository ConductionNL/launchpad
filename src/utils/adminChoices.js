/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pickers for the admin dialogs that used to ask for raw group and widget
 * ids (#3467): groups and widgets are chosen from what exists, and an id a
 * stored row names that no longer exists stays listed by its id.
 *
 * @spec openspec/specs/admin-roles/spec.md
 */

import { api } from '../services/api.js'

/**
 * Read the groups an administrator may choose, as `{id, name}`.
 *
 * @return {Promise<Array<{id: string, name: string}>>} The groups; empty without an answer.
 * @spec openspec/specs/admin-roles/spec.md
 */
export async function loadGroupChoices() {
	try {
		const res = await api.getVisibilityGroups()
		const groups = res?.data?.groups
		return Array.isArray(groups)
			? groups
					.map((group) => ({
						id: String(group?.id ?? ''),
						name: String(group?.displayName || group?.id || ''),
					}))
					.filter((group) => group.id !== '')
			: []
	} catch {
		return []
	}
}

/**
 * Picker options `{id, label}` from `{id, name}` items, plus every selected
 * id the items do not hold, shown by its id.
 *
 * @param {Array<{id: string, name?: string}>} items The items to offer.
 * @param {string|string[]} [selected] The id or ids already chosen.
 * @return {Array<{id: string, label: string}>} The options, items first.
 * @spec openspec/specs/admin-roles/spec.md
 */
export function choiceOptions(items, selected = []) {
	const chosen = (Array.isArray(selected) ? selected : [selected]).filter(
		(id) => typeof id === 'string' && id !== '',
	)
	const options = new Map()
	for (const item of Array.isArray(items) ? items : []) {
		const id = String(item?.id ?? '')
		if (id !== '' && !options.has(id)) {
			options.set(id, { id, label: String(item?.name || id) })
		}
	}
	for (const id of chosen) {
		if (!options.has(id)) {
			options.set(id, { id, label: id })
		}
	}
	return [...options.values()]
}

/**
 * The option with this id.
 *
 * @param {Array<{id: string}>} options The options.
 * @param {string} id The id.
 * @return {object|null} The option, null when none matches.
 * @spec openspec/specs/admin-roles/spec.md
 */
export function choiceOption(options, id) {
	return options.find((option) => option.id === id) ?? null
}

/**
 * The options for a comma-separated list of ids.
 *
 * @param {Array<{id: string}>} options The options.
 * @param {string} csv The ids, comma separated.
 * @return {Array<object>} The matching options, in list order.
 * @spec openspec/specs/admin-roles/spec.md
 */
export function csvOptions(options, csv) {
	return csvIds(csv)
		.map((id) => choiceOption(options, id))
		.filter(Boolean)
}

/**
 * The ids of a comma-separated list, trimmed, without blanks.
 *
 * @param {string} csv The list.
 * @return {string[]} The ids.
 * @spec openspec/specs/admin-roles/spec.md
 */
export function csvIds(csv) {
	return String(csv ?? '')
		.split(',')
		.map((id) => id.trim())
		.filter((id) => id !== '')
}
