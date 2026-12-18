/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The numbers on the admin settings tab pills after a list changed (#3463).
 */

/**
 * The tab numbers with one tab's new number, or null when nothing changes:
 * a tab the server did not count keeps none, and only a whole number of
 * zero or more counts.
 *
 * @param {object|Array} counts The current numbers by tab id (an empty set may arrive as an array).
 * @param {string} id The tab id.
 * @param {number} count Its new number.
 * @return {object|null}
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
 */
export function withTabCount(counts, id, count) {
	const current = Array.isArray(counts) ? {} : Object(counts)
	if (!Object.hasOwn(current, id) || !isTabCount(count) || current[id] === count) {
		return null
	}
	return { ...current, [id]: count }
}

/**
 * Whether a value can stand on a tab pill: a whole number of zero or more.
 *
 * @param {number} count The value.
 * @return {boolean}
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
 */
function isTabCount(count) {
	return Number.isInteger(count) && count >= 0
}
