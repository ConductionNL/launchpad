/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Whether a guided tour (nextcloud-vue CnWalkthrough) is on screen. The More
 * menu stays open and lists every dashboard while one is, because the tour's
 * steps point at the dashboard list, the star, New dashboard and Edit inside
 * it, and a click on the tour's Next button must not close it.
 */

/**
 * @param {Document} [doc] The document to look in.
 * @return {boolean} True when a tour overlay is in the page.
 * @spec openspec/specs/runtime-shell/spec.md#requirement-req-shell-010-first-visit-tour
 */
export function tourIsShowing(doc = globalThis.document) {
	if (!doc || typeof doc.querySelector !== 'function') {
		return false
	}
	return doc.querySelector('.cn-walkthrough') !== null
}
