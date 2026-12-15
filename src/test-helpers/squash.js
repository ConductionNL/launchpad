/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Source-text specs read a file and match strings in it. Prettier decides
 * where a line breaks, so those specs compare against the text with its
 * layout squashed: runs of whitespace become one space, and no space or
 * trailing comma sits inside a bracket.
 */

/**
 * @param {string} text Source text as read from disk.
 * @return {string} The text without layout.
 */
export function squash(text) {
	return text
		.replace(/\s+/g, ' ')
		.replace(/\(\s+/g, '(')
		.replace(/,?\s+\)/g, ')')
}
