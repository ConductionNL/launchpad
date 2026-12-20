/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The categories of an announcement as a reader sees them. The reader's payload
 * carries `categoryLabel`, the first category's name in the reader's language
 * (REQ-ATL-007), and `categoryLabels`, one name per category. `categories`
 * stays the keys a widget filters on and a reader follows (REQ-ANN-020); a
 * payload without them (an older one) has only the single `category`.
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-category-reads-in-the-readers-language-req-atl-007
 */

/**
 * @param {object|null|undefined} announcement The announcement.
 * @return {string[]} Every category it has, the first being `category`.
 * @spec openspec/changes/announcement-multiple-categories/specs/announcements/spec.md#requirement-an-announcement-has-several-categories-req-ann-020
 */
export function announcementCategories(announcement) {
	const list = Array.isArray(announcement?.categories)
		? announcement.categories
		: [announcement?.category]
	return [
		...new Set(list.filter((name) => typeof name === 'string' && name !== '')),
	]
}

/**
 * @param {object|null|undefined} announcement The announcement.
 * @return {string} The categories' names for the reader, comma separated, or ''.
 * @spec openspec/specs/announcement-texts-per-language/spec.md
 */
export function categoryLabel(announcement) {
	const labels = Array.isArray(announcement?.categoryLabels)
		? announcement.categoryLabels.filter(
				(name) => typeof name === 'string' && name !== '',
			)
		: []
	if (labels.length > 1) {
		return labels.join(', ')
	}
	const names = announcementCategories(announcement)
	if (names.length > 1) {
		return [announcement?.categoryLabel || names[0], ...names.slice(1)].join(
			', ',
		)
	}
	return announcement?.categoryLabel || announcement?.category || ''
}
