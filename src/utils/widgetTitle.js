/*!
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The one rule for "what is this placement called".
 *
 * WHY THIS IS SHARED RATHER THAN DUPLICATED
 * -----------------------------------------
 * Two places need a placement's display name and they MUST agree: the grid
 * header (`WidgetWrapper.vue`) and the quick-search result list
 * (`useTileSearchHost.js`). The spec is explicit that search results read like
 * the rendered tile titles — if the two drift, quick search starts listing
 * names the user cannot see on screen, or fails to find tiles they can.
 *
 * They had already drifted into two copies of the same expression, and both
 * copies were incomplete in the same way (measured on a real dashboard,
 * 2026-08-19): six `nc-widget` proxy placements — "Deals overview", "Recent
 * activity", "Document Anonymization", "Catalogi Overview", "My Leads",
 * "Recommended files" — all resolved to the generic word "Widget". They were
 * therefore unfindable by quick search, while rendering their real titles on
 * screen from inside their own renderer. The `search` widget itself had the
 * same problem and shipped a header reading "Widget".
 *
 * WHY `nc-widget` NEEDS ITS OWN STEP
 * ----------------------------------
 * An `nc-widget` placement is a PROXY. Its own `widgetId` is the literal
 * string `nc-widget`, which is not in the Nextcloud Dashboard catalog and
 * never will be; the id of the widget it actually proxies lives in
 * `content.widgetId` (e.g. `pipelinq_deals_overview_widget`). Looking up
 * `placement.widgetId` alone can only ever miss.
 *
 * WHY THE COMMUNAL REGISTRY, NOT LAUNCHPAD'S
 * ------------------------------------------
 * The type display name is read from nc-vue's `dashboardWidgetRegistry`
 * rather than from `src/constants/widgetRegistry.js`. LaunchPad's registry
 * imports the renderer components — including `SearchWidget.vue`, which
 * reaches this module through `useTileSearchHost.js`. Importing it back here
 * would close the loop `widgetRegistry → SearchWidget → useTileSearchHost →
 * widgetTitle → widgetRegistry`, and a module-level `registerDashboardWidget`
 * call in a cycle can run before the renderer binding is initialised, leaving
 * the type registered with an `undefined` renderer. Reading the communal
 * object, which LaunchPad registers INTO, gets the same value with no cycle.
 */

import { dashboardWidgetRegistry } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { isContentLinkTile } from './linkTileFields.js'
import { readerText } from './readerLanguage.js'

/**
 * Resolve the human-readable title of a widget placement.
 *
 * Order, most specific first:
 *  1. a launcher tile's own title
 *  2. the author's explicit per-placement override, else a Menu's own title
 *  3. the Nextcloud Dashboard widget the placement IS
 *  4. the Nextcloud Dashboard widget an `nc-widget` placement PROXIES
 *  5. the name of the placement's mode, where a type has one: a people
 *     placement with `selectionMode: 'new'` is "New colleagues" (REQ-PPL-014)
 *  6. the widget type's display name (`Search`, `Chart`, `Clock`, …)
 *  7. the generic fallback
 *
 * @param {object} placement a `widgetPlacements` row.
 * @param {Array<object>} availableWidgets the Nextcloud Dashboard widget
 *   catalog (`{id, title}` entries) to resolve ids against.
 * @return {string} the title to display and to search by.
 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-002
 */
export function resolveWidgetTitle(placement, availableWidgets) {
	if (!placement) {
		return t('launchpad', 'Widget')
	}
	return (
		ownTitle(placement)
		|| catalogTitle(placement, availableWidgets || [])
		|| modeTitle(placement)
		|| typeTitle(placement)
	)
}

/**
 * The title a placement carries itself: a launcher tile's own title (or the
 * generic word "Tile"), a seeded starting tile's name, else the author's per-placement override.
 *
 * An empty string is a real stored value for the override (the add-widget
 * modal writes `''` when the author leaves the field alone), so truthiness is
 * the right test: `!= null` would return the empty string and blank the header.
 *
 * @param {object} placement The widget placement.
 * @return {string|null} The title, or null when the placement has none.
 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-002
 * @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
 */
function ownTitle(placement) {
	return (
		launcherTitle(placement)
		?? (presetTitle(placement)
			|| readerText(placement.customTitle)
			|| menuTitle(placement)
			|| null)
	)
}

/**
 * A Menu's own title (`content.title`), which its card shows (#3498).
 *
 * @param {object} placement The widget placement.
 * @return {string} The title, or '' for another widget or an untitled menu.
 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-001-widget-registration-and-default-structure
 */
export function menuTitle(placement) {
	if (placement.widgetId !== 'menu') {
		return ''
	}
	return String(readerText(placement.content?.title) || '').trim()
}

/**
 * The name a card without a header row shows in its body: a stat card's
 * label (`content.label`), a section heading's or menu's text
 * (`content.title`), the Today-first card's title (`content.firstTitle`).
 * The card's action menu is named after it ("Actions for Leads"), not after
 * the widget type ("Actions for Statistic / KPI"), which the reader never sees.
 *
 * @param {object} placement The widget placement.
 * @return {string} The visible name, or '' when the body names none.
 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
 */
