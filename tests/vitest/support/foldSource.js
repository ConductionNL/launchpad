/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Fold source text so a spec that reads a file does not depend on where the
 * formatter breaks a line: every whitespace run becomes one space, with no
 * space just inside brackets or an attribute's quotes and no trailing comma
 * before a closing bracket.
 */

/**
 * Fold the layout out of source text.
 *
 * @param {string} text Source text as read from disk.
 * @return {string} The text on one line, whitespace collapsed.
 */
export function foldSource(text) {
	return text
		.replace(/\s+/g, ' ')
		.replace(/([([]) /g, '$1')
		.replace(/ ([)\]])/g, '$1')
		.replace(/,([)\]])/g, '$1')
		.replace(/=" /g, '="')
		.replace(/ "( ?\/?>| [@:a-zA-Z#])/g, '"$1')
}
