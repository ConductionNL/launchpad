/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The category of an announcement as a reader sees it. The reader's payload
 * carries `categoryLabel`, the category's name in the reader's language
 * (REQ-ATL-007); `category` stays the key a widget filters on and a reader
 * follows. A payload without the label (the manager API) shows the category.
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-category-reads-in-the-readers-language-req-atl-007
 */

/**
 * @param {object|null|undefined} announcement The announcement.
 * @return {string} The category's name for the reader, or ''.
 * @spec openspec/specs/announcement-texts-per-language/spec.md
 */
export function categoryLabel(announcement) {
	return announcement?.categoryLabel || announcement?.category || ''
}
