/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The widget picker's cards, kinds and sections as board LpChooseWidget
 * draws them (widget-picker-board-sync, REQ-WDG-040..043).
 *
 * Every entry the picker offers becomes one card: `{key, kind, section,
 * title, line, icon, disabled, legacy, action}`. `action` is the event the
 * picker emits when the card is placed with Add widget, and its argument.
 *
 * Each card also carries the fields nextcloud-vue's `CnWidgetPicker` reads
 * (adopt-shared-widget-gallery, REQ-WDG-071): `size` (the cells it takes),
 * `unavailable` (`{reason}` when the role may not add it, else null),
 * `badges` (each label that applies: "Already added", "Older widget type"),
 * `badge` (the first of them, for a picker that draws one) and `source`
 * (which of launchpad's four add paths places it).
 */

import { defaultSizeFor } from '../composables/useGridManager.js'

/**
 * The kinds in the column, in board order; `all` holds every card. Layout
 * holds the widgets that group other widgets.
 *
 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
 */
export const KINDS = Object.freeze([
	'all',
	'content',
	'tiles',
	'layout',
	'people',
	'data',
	'apps',
])

/** The card sections, in board order. */
export const SECTIONS = Object.freeze(['launchpad', 'tiles', 'apps'])

/**
 * The kind of each Launchpad widget type. A type not named here is content.
 *
 * @type {Record<string, string>}
 */
const TYPE_KINDS = Object.freeze({
	link: 'tiles',
	quicklinks: 'tiles',
	tile: 'tiles',
	links: 'tiles',
	menu: 'tiles',
	container: 'layout',
	tabs: 'layout',
	'app-tiles': 'tiles',
	livetile: 'tiles',
	people: 'people',
	'colleague-activity': 'people',
	communities: 'people',
	discussion: 'people',
	stat: 'data',
	delta: 'data',
	gauge: 'data',
	'object-list': 'data',
	chart: 'data',
	'stats-block': 'data',
	table: 'data',
	'spend-analytics': 'data',
	'pie-chart': 'data',
	graph: 'data',
	'activity-report': 'data',
	'status-report': 'data',
	'status-list': 'data',
	'nc-widget': 'apps',
	'work-packages': 'apps',
	'assigned-cases': 'apps',
})

/**
 * The kind a Launchpad widget type belongs to.
 *
 * @param {string} type The registry key.
 * @return {string} One of {@link KINDS} other than `all`.
 * @spec openspec/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
 */
export function kindOfType(type) {
	return TYPE_KINDS[type] ?? 'content'
}

/**
 * The column's label of a kind.
 *
 * @param {string} kind The kind.
 * @param {function(string, string): string} t The translate function.
 * @return {string}
 * @spec openspec/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
 */
export function kindLabel(kind, t) {
	return (
		{
			all: t('launchpad', 'All'),
			content: t('launchpad', 'Content'),
			tiles: t('launchpad', 'Tiles and links'),
			layout: t('launchpad', 'Layout'),
			people: t('launchpad', 'People'),
			data: t('launchpad', 'Data and charts'),
			apps: t('launchpad', 'From other apps'),
		}[kind] ?? kind
	)
}

/**
 * The heading of a card section.
 *
 * @param {string} section The section.
 * @param {function(string, string): string} t The translate function.
 * @return {string}
 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpchoosewidget-draws-it-req-wdg-040
 */
export function sectionLabel(section, t) {
	return (
		{
			launchpad: t('launchpad', 'Widgets from Launchpad'),
			tiles: t('launchpad', 'App tiles'),
			apps: t('launchpad', 'From other Nextcloud apps'),
		}[section] ?? section
	)
}

/**
 * The line under a section's title, as board LpChooseWidget writes it.
 *
 * @param {string} section `launchpad`, `tiles` or `apps`.
 * @param {function(string, string): string} t The translate function.
 * @return {string} The line, or '' for a section the board gives none.
 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpchoosewidget-draws-it-req-wdg-040
 */
export function sectionHint(section, t) {
	return (
		{
			launchpad: t(
				'launchpad',
				"With the widget's icon and a miniature as it lands on the dashboard",
			),
			apps: t(
				'launchpad',
				"Widgets another app provides, drawn with that app's data",
			),
		}[section] ?? ''
	)
}

/**
 * The one line that says what a Launchpad widget type does.
 *
 * @param {string} type The registry key.
 * @param {function(string, string): string} t The translate function.
 * @return {string}
 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpchoosewidget-draws-it-req-wdg-040
 */
export function typeLine(type, t) {
	const lines = {
		label: () => t('launchpad', 'A short line of text.'),
		text: () => t('launchpad', 'Formatted text you write yourself.'),
		image: () => t('launchpad', 'A picture with alternative text.'),
		link: () => t('launchpad', 'One button to a page.'),
		divider: () => t('launchpad', 'A line between widgets.'),
		header: () => t('launchpad', 'A heading with a picture behind it.'),
		quicklinks: () => t('launchpad', 'A row of links to pages.'),
		video: () => t('launchpad', 'A video from a file or a web address.'),
		news: () => t('launchpad', 'Items from a news feed.'),
		tile: () => t('launchpad', 'One app or web address as a tile.'),
		links: () => t('launchpad', 'A list of links.'),
		menu: () => t('launchpad', 'A menu of pages.'),
		container: () => t('launchpad', 'A group of tiles that share an order.'),
		tabs: () => t('launchpad', 'Widgets grouped under tabs.'),
		files: () => t('launchpad', 'Files from a folder.'),
		stat: () => t('launchpad', 'One number from your data.'),
		'app-tiles': () => t('launchpad', 'Tiles for several apps at once.'),
		delta: () => t('launchpad', 'A number and how it changed.'),
		gauge: () => t('launchpad', 'A number against its target.'),
		'object-list': () => t('launchpad', 'A list of items from a register.'),
		chart: () => t('launchpad', 'A chart of your data.'),
		'stats-block': () => t('launchpad', 'Several numbers side by side.'),
		table: () => t('launchpad', 'Rows from a register as a table.'),
		calendar: () => t('launchpad', 'Upcoming events from your calendars.'),
		people: () => t('launchpad', 'Colleagues with their details.'),
		'spend-analytics': () => t('launchpad', 'Spending over time.'),
		'nc-widget': () => t('launchpad', 'A widget from another Nextcloud app.'),
		map: () => t('launchpad', 'Places on a map.'),
		'ai-assistant': () => t('launchpad', 'Ask the assistant a question.'),
		attention: () => t('launchpad', 'What needs you first, across apps.'),
		'today-first': () =>
			t(
				'launchpad',
				'A greeting with today in one sentence and what comes first.',
			),
		'colleague-activity': () => t('launchpad', 'What colleagues worked on.'),
		'recent-work': () => t('launchpad', 'Files and items you opened lately.'),
		'activity-report': () => t('launchpad', 'Activity per month.'),
		'status-report': () => t('launchpad', 'The status of a set of items.'),
		'status-list': () =>
			t('launchpad', 'A few states you write, each with a colored value.'),
		clock: () => t('launchpad', 'The time, here or elsewhere.'),
		communities: () => t('launchpad', 'The communities you are in.'),
		discussion: () =>
			t(
				'launchpad',
				'The conversation of this dashboard, with everyone it is shared with.',
			),
		weather: () => t('launchpad', 'The weather where you are.'),
		livetile: () => t('launchpad', 'A live number from a connection.'),
		iframe: () => t('launchpad', 'A page from another site.'),
		search: () => t('launchpad', 'Search from the dashboard.'),
		'section-heading': () => t('launchpad', 'A heading above a row of widgets.'),
		'wiki-pages': () => t('launchpad', 'Pages from the wiki.'),
		'work-packages': () => t('launchpad', 'Your open work packages.'),
		'assigned-cases': () => t('launchpad', 'Your open cases.'),
		'pie-chart': () => t('launchpad', 'Shares of a whole as a pie.'),
		graph: () => t('launchpad', 'Counts over time as bars or lines.'),
		announcements: () => t('launchpad', 'News and notices for your group.'),
		// #3483: the types the placeholder line stood in for.
		banner: () =>
			t('launchpad', 'A colored band with a title and a short line.'),
		'flow-runs': () => t('launchpad', 'The flows running for you right now.'),
		markdown: () => t('launchpad', 'Text written in Markdown.'),
		notepad: () => t('launchpad', 'Your own notes, kept on the dashboard.'),
		'object-table': () =>
			t('launchpad', 'Items from a register in a table you can sort.'),
		'saved-view': () => t('launchpad', 'The rows of one of your saved views.'),
		'shared-with-me': () => t('launchpad', 'Files others shared with you.'),
		'stacked-bar': () =>
			t('launchpad', 'Totals split into parts, as stacked bars.'),
		tasks: () => t('launchpad', 'Your open tasks.'),
		'week-strip': () =>
			t('launchpad', 'This week day by day, with what falls on each day.'),
		'active-filters': () =>
			t('launchpad', 'The filters that apply to this dashboard.'),
		connections: () =>
			t('launchpad', 'The connections the widgets on this dashboard use.'),
	}
	return (lines[type] ?? (() => t('launchpad', 'A Launchpad widget.')))()
}

/**
 * Whether the viewer's role may add a widget. The allow-list is the one the
 * server answers with (`allowedWidgets` in the initial state, REQ-RFP-010):
 * `null` means no restriction; otherwise only the ids it names, as
 * `RoleFeaturePermissionService::isWidgetAllowed` decides on save.
 *
 * @param {string} id The widget id or type key.
 * @param {Array<string>|null|undefined} allowedWidgets The allow-list.
 * @return {boolean}
 * @spec openspec/specs/widgets/spec.md#requirement-widgets-the-role-may-not-add-req-wdg-043
 */
export function roleAllows(id, allowedWidgets) {
	return !Array.isArray(allowedWidgets) || allowedWidgets.includes(id)
}

/**
 * Whether a Nextcloud widget is of the older kind: it registers a callback
 * and offers no item API (the legacy widget bridge renders it).
 *
 * @param {object} widget The Nextcloud widget.
 * @return {boolean}
 * @spec openspec/specs/widgets/spec.md#requirement-widgets-the-role-may-not-add-req-wdg-043
 */
export function isLegacyWidget(widget) {
	return (
		Array.isArray(widget?.itemApiVersions) && widget.itemApiVersions.length === 0
	)
}

/**
 * Which add path a card's action takes: a Nextcloud widget (`widget`), a found
 * app as a tile (`app`), a catalogue app (`catalogue`) or a Launchpad type
 * (`custom`).
 *
 * @param {object} action The card's `{event, arg}`.
 * @return {string} `widget`, `app`, `catalogue` or `custom`.
 * @spec openspec/specs/widgets/spec.md#requirement-add-widget-is-the-shared-widget-picker-req-wdg-071
 */
export function sourceOf(action) {
	return (
		{
			add: 'widget',
			addApp: 'app',
			addCatalogueApp: 'catalogue',
			tileForm: 'catalogue',
			addCustom: 'custom',
		}[action?.event] ?? 'custom'
	)
}

/**
 * The size a card's widget takes: an app tile from the catalogue is one cell
 * (REQ-WDG-042), a found app is a tile, a Launchpad type and a Nextcloud
 * widget take their type's default size.
 *
 * @param {object} card A picker card.
 * @param {number} columns The grid's column count.
 * @return {{w: number, h: number}}
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 */
export function cardSize(card, columns) {
	const { event, arg } = card.action || {}
	if (event === 'addCatalogueApp') {
		return { w: 1, h: 1 }
	}
	if (event === 'addApp') {
		return defaultSizeFor('tile', columns)
	}
	if (event === 'addCustom') {
		return defaultSizeFor(String(arg), columns)
	}
	return defaultSizeFor('nc-widget', columns)
}

/**
 * A card with the fields every card shares, and the fields the shared picker
 * reads.
 *
 * @param {object} fields The card's own fields.
 * @param {number} columns The grid's column count, for `size`.
 * @param {function(string, string): string} t The translate function.
 * @return {object} The card.
 * @spec openspec/specs/widgets/spec.md#requirement-add-widget-is-the-shared-widget-picker-req-wdg-071
 */
function card(fields, columns, t) {
	const base = { disabled: false, legacy: false, badge: '', ...fields }
	const badges = [
		base.badge,
		base.legacy ? t('launchpad', 'Older widget type') : '',
	].filter(Boolean)
	return {
		...base,
		badge: badges[0] || '',
		badges,
		unavailable: base.disabled
			? { reason: t('launchpad', 'Not allowed for your role') }
			: null,
		size: cardSize(base, columns),
		source: sourceOf(base.action),
	}
}

/**
 * Extra words a Launchpad type answers in the search, beside its title and
 * line. The layout widgets that replaced the multi-tile (App or link tile,
 * Container, Tabs) answer "tiles", so someone looking for the old widget
 * finds what took its place.
 *
 * @param {string} type The registry key.
 * @param {function(string, string): string} t The translate function.
 * @return {Array<string>}
 * @spec openspec/specs/app-tile-widget/spec.md#requirement-the-multi-tile-widget-becomes-a-well-of-tiles-req-apptile-007
 */
export function typeSynonyms(type, t) {
	return ['tile', 'container', 'tabs'].includes(type)
		? [t('launchpad', 'Tiles')]
		: []
}

/**
 * A Launchpad type's line and its search synonyms, the text a card is found by.
 *
 * @param {string} type The registry key.
 * @param {function(string, string): string} t The translate function.
 * @return {{line: string, synonyms: Array<string>}}
 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpchoosewidget-draws-it-req-wdg-040
 */
function typeSearchText(type, t) {
	return { line: typeLine(type, t), synonyms: typeSynonyms(type, t) }
}

/**
 * The cards under "Widgets from Launchpad": each Launchpad type.
 *
 * @param {object} input See {@link pickerCards}.
 * @param {function(string, string, object=): string} t The translate function.
 * @return {Array<object>}
 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpchoosewidget-draws-it-req-wdg-040
 */
function launchpadCards(input, t) {
	const { customTypes = [], allowedWidgets = null, columns = 12 } = input
	return customTypes.map((entry) =>
		card(
			{
				key: `type:${entry.type}`,
				kind: kindOfType(entry.type),
				section: 'launchpad',
				title: entry.title,
				...typeSearchText(entry.type, t),
				// Board LpChooseWidget: each widget shows its own icon (the registry's `icon`).
				icon: { kind: 'type', name: entry.icon || '' },
				miniature: { type: entry.type },
				disabled: !roleAllows(entry.type, allowedWidgets),
				action: { event: 'addCustom', arg: entry.type },
				testid: `widget-picker-type-${entry.type}`,
			},
			columns,
			t,
		),
	)
}

/**
 * The cards under "From other Nextcloud apps": the Nextcloud widgets, those
 * not on the dashboard first, then by their order.
 *
 * @param {object} input See {@link pickerCards}.
 * @param {function(string, string, object=): string} t The translate function.
 * @return {Array<object>}
 * @spec openspec/specs/widgets/spec.md#requirement-widgets-the-role-may-not-add-req-wdg-043
 */
function appWidgetCards(input, t) {
	const {
		widgets = [],
		allowedWidgets = null,
		placedWidgetIds = [],
		columns = 12,
		legacyBridge = true,
	} = input
	const placed = (widget) => placedWidgetIds.includes(widget.id)
	// #3781: with the legacy widget bridge off an older-type widget can never
	// show content, so it is not offered.
	return [...widgets]
		.filter((widget) => legacyBridge !== false || !isLegacyWidget(widget))
		.sort((a, b) => notPlacedFirst(placed(a), placed(b)) || byOrder(a, b))
		.map((widget) =>
			card(
				appWidgetCard(widget, {
					placed: placed(widget),
					allowedWidgets,
					t,
				}),
				columns,
				t,
			),
		)
}

/**
 * Sort order on whether a widget is on the dashboard: those not on it first.
 *
 * @param {boolean} a Whether the first widget is placed.
 * @param {boolean} b Whether the second widget is placed.
 * @return {number} Negative, zero or positive.
 */
function notPlacedFirst(a, b) {
	return Number(a) - Number(b)
}

/**
 * Sort order on the widgets' own order (0 when left out).
 *
 * @param {object} a The first widget.
 * @param {object} b The second widget.
 * @return {number} Negative, zero or positive.
 */
function byOrder(a, b) {
	return (a.order || 0) - (b.order || 0)
}

/**
 * The card fields of one Nextcloud widget under "From other Nextcloud apps".
 *
 * @param {object} widget The Nextcloud widget.
 * @param {{placed: boolean, allowedWidgets: Array<string>|null, t: function(string, string, object=): string}} context
 *   Whether it is on the dashboard, the role's allowed widget ids (null for
 *   all) and the translate function.
 * @return {object} The card fields.
 * @spec openspec/specs/widgets/spec.md#requirement-widgets-the-role-may-not-add-req-wdg-043
 */
function appWidgetCard(widget, { placed, allowedWidgets, t }) {
	return {
		key: `widget:${widget.id}`,
		kind: 'apps',
		section: 'apps',
		title: widget.title,
		line: t('launchpad', 'A widget from another Nextcloud app.'),
		...appWidgetLook(widget),
		disabled: !roleAllows(widget.id, allowedWidgets),
		legacy: isLegacyWidget(widget),
		badge: placed ? t('launchpad', 'Already added') : '',
		action: { event: 'add', arg: widget.id },
		testid: `widget-picker-widget-${widget.id}`,
	}
}

/**
 * The icon and miniature of a Nextcloud widget's card.
 *
 * @param {object} widget The Nextcloud widget.
 * @return {{icon: object, miniature: object}}
 */
function appWidgetLook(widget) {
	const iconUrl = widget.iconUrl || ''
	const iconClass = widget.iconClass || ''
	const title = widget.title || ''
	const placeholder = widget.placeholder ?? null
	return {
		icon: { kind: 'image', url: iconUrl, className: iconClass },
		miniature: { ncWidget: { iconUrl, iconClass, title, placeholder } },
	}
}

/**
 * Every card the picker offers, in section order.
 *
 * @param {object} input What the picker was given.
 * @param {Array<object>} [input.customTypes] `{type, title}` per Launchpad type.
 * @param {Array<object>} [input.catalogueApps] The reader's tile catalogue.
 * @param {Array<object>} [input.discoveredApps] The apps this server runs for the reader.
 * @param {Array<object>} [input.widgets] The Nextcloud widgets.
 * @param {Array<string>|null} [input.allowedWidgets] The role's allow-list.
 * @param {Array<string>} [input.placedWidgetIds] The widgets on the dashboard.
 * @param {Array<string>} [input.placedAppIds] The discovered apps on the dashboard.
 * @param {number} [input.columns] The grid's column count, for each card's `size` (12).
 * @param {boolean} [input.legacyBridge] Whether the legacy widget bridge is on (true); off leaves older-type widgets out (#3781).
 * @param {function(string, string, object=): string} t The translate function.
 * @return {Array<object>} The cards.
 * @spec openspec/specs/widgets/spec.md
 */
export function pickerCards(input, t) {
	// REQ-APPTILE-001: the apps are chosen in the App or link tile's form,
	// so the picker has no App tiles section (REQ-WDG-042 removed).
	return [...launchpadCards(input, t), ...appWidgetCards(input, t)]
}

/**
 * The cards only the assistant line is offered (REQ-WDG-045): the reader's
 * catalogue apps. They are not drawn in the picker, whose apps are chosen in
 * the App or link tile's form (REQ-APPTILE-001), but the assistant may still
 * propose "the app tile Case system". Placing one opens that form with the
 * app ticked (action `tileForm`), so there is one way to add a tile.
 *
 * @param {object} input See {@link pickerCards}.
 * @param {function(string, string, object=): string} t The translate function.
 * @return {Array<object>} The cards.
 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
 */
export function assistantOnlyCards(input, t) {
	const { catalogueApps = [], allowedWidgets = null, columns = 12 } = input
	return (catalogueApps || [])
		.filter(
			(app) =>
				app
				&& typeof app.uuid === 'string'
				&& app.uuid !== ''
				&& String(app.name ?? '') !== '',
		)
		.map((app) =>
			card(
				{
					key: `catalogue:${app.uuid}`,
					kind: 'tiles',
					section: 'tiles',
					title: String(app.name),
					line:
						String(app.description ?? '')
						|| t('launchpad', 'One app or web address as a tile.'),
					icon: { kind: 'type' },
					disabled: !roleAllows('tile', allowedWidgets),
					action: { event: 'tileForm', arg: app },
					testid: `widget-picker-catalogue-${app.uuid}`,
				},
				columns,
				t,
			),
		)
}

/**
 * The cards of one kind that match the search, by title, line or synonym.
 *
 * @param {Array<object>} cards The cards.
 * @param {string} kind The chosen kind.
 * @param {string} query The search.
 * @return {Array<object>}
 * @spec openspec/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
 */
export function filterCards(cards, kind, query) {
	const needle = String(query || '')
		.trim()
		.toLowerCase()
	return cards.filter(
		(card) =>
			(kind === 'all' || card.kind === kind)
			&& (needle === ''
				|| searchWords(card).some((word) => word.includes(needle))),
	)
}

/**
 * The lower-cased words a card is found by: its title, line and synonyms.
 *
 * @param {object} card A picker card.
 * @return {Array<string>}
 * @spec openspec/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
 */
function searchWords(card) {
	return [card.title, card.line, ...(card.synonyms || [])].map((word) =>
		String(word).toLowerCase(),
	)
}

/**
 * The number of cards per kind, for the column.
 *
 * @param {Array<object>} cards The cards.
 * @return {Record<string, number>}
 * @spec openspec/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
 */
export function countByKind(cards) {
	const counts = Object.fromEntries(KINDS.map((kind) => [kind, 0]))
	for (const card of cards) {
		counts.all += 1
		counts[card.kind] = (counts[card.kind] ?? 0) + 1
	}
	return counts
}
