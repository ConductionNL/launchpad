/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The name of the page LaunchPad shows, published for the page's chrome as
 * `data-page-name` on the root element. A dashboard opened by its address
 * (`/dashboards/:id`) is named after the dashboard; the start page names
 * nothing. LaunchPad itself never reads it: a theme may show it in the top
 * bar's brand (thematiq's `--thematiq-brand-name: menu`), and without such a
 * theme the attribute does nothing.
 *
 * @spec openspec/changes/dashboard-page-name/specs/manifest-routing/spec.md
 */

export const PAGE_NAME_ATTR = 'data-page-name'

/**
 * Publish the page's name, or take it away.
 *
 * @param {string|null|undefined} name The name; empty or missing removes it.
 * @return {void}
 * @spec openspec/changes/dashboard-page-name/specs/manifest-routing/spec.md
 */
export function publishPageName(name) {
	if (typeof document === 'undefined' || !document.documentElement) {
		return
	}
	const value = typeof name === 'string' ? name.trim() : ''
	const root = document.documentElement
	if (value === '') {
		root.removeAttribute(PAGE_NAME_ATTR)
		return
	}
	if (root.getAttribute(PAGE_NAME_ATTR) !== value) {
		root.setAttribute(PAGE_NAME_ATTR, value)
	}
}