export function visibleCardName(placement) {
	const content = placement?.content
	if (!content || typeof content !== 'object') {
		return ''
	}
	for (const key of ['label', 'title', 'firstTitle']) {
		const text = String(readerText(content[key]) || '').trim()
		if (text !== '') {
			return text
		}
	}
	return ''
}

/**
 * The name a card goes by for a screen-reader user: its own title (a custom
 * title, a launcher tile's title), else the name its body shows (a stat
 * card's label: "Omgevingen"), and only then the catalog or widget type
 * name. Five KPI cards are then five distinct landmarks, not five times
 * "Statistic / KPI" (stat-region-name, 21 Dec 2026).
 *
 * @param {object} placement The widget placement.
 * @param {Array<object>} availableWidgets The Nextcloud Dashboard widget catalog.
 * @return {string} The accessible card name.
 * @spec openspec/specs/grid-layout/spec.md#req-grid-008
 */
export function readerCardName(placement, availableWidgets) {
	if (!placement) {
		return resolveWidgetTitle(placement, availableWidgets)
	}
	if (placement.widgetId === 'section-heading') {
		return sectionHeadingName(placement, availableWidgets)
	}
	return (
		ownTitle(placement)
		|| visibleCardName(placement)
		|| resolveWidgetTitle(placement, availableWidgets)
	)
}

/**
 * The reader name of a section heading. It heads the cards below it, which
 * often carry its words ("Snel naar"): it says it is the heading, so the two
 * names differ.
 *
 * @param {object} placement The section-heading placement.
 * @param {Array<object>} availableWidgets The Nextcloud Dashboard widget catalog.
 * @return {string} "Section heading {title}", or the widget type name when it has no title.
 * @spec openspec/specs/widgets/spec.md#req-wdg-031
 */
function sectionHeadingName(placement, availableWidgets) {
	const heading = ownTitle(placement) || visibleCardName(placement)
	return heading
		? t('launchpad', 'Section heading {title}', { title: heading })
		: resolveWidgetTitle(placement, availableWidgets)
}

/**
 * A launcher tile's own title, or the generic word "Tile"; null for a
 * placement that is no launcher tile.
 *
 * @param {object} placement The widget placement.
 * @return {string|null} The title, or null when the placement is no launcher tile.
 * @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
 */
function launcherTitle(placement) {
	if (placement.tileType === 'custom') {
		return readerText(placement.tileTitle) || t('launchpad', 'Tile')
	}
	// REQ-TILE-PLACEMENT: a link tile made with the form keeps its title in content.
	if (isContentLinkTile(placement)) {
		return readerText(placement.content?.title) || t('launchpad', 'Tile')
	}
	return null
}

/**
 * The name of a seeded starting tile (tileType 'preset': Conduction,
 * Sendent, Nextcloud), which it keeps in tileTitle, so the Search widget
 * finds it by that name (#3772).
 *
 * @param {object} placement The widget placement.
 * @return {string} The name, or '' for any other placement.
 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-002
 */
function presetTitle(placement) {
	return placement.tileType === 'preset' ? readerText(placement.tileTitle) : ''
}

/**
 * The catalog title of the Nextcloud Dashboard widget a placement IS, else
 * of the widget an `nc-widget` placement PROXIES through `content.widgetId`.
 *
 * @param {object} placement The widget placement.
 * @param {Array<object>} catalog The `{id, title}` widget catalog.
 * @return {string|null} The title, or null when the catalog has none.
 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-002
 */
function catalogTitle(placement, catalog) {
	const direct = catalog.find((w) => w.id === placement.widgetId)
	if (direct?.title) {
		return direct.title
	}
	const proxiedId = placement.content?.widgetId
	if (!proxiedId) {
		return null
	}
	return catalog.find((w) => w.id === proxiedId)?.title || null
}

/**
 * The name of the mode a placement runs in, for a type whose mode changes
 * what the list is: the people widget with `selectionMode: 'new'` lists the
 * new colleagues, so its header reads "New colleagues" ("Nieuwe collega's"),
 * not the type's "People" (REQ-PPL-014).
 *
 * @param {object} placement The widget placement.
 * @return {string|null} The title, or null when the mode has no name.
 * @spec openspec/specs/people-widget/spec.md#requirement-the-people-widget-can-list-new-colleagues-req-ppl-014
 */
function modeTitle(placement) {
	if (
		placement.widgetId === 'people'
		&& placement.content?.selectionMode === 'new'
	) {
		return t('launchpad', 'New colleagues')
	}
	return null
}

/**
 * The widget type's display name, re-localised the same way
 * `widgetRegistry.js::decorate()` does so the picker, the grid header and the
 * search results all read identically; else the generic word "Widget".
 *
 * @param {object} placement The widget placement.
 * @return {string} The title.
 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-002
 */
function typeTitle(placement) {
	const displayName = dashboardWidgetRegistry?.[placement.widgetId]?.displayName
	if (displayName) {
		return t('launchpad', displayName)
	}
	return t('launchpad', 'Widget')
}
