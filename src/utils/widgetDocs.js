/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where a widget's Actions → Documentation leads (#3732): Launchpad's widget
 * page on its documentation site, at the section of that widget type when the
 * page has one. The site builds `docs/`, so `docs/features/widgets.md` is
 * served at /docs/features/widgets and each `## <type>` heading is an anchor.
 */

/** Launchpad's widget documentation page. */
export const WIDGET_DOCS_URL =
	'https://launchpad.conduction.nl/docs/features/widgets'

/**
 * The widget types with a section of their own on the widget page, as its
 * `## <type>` headings name them. widgetDocs.spec.js keeps the two equal.
 */
export const DOCUMENTED_WIDGET_TYPES = Object.freeze([
	'label',
	'text',
	'image',
	'link',
	'nc-widget',
	'header',
	'divider',
	'files',
	'people',
	'quicklinks',
	'news',
	'video',
	'calendar',
	'links',
	'menu',
	'container',
	'tile',
	'stat',
	'delta',
	'gauge',
	'stats-block',
	'chart',
	'object-list',
	'map',
	'table',
	'spend-analytics',
])

/**
 * The section of the widget page for a widget type, '' for the page's top.
 *
 * @param {string} type The placement's widget type.
 * @return {string} The anchor (the type itself) or ''.
 * @spec openspec/specs/widgets/spec.md
 */
export function widgetDocsAnchor(type) {
	return DOCUMENTED_WIDGET_TYPES.includes(type) ? type : ''
}
