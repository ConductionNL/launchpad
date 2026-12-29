/*!
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Widget registry — LaunchPad's view onto the COMMUNAL dashboard widget
 * catalog. The single source of truth for "what widget types exist" is
 * nc-vue's `dashboardWidgetRegistry` (every `Cn*Widget` self-registers into it
 * at import time); OpenBuild and LaunchPad both consume that one catalog. This
 * module no longer hardcodes per-type entries — it re-exports the communal
 * registry, applying only the small set of LaunchPad-specific concerns:
 *
 *  1. Renderer overrides — a few types dispatch through an in-app host wrapper
 *     instead of the communal renderer:
 *       - `link`        → LinkButtonHost  (host-side internal-action registry +
 *                         create-file modal)
 *       - `container`   → ContainerWidget (recursive GridStack sub-grid host,
 *                         REQ-CONT depth guard; children render via this registry)
 *       - `chart`       → ChartHost       (maps the registry `content` shape onto
 *                         CnChartWidget's apexcharts props)
 *       - `stats-block` → StatsBlockHost  (maps `content` onto CnStatsBlockWidget's
 *                         separate props)
 *       - `tile`        → TileHost        (a `create` office tile opens the new-file
 *                         dialog; every other tile renders through CnDashTileWidget)
 *       - `video`       → VideoHost       (resolves a Nextcloud-file source's streaming
 *                         URL for the viewer, REQ-VID-006)
 *       - `image`       → ImageHost       (an image the allowed websites refuse says
 *                         why, REQ-ASET-023)
 *     `files` keeps the communal CnFilesWidget renderer — its launchpad backend
 *     `apiBase` is injected by WidgetRenderer.rendererProps, not the registry.
 *
 *  2. displayName localisation — the communal registration stores a plain
 *     English label; we re-localise it through `t('launchpad', …)` so the type
 *     picker still honours the user's language.
 *
 * The helper API (`listWidgetTypes` / `getWidgetTypeEntry` / `getDefaultContent`)
 * mirrors the communal helpers so existing consumers (AddWidgetModal type
 * picker, WidgetRenderer dispatch, the store) are unchanged. Adding a widget
 * type is now a nc-vue change (register it in `dashboardWidgetRegistry`) — it
 * flows into LaunchPad automatically, no edit here required.
 *
 * REQ-WDG-014: the supported widget types come from this single registry.
 */

import {
	// Forms for types the communal registry leaves `form: null` (renderer-only
	// in OpenBuild) but which LaunchPad configures — they rely on LaunchPad-
	// injected context (NC widget catalog, people API, calendar/graphql sources).
	getDefaultContent as cnGetDefaultContent,
	getWidgetTypeEntry as cnGetWidgetTypeEntry,
	listWidgetTypes as cnListWidgetTypes,
	// Renderer for the `nc-widget` proxy type. The shared bundle exports the
	// component but (as of beta.155) does NOT self-register the type — see the
	// registration guard below.
	CnNcWidgetWidget,
	dashboardWidgetRegistry,
	lazyComponent,
	CnNcDashboardWidgetForm as NcDashboardForm,
	registerBuiltinDashboardWidgets,
	registerDashboardWidget,
} from '@conduction/nextcloud-vue'

// The kit's own types, so a page that loads only this registry (admin
// settings, #3863) knows their names too.
registerBuiltinDashboardWidgets()

// Renderers and forms load with the first widget of their type, not with the
// dashboard bundle.
// The library's people and spend-analytics forms load with their editor too.
const PeopleForm = lazyComponent(
	() =>
		import('@conduction/nextcloud-vue/dist/esm/components/CnPeopleWidgetForm/CnPeopleWidgetForm.vue.js'),
	'CnPeopleWidgetForm',
)
const SpendAnalyticsForm = lazyComponent(
	() =>
		import('@conduction/nextcloud-vue/dist/esm/components/CnSpendAnalyticsWidgetForm/CnSpendAnalyticsWidgetForm.vue.js'),
	'CnSpendAnalyticsWidgetForm',
)
const ActivityReportWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/ActivityReportWidget.vue'),
	'ActivityReportWidget',
)
const ActivityReportWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/ActivityReportWidgetForm.vue'),
	'ActivityReportWidgetForm',
)
const AiAssistantWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/AiAssistantWidget.vue'),
	'AiAssistantWidget',
)
const AiAssistantWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/AiAssistantWidgetForm.vue'),
	'AiAssistantWidgetForm',
)
const AnnouncementsWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/AnnouncementsWidget.vue'),
	'AnnouncementsWidget',
)
const AnnouncementsWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/AnnouncementsWidgetForm.vue'),
	'AnnouncementsWidgetForm',
)
const AssignedCasesWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/AssignedCasesWidget.vue'),
	'AssignedCasesWidget',
)
const AssignedCasesWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/AssignedCasesWidgetForm.vue'),
	'AssignedCasesWidgetForm',
)
const ConnectionsWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/ConnectionsWidget.vue'),
	'ConnectionsWidget',
)
const ConnectionsWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/ConnectionsWidgetForm.vue'),
	'ConnectionsWidgetForm',
)
const AttentionWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/AttentionWidget.vue'),
	'AttentionWidget',
)
const AttentionWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/AttentionWidgetForm.vue'),
	'AttentionWidgetForm',
)
const ChartHost = lazyComponent(
	() => import('../components/Widgets/Renderers/ChartHost.vue'),
	'ChartHost',
)
const ChartSourceForm = lazyComponent(
	() => import('../components/Widgets/Renderers/ChartSourceForm.vue'),
	'ChartSourceForm',
)
const ClockWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/ClockWidget.vue'),
	'ClockWidget',
)
const ClockWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/ClockWidgetForm.vue'),
	'ClockWidgetForm',
)
const RecentWorkWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/RecentWorkWidget.vue'),
	'RecentWorkWidget',
)
const RecentWorkWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/RecentWorkWidgetForm.vue'),
	'RecentWorkWidgetForm',
)
const ColleagueActivityWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/ColleagueActivityWidget.vue'),
	'ColleagueActivityWidget',
)
const ColleagueActivityWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/ColleagueActivityWidgetForm.vue'),
	'ColleagueActivityWidgetForm',
)
const CommunitiesWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/CommunitiesWidget.vue'),
	'CommunitiesWidget',
)
const CommunitiesWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/CommunitiesWidgetForm.vue'),
	'CommunitiesWidgetForm',
)
const DiscussionWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/DiscussionWidget.vue'),
	'DiscussionWidget',
)
const DiscussionWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/DiscussionWidgetForm.vue'),
	'DiscussionWidgetForm',
)
const ContainerWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/ContainerWidget.vue'),
	'ContainerWidget',
)
const ContainerWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/ContainerWidgetForm.vue'),
	'ContainerWidgetForm',
)
const TabsWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/TabsWidget.vue'),
	'TabsWidget',
)
const TabsWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/TabsWidgetForm.vue'),
	'TabsWidgetForm',
)
const IframeWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/IframeWidget.vue'),
	'IframeWidget',
)
const IframeWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/IframeWidgetForm.vue'),
	'IframeWidgetForm',
)
const LinkButtonWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/LinkButtonHost.vue'),
	'LinkButtonWidget',
)
const LiveTileWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/LiveTileWidget.vue'),
	'LiveTileWidget',
)
const CalendarWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/CalendarWidgetForm.vue'),
	'CalendarWidgetForm',
)
const ImageWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/ImageWidgetForm.vue'),
	'ImageWidgetForm',
)
const LiveTileWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/LiveTileWidgetForm.vue'),
	'LiveTileWidgetForm',
)
const NewsWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/NewsWidget.vue'),
	'NewsWidget',
)
const NewsWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/NewsWidgetForm.vue'),
	'NewsWidgetForm',
)
const SearchWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/SearchWidget.vue'),
	'SearchWidget',
)
const SearchWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/SearchWidgetForm.vue'),
	'SearchWidgetForm',
)
// `active-filters`: the dashboard's active-filters panel as a card on the
// grid (REQ-CWF-007, board LpDemoDrilldown).
const ActiveFiltersWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/ActiveFiltersWidget.vue'),
	'ActiveFiltersWidget',
)
const ActiveFiltersWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/ActiveFiltersWidgetForm.vue'),
	'ActiveFiltersWidgetForm',
)
// `status-list`: rows with a coloured value, board LpManagement's Compliance card.
const StatusListWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/StatusListWidget.vue'),
	'StatusListWidget',
)
const StatusListWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/StatusListWidgetForm.vue'),
	'StatusListWidgetForm',
)
// `section-heading` — "Tussenkop": a full-width heading with one line of
// explanation over the widgets or tiles that follow it (REQ-WDG-031).
const SectionHeadingWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/SectionHeadingWidget.vue'),
	'SectionHeadingWidget',
)
const SectionHeadingWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/SectionHeadingWidgetForm.vue'),
	'SectionHeadingWidgetForm',
)
const StatsBlockHost = lazyComponent(
	() => import('../components/Widgets/Renderers/StatsBlockHost.vue'),
	'StatsBlockHost',
)
const StatusReportWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/StatusReportWidget.vue'),
	'StatusReportWidget',
)
const StatusReportWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/StatusReportWidgetForm.vue'),
	'StatusReportWidgetForm',
)
const TodayFirstWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/TodayFirstWidget.vue'),
	'TodayFirstWidget',
)
const TodayFirstWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/TodayFirstWidgetForm.vue'),
	'TodayFirstWidgetForm',
)
const TitleWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/TitleWidget.vue'),
	'TitleWidget',
)
const TitleWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/TitleWidgetForm.vue'),
	'TitleWidgetForm',
)
const TileHost = lazyComponent(
	() => import('../components/Widgets/Renderers/TileHost.vue'),
	'TileHost',
)
const VideoHost = lazyComponent(
	() => import('../components/Widgets/Renderers/VideoHost.vue'),
	'VideoHost',
)
const ImageHost = lazyComponent(
	() => import('../components/Widgets/Renderers/ImageHost.vue'),
	'ImageHost',
)
const ObjectListHost = lazyComponent(
	() => import('../components/Widgets/Renderers/ObjectListHost.vue'),
	'ObjectListHost',
)
const VideoWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/VideoWidgetForm.vue'),
	'VideoWidgetForm',
)
const WeatherWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/WeatherWidget.vue'),
	'WeatherWidget',
)
const WeatherWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/WeatherWidgetForm.vue'),
	'WeatherWidgetForm',
)
const WikiPagesWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/WikiPagesWidget.vue'),
	'WikiPagesWidget',
)
const WikiPagesWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/WikiPagesWidgetForm.vue'),
	'WikiPagesWidgetForm',
)
const WorkPackagesWidget = lazyComponent(
	() => import('../components/Widgets/Renderers/WorkPackagesWidget.vue'),
	'WorkPackagesWidget',
)
const WorkPackagesWidgetForm = lazyComponent(
	() => import('../components/Widgets/Renderers/WorkPackagesWidgetForm.vue'),
	'WorkPackagesWidgetForm',
)
// `clock` and `weather` — LaunchPad-only "ambient tile" widget types with no
// communal nc-vue equivalent (openspec/specs/clock-weather-widgets/spec.md). Both
// self-register into the shared `dashboardWidgetRegistry` below, exactly
// like the `nc-widget` escape-hatch above, so they flow through the same
// `CnAddWidgetModal` type picker and `WidgetRenderer` dispatch as every
// communal type — no LaunchPad-side branching needed.
// `ai-assistant` — ask Hermiq about the dashboard (search-ai-dashboard-assistant,
// openspec/specs/launchpad-ai-dashboard-assistant). Same LaunchPad-only
// registration pattern as `clock`/`weather`.
// `assigned-cases` — the viewer's open cases from an OpenRegister register,
// dossiq's by default (openspec/changes/assigned-cases-widget).
// `pie-chart` and `graph` — presets of the shared chart stack (ChartHost over
// CnChartWidget) with a source form for a register query or entered values
// (openspec/changes/chart-presets).
// `communities` — the open Talk conversations the viewer may join
// (openspec/changes/engagement-communities). Same LaunchPad-only registration
// pattern as `clock`/`weather`.
// `iframe` — embeds an admin-allow-listed external URL in a sandboxed
// frame, with a client-side graceful-degradation fallback for targets that
// refuse framing (REQ-IFRAME-001..004, openspec/specs/iframe-embed-widget).
// Same LaunchPad-only registration pattern as `clock`/`weather`/`livetile`.
// LaunchPad-specific host wrappers (app-side orchestration, NOT generic
// dashboard widgets — see docs/migration/widget-library-to-ncvue.md).
// `livetile` — server-fetched, ICache-cached data-bound tile
// (REQ-LIVETILE-001..005, openspec/specs/live-data-tile-widget/spec.md). Same
// LaunchPad-only registration pattern as `clock`/`weather`.
// `news` — moved out of nc-vue, whose renderer had no way to fetch a feed.
// LaunchPad owns the feed path, so it owns the widget.
// `search` — the quick-search / launcher bar, formerly runtime-shell chrome
// (openspec/specs/tile-quick-search). Registered below like the other
// LaunchPad-only types.
// `wiki-pages` — search, favourites and recent pages of the wiki, read through
// OpenRegister's XWiki integration (openspec/changes/wiki-widget).
// `work-packages` — open OpenProject work packages through the official
// integration (openspec/changes/work-packages-widget).

/**
 * @typedef {object} WidgetRegistryEntry
 * @property {object} renderer Vue component reference for the dashboard grid
 * @property {object|null} form Vue component reference for the AddWidgetModal sub-form, or null if no form is registered yet
 * @property {object} defaultContent Initial `content` payload for new placements
 * @property {string} displayName Human-readable type name for the type picker
 * @property {string} icon Material Design icon name used in the type picker
 * @property {{graphql?: string[]}} [requires] Soft runtime-source declaration for cross-app widgets (REQ-SAW-001): each `graphql` entry is an app id, or a source named `app:source` or `app.source`, which counts as its app. NEVER a `manifest.dependencies` entry.
 * @property {string} [requiresApp] The app the widget reads through; the picker offers the type only when the initial state's `integrationApps` says it is enabled for the viewer.
 * @property {Array<string>} [requiresAlso] More apps the widget reads through, each of which must be enabled too (the discussion needs Talk and OpenRegister).
 * @property {boolean} [explainsWithoutApp] A placed widget of this type stays on the page without its `requiresApp` and says what it needs (widgets "Without the Activity app", REQ-COMM-004); the picker still does not offer it.
 */

/**
 * Types whose renderer LaunchPad overrides with an in-app host wrapper. Every
 * other type uses the communal renderer verbatim.
 *
 * @type {Record<string, object>}
 */
const RENDERER_OVERRIDES = {
	link: LinkButtonWidget,
	container: ContainerWidget,
	chart: ChartHost,
	'stats-block': StatsBlockHost,
	// integrations-office-tiles: a `create` tile opens the new-file dialog;
	// every other tile still renders through CnDashTileWidget.
	tile: TileHost,
	// REQ-APPTILE-006: the retired app tile renders as the App or link tile in
	// app mode, so an old placement (an import file, a template) still works.
	'app-tile': TileHost,
	// REQ-VID-006: a Nextcloud-file video is resolved for its viewer first.
	video: VideoHost,
	// REQ-ASET-023: an image the allowed websites refuse says why.
	image: ImageHost,
	// REQ-WDG-075..081: a footer sum, a next-step column and app row links
	// around the library list; a placement without them renders as before.
	'object-list': ObjectListHost,
}

/**
 * Communal types LaunchPad offers although the app-dashboard set leaves them
 * out: the map (board LpManagement, "Public space reports on the map").
 *
 * @type {string[]}
 */
const EXTRA_TYPES = ['map']

/**
 * Types whose form LaunchPad supplies even though the communal entry is
 * `form: null` (renderer-only in OpenBuild). The forms need LaunchPad-injected
 * context, so they live here rather than in the shared registry.
 *
 * @type {Record<string, object>}
 */
const FORM_OVERRIDES = {
	// widget-content-forms-board-sync (REQ-CAL-020, REQ-IMG-020): the content
	// forms as board LpConfigureWidget draws them.
	calendar: CalendarWidgetForm,
	image: ImageWidgetForm,
	people: PeopleForm,
	'spend-analytics': SpendAnalyticsForm,
	'nc-widget': NcDashboardForm,
	// launcher-tile-sorting: the communal fields plus "Sort tiles".
	container: ContainerWidgetForm,
	// REQ-VID-005: the URL is checked by the parse endpoint.
	video: VideoWidgetForm,
}

/**
 * Types no longer offered in the picker; their placements still render.
 * `app-tile` is the App or link tile in app mode now (REQ-APPTILE-001).
 * `app-tiles`, the multi-tile, is a well listing each viewer's apps now; its
 * renderer stays one release for a template or import met before conversion
 * (layout-widgets-replace-multi-tile D4).
 * `markdown` is Text in Markdown mode now; a repair step converts each one
 * (#3777).
 *
 * @type {string[]}
 */
export const RETIRED_TYPES = ['app-tile', 'app-tiles', 'markdown']

/**
 * Types every dashboard has exactly one of, created with the dashboard and
 * never added, duplicated or removed by hand: the title (REQ-TTL-002).
 *
 * @type {string[]}
 */
export const COMPULSORY_TYPES = ['title']

// REQ-APPTILE-001: one widget, "App or link tile", in place of the App tile
// and the link tile. It keeps the key `tile`: every link tile already is one.
// New tiles start as a link with white text; the form chooses the mode.
// A placed Spend analytics without financeq shows its own empty state
// ('No spend data: financeq is not installed', REQ-SAW-005), so the page keeps
// it; Add widget still offers it only where financeq or procest is enabled.
// @spec openspec/specs/launchpad-spend-analytics-widget/spec.md
if (cnGetWidgetTypeEntry('spend-analytics')) {
	registerDashboardWidget('spend-analytics', {
		...cnGetWidgetTypeEntry('spend-analytics'),
		explainsWithoutApp: true,
	})
}

if (cnGetWidgetTypeEntry('tile')) {
	const base = cnGetWidgetTypeEntry('tile')
	registerDashboardWidget('tile', {
		...base,
		displayName: 'App or link tile',
		defaultContent: {
			...(base.defaultContent || {}),
			mode: 'link',
			textColour: 'white',
		},
	})
}

// The chart: LaunchPad's ChartHost reads texts beside the communal `props`
// (a bar list's footnote and total line, the card's header link, an endpoint's
// refusal and series name; team lead start, REQ-TLS-001). They are reader
// texts, so they are translatable like the communal ones and resolve in the
// reader's language (REQ-WTL-008); lib/widget-text-paths.json lists the same.
// Board conduction/LpCommercial adds the series names of a bucketed chart, the
// weighted bar's label, the target lines' labels and the empty state's link.
export const CHART_HOST_TEXT_PATHS = [
	'footnote',
	'barListTotal',
	'headerLink.label',
	'endpointSource.refusedLabel',
	'endpointSource.series[].name',
	'dataSource.bucket.name',
	'dataSource.bucket.sources[].name',
	'barListWeighted.label',
	'referenceLines[].label',
	'emptyAction.label',
]
if (cnGetWidgetTypeEntry('chart')) {
	const base = cnGetWidgetTypeEntry('chart')
	const declared = Array.isArray(base.translatable) ? base.translatable : []
	registerDashboardWidget('chart', {
		...base,
		// The form of Graph and Pie chart: the period is explained once, by
		// its "Date field for the period", not by the kit's date-chip hint (#3735).
		form: ChartSourceForm,
		translatable: [
			...declared,
			...CHART_HOST_TEXT_PATHS.filter((path) => !declared.includes(path)),
		],
	})
}

// The stat tile: the kit declares its label and caption as reader texts, but
// the tile also draws a note line under the number (board LpStart's "Mijn
// werk" tiles). That is a reader text too, so it resolves in the reader's
// language (REQ-WTL-008); lib/widget-text-paths.json lists the same. So is the
// empty text a tile without a source shows in place of a number ("Nog niet
// gekoppeld", board conduction/LpToday).
export const STAT_HOST_TEXT_PATHS = ['note', 'emptyText']
if (cnGetWidgetTypeEntry('stat')) {
	const base = cnGetWidgetTypeEntry('stat')
	const declared = Array.isArray(base.translatable) ? base.translatable : []
	registerDashboardWidget('stat', {
		...base,
		translatable: [
			...declared,
			...STAT_HOST_TEXT_PATHS.filter((path) => !declared.includes(path)),
		],
	})
}

/**
 * Add reader texts to a kit widget type's translatable paths.
 *
 * @param {string} type The widget type.
 * @param {Array<string>} paths The paths to add.
 * @return {void}
 */
function addTranslatable(type, paths) {
	const base = cnGetWidgetTypeEntry(type)
	if (base) {
		const declared = Array.isArray(base.translatable) ? base.translatable : []
		registerDashboardWidget(type, {
			...base,
			translatable: [
				...declared,
				...paths.filter((path) => !declared.includes(path)),
			],
		})
	}
}

// The object list and the table: a column's `secondary` line ("{identifier}
// · termijn {deadline|longdate}") sits under its value, a column's `valueWhen` names the cell's
// value by row rules ("In de route" for a running approval route), and a
// badge draws that value; a date column's `due` labels word a deadline
// ("vandaag", "nog {count} dagen"). They are reader texts, so they resolve in
// the reader's language (REQ-WTL-008); lib/widget-text-paths.json lists the same.
const DUE_LABEL_PATHS = [
	'todayLabel',
	'overdueLabel.one',
	'overdueLabel.other',
	'upcomingLabel.one',
	'upcomingLabel.other',
].map((path) => `columns[].widgetProps.due.${path}`)
export const ROW_LIST_HOST_TEXT_PATHS = [
	'columns[].secondary',
	'columns[].valueWhen[].value',
	...DUE_LABEL_PATHS,
]
// The object list's footer sum line and a next-step column's empty label
// (ObjectListHost, REQ-WDG-075 and -081) are reader texts too.
export const OBJECT_LIST_HOST_TEXT_PATHS = [
	'footerSum.text',
	'columns[].nextStep.emptyLabel',
]
addTranslatable('object-list', [
	...ROW_LIST_HOST_TEXT_PATHS,
	...OBJECT_LIST_HOST_TEXT_PATHS,
])
addTranslatable('table', ROW_LIST_HOST_TEXT_PATHS)

// The people strip: its presence line ("{total} collega's, {present}
// aanwezig") and its header link with the text before it are reader texts
// (REQ-WTL-008); lib/widget-text-paths.json lists the same.
export const PEOPLE_HOST_TEXT_PATHS = [
	'presenceSummaryText',
	'headerLink.label',
	'headerLink.lead',
]
addTranslatable('people', PEOPLE_HOST_TEXT_PATHS)

// The meter's segment names and the object table's column heads, empty text
// and empty-state link (board conduction/LpCommercial) are reader texts too;
// lib/widget-text-paths.json lists the same.
export const GAUGE_HOST_TEXT_PATHS = ['segments[].label']
export const OBJECT_TABLE_HOST_TEXT_PATHS = [
	'columns[].label',
	'emptyText',
	'emptyAction.label',
]
addTranslatable('gauge', GAUGE_HOST_TEXT_PATHS)
addTranslatable('object-table', OBJECT_TABLE_HOST_TEXT_PATHS)

// The shared bundle (beta.155) exports CnNcWidgetWidget but its self-
// registration side-effect is absent from the published dist, so
// `getWidgetTypeEntry('nc-widget')` resolves to null. That drops every existing
// `nc-widget` placement onto WidgetRenderer's legacy callback path — which keys
// the OCA.Dashboard callback on the literal id `nc-widget` (never registered) —
// so proxied Nextcloud dashboard widgets (Recommended files, Activity, Deals…)
// render as blank cards. Register the renderer here so the placements resolve to
// CnNcWidgetWidget (native callback + OCS item-list fallback). Guarded on the
// live catalog so this becomes a no-op once nc-vue ships the registration; the
// FORM_OVERRIDES loop below then layers LaunchPad's config form on top.
if (!cnGetWidgetTypeEntry('nc-widget')) {
	registerDashboardWidget('nc-widget', {
		renderer: CnNcWidgetWidget,
		form: null,
		defaultContent: {
			widgetId: '',
			displayMode: 'vertical',
		},
		displayName: 'Nextcloud widget',
		icon: 'ViewDashboard',
	})
}

// `tabs`: a container with tabs, each tab an inner grid like a well's
// (layout-widgets-replace-multi-tile D1). The communal `tabs` type is a
// detail-page widget over sibling definitions; a dashboard's Tabs holds its own
// placements, so LaunchPad registers its own renderer and form for the type.
registerDashboardWidget('tabs', {
	// The texts a reader sees, a value per dashboard language (REQ-WTL-008).
	translatable: ['title', 'tabs[].title'],
	renderer: TabsWidget,
	form: TabsWidgetForm,
	defaultContent: {
		title: '',
		tabs: [],
	},
	// The Add widget miniature draws two tabs (add-widget-dialog-with-miniatures).
	sampleContent: {
		tabs: [
			{ id: 'sample-1', title: 'Team', placements: [] },
			{ id: 'sample-2', title: 'Projects', placements: [] },
		],
	},
	displayName: 'Tabs',
	icon: 'TabPlus',
	ownsTitle: true,
})

// `clock` — fully client-side ambient tile (REQ-CLOCK-001..003). Always
// (re-)registered here since it is a LaunchPad-only type, never supplied by
// the communal nc-vue catalog.
registerDashboardWidget('ai-assistant', {
	renderer: AiAssistantWidget,
	form: AiAssistantWidgetForm,
	defaultContent: {
		agentUuid: '',
	},
	displayName: 'Assistant',
	icon: 'RobotOutline',
	// #3733: Add widget offers it only where Hermiq answers its questions;
	// a placed Assistant without Hermiq keeps its own message (REQ-ADA-004),
	// so the page keeps it instead of leaving it out (shownForViewer).
	requiresApp: 'hermiq',
	explainsWithoutApp: true,
	// The chat panel needs a wide screen: board LpMobile names "Assistent"
	// among the widgets a phone hides (REQ-MRA-007).
	mobileReady: false,
})

// `attention`: "First today", the ranked list of what the user's apps say
// needs attention (openspec/specs/attention-feed). LaunchPad-only: it reads
// LaunchPad's own sources endpoint. Same registration pattern as `clock`.
registerDashboardWidget('attention', {
	renderer: AttentionWidget,
	form: AttentionWidgetForm,
	defaultContent: {
		limit: 5,
	},
	displayName: 'First today',
	// The heading, its note and each own source's title, reason, per-record
	// lines and action label are what the reader sees of a source (board
	// LpStart "Vandaag eerst"), so they resolve in the reader's language (REQ-WTL-008).
	translatable: [
		'title',
		'headerNote',
		'sources[].title',
		'sources[].reason',
		'sources[].recordTitle',
		'sources[].recordReason',
		'sources[].action.label',
	],
	icon: 'AlertCircleOutline',
})

// `colleague-activity`: what colleagues did recently, filtered server-side to
// what the reader may see (dashboards-and-who-may-see-them REQ-DWMS-007).
registerDashboardWidget('colleague-activity', {
	renderer: ColleagueActivityWidget,
	form: ColleagueActivityWidgetForm,
	defaultContent: {
		limit: 10,
		days: 7,
	},
	displayName: 'Colleague activity',
	icon: 'AccountMultipleOutline',
	// #3485: read from the Activity app; not offered without it.
	requiresApp: 'activity',
})

// `recent-work`: "Verder waar u was" on LpToday, the reader's own recent
// work from the Activity app.
registerDashboardWidget('recent-work', {
	renderer: RecentWorkWidget,
	form: RecentWorkWidgetForm,
	defaultContent: {
		limit: 6,
	},
	displayName: 'Recent work',
	icon: 'History',
	requiresApp: 'activity',
	// A placed one says "Recent work needs the Activity app." (widgets spec).
	explainsWithoutApp: true,
})

// `activity-report`: a person's activity per type and per day, with the purpose
// shown whenever it is about a named person; the server gates who may read whom
// and logs every such read (dashboards-and-who-may-see-them REQ-DWMS-005/006).
registerDashboardWidget('activity-report', {
	renderer: ActivityReportWidget,
	form: ActivityReportWidgetForm,
	defaultContent: {
		days: 30,
	},
	displayName: 'Activity report',
	icon: 'CalendarMonthOutline',
	// #3733: read from the Activity app; not offered without it.
	requiresApp: 'activity',
})

// `status-report`: a dated status report on one body of work, prefilled by the
// product and kept with the person's rating and summary; the kept report says
// which values were computed and which were written (REQ-DWMS-004).
registerDashboardWidget('status-report', {
	renderer: StatusReportWidget,
	form: StatusReportWidgetForm,
	defaultContent: {},
	displayName: 'Status report',
	icon: 'ClipboardTextOutline',
})

// REQ-STL-001: board LpManagement's Compliance and Security and access cards,
// rows with a line under each and the value in a coloured pill, written in
// the widget (no source).
registerDashboardWidget('status-list', {
	// The texts a reader sees, a value per dashboard language (REQ-WTL-008).
	translatable: ['rows[].label', 'rows[].note', 'rows[].value', 'link.label'],
	renderer: StatusListWidget,
	form: StatusListWidgetForm,
	defaultContent: { rows: [] },
	displayName: 'Status list',
	icon: 'FormatListChecks',
})

registerDashboardWidget('clock', {
	renderer: ClockWidget,
	form: ClockWidgetForm,
	defaultContent: {
		style: 'digital',
		hourFormat: 'auto',
		timezone: '',
		showDate: true,
	},
	displayName: 'Clock',
	icon: 'ClockOutline',
})

// `weather` — server-fetched, ICache-cached ambient tile (REQ-WEATHER-
// 001..003). Same LaunchPad-only registration pattern as `clock`.
registerDashboardWidget('communities', {
	renderer: CommunitiesWidget,
	form: CommunitiesWidgetForm,
	defaultContent: {
		title: '',
		onlyPinned: false,
	},
	displayName: 'Communities',
	icon: 'AccountGroupOutline',
	// #3485: Talk conversations; not offered without Talk.
	requiresApp: 'spreed',
	// REQ-COMM-004: a placed one says Communities need Nextcloud Talk.
	explainsWithoutApp: true,
	// #3488: the form has its own Title, so Set up widget shows no second one.
	ownsTitle: true,
})

// `discussion`: the Talk conversation of the open dashboard
// (dashboard-discussion-widget REQ-LEAF-002), placed like any widget instead
// of the fixed panel the page used to show above the grid. The leaf lives in
// OpenRegister and the room in Talk, so the picker offers it only with both.
registerDashboardWidget('discussion', {
	renderer: DiscussionWidget,
	form: DiscussionWidgetForm,
	defaultContent: {},
	displayName: 'Discussion',
	icon: 'ForumOutline',
	requiresApp: 'spreed',
	requiresAlso: ['openregister'],
})

registerDashboardWidget('weather', {
	renderer: WeatherWidget,
	form: WeatherWidgetForm,
	defaultContent: {
		location: '',
		unitsOverride: '',
	},
	displayName: 'Weather',
	icon: 'WeatherPartlyCloudy',
})

// `livetile` — server-fetched, ICache-cached data-bound tile (REQ-LIVETILE-
// 001..005). Same LaunchPad-only registration pattern as `clock`/`weather`.
registerDashboardWidget('livetile', {
	// The texts a reader sees, a value per dashboard language (REQ-WTL-008).
	translatable: ['label', 'format.suffix', 'mapping[].label'],
	renderer: LiveTileWidget,
	form: LiveTileWidgetForm,
	defaultContent: {
		label: '',
		sourceMode: 'url',
		url: '',
		sourceId: '',
		valueExpr: '',
		refresh: 300,
		format: { prefix: '', suffix: '', thousands: false },
		badge: { thresholds: [] },
		linkUrl: '',
		linkTarget: 'same-tab',
	},
	displayName: 'Live-data tile',
	icon: 'ChartLine',
	// The form draws the whole Opmaak part of board LpConfigureWidget itself
	// (Title, Colour, Border, Show title; no icon): it is the window's one
	// Appearance section, so the modal adds none (widget-config-dialog-board).
	ownsTitle: true,
	ownsBackground: true,
	ownsIcon: true,
})

// `iframe` — embeds an admin-allow-listed external URL in a sandboxed
// frame (REQ-IFRAME-001..004). Same LaunchPad-only registration pattern as
// `clock`/`weather`/`livetile`.
registerDashboardWidget('iframe', {
	// The texts a reader sees, a value per dashboard language (REQ-WTL-008).
	translatable: ['title'],
	renderer: IframeWidget,
	form: IframeWidgetForm,
	defaultContent: {
		url: '',
		title: '',
		height: 400,
		aspect: 'none',
		sandbox: ['allow-scripts', 'allow-same-origin'],
		allowListChecked: false,
	},
	displayName: 'Embedded page',
	icon: 'Web',
})

// `search` — the dashboard quick-search / launcher bar (REQ-QSEARCH-001,
// REQ-QSEARCH-005). Until this change it was page chrome rendered
// unconditionally by `WorkspaceApp.vue`; it is now placed like any other
// widget, so an author decides whether a dashboard has one at all and where it
// sits. Same LaunchPad-only registration pattern as `clock`/`weather`/
// `livetile`/`iframe`.
registerDashboardWidget('search', {
	// The texts a reader sees, a value per dashboard language (REQ-WTL-008).
	translatable: ['placeholder'],
	renderer: SearchWidget,
	form: SearchWidgetForm,
	defaultContent: {
		// Empty = the built-in placeholder, which advertises / and Ctrl+K.
		placeholder: '',
		// Empty = inherit the admin `quicksearch_fallback_target` setting, so
		// a freshly-placed widget matches the old shell bar's behaviour.
		fallbackTarget: '',
	},
	displayName: 'Search',
	icon: 'Magnify',
})

// REQ-CWF-007: the active filters as a card the owner places on the grid
// (LpDemoDrilldown draws it under the counters); the page then shows no panel
// of its own above the dashboard.
registerDashboardWidget('active-filters', {
	renderer: ActiveFiltersWidget,
	form: ActiveFiltersWidgetForm,
	defaultContent: {},
	displayName: 'Active filters',
	icon: 'FilterVariant',
	minHeight: 1,
})

// REQ-WDG-031: "Tussenkop" of boards LpIntranet and LpWorkspace, a heading on
// the page ground; the label widget's group heading has no line of
// explanation, so this is a type of its own.
registerDashboardWidget('section-heading', {
	// The texts a reader sees, a value per dashboard language (REQ-WTL-008).
	translatable: ['title', 'description', 'link.label'],
	renderer: SectionHeadingWidget,
	form: SectionHeadingWidgetForm,
	defaultContent: {
		title: '',
		description: '',
	},
	displayName: 'Section heading',
	icon: 'FormatHeader1',
	// Its Content title is the heading; no second chrome Title (#3488).
	ownsTitle: true,
	// One row, as the boards draw it. Under the grid's two-row minimum a
	// heading seeded one row high grew into the tiles below it, and the grid
	// moved it under every other widget.
	minHeight: 1,
})

// dashboard-title-widget REQ-TTL-001: the dashboard's name as the page's h1
// with one subline, in the grid on the page ground (board LpTitleWidget). It
// stores no title text: the page provides the dashboard.
registerDashboardWidget('title', {
	renderer: TitleWidget,
	form: TitleWidgetForm,
	// REQ-TTL-010: the summary sentence and its count forms are reader texts,
	// and so are the figures' labels, captions and notes and the date line's
	// context (lib/widget-text-paths.json).
	translatable: [
		'summary.text',
		'summary.counts[].one',
		'summary.counts[].other',
		'figures[].label',
		'figures[].caption',
		'figures[].note',
		'dateLineContext',
		'kindText',
	],
	defaultContent: {
		subline: 'greeting',
		greeting: true,
		showDate: true,
		showWeek: true,
	},
	displayName: 'Title',
	icon: 'FormatTitle',
	minWidth: 3,
	minHeight: 1,
	compulsory: true,
	// REQ-TTL-005: the subline is the window's only setting. The title is the
	// dashboard's name, so the window has no Appearance block (title, colour,
	// icon, show title) and no translatable chrome title.
	noChrome: true,
})

// today-first-widget REQ-TFW-001..005: the hero a start page opens with, the
// greeting, a sentence of live counts, two actions and the first things of
// today. Its counts and rows are configuration (title summary counts and
// attention sources); it names no app.
registerDashboardWidget('today-first', {
	renderer: TodayFirstWidget,
	form: TodayFirstWidgetForm,
	defaultContent: {
		showDate: true,
		limit: 3,
		sources: [],
	},
	displayName: 'Today first',
	translatable: [
		'summary.text',
		'summary.counts[].one',
		'summary.counts[].other',
		'actions[].label',
		'firstTitle',
		'sources[].title',
		'sources[].reason',
		'sources[].recordTitle',
		'sources[].recordReason',
		'sources[].action.label',
	],
	icon: 'WeatherSunny',
	minWidth: 6,
	minHeight: 3,
})

// wiki-widget REQ-WIKI-001..004: the wiki through OpenRegister's XWiki
// integration; offered only where OpenRegister is enabled for the viewer.
registerDashboardWidget('wiki-pages', {
	renderer: WikiPagesWidget,
	form: WikiPagesWidgetForm,
	defaultContent: {
		space: '',
		limit: 3,
	},
	displayName: 'Wiki',
	icon: 'BookOpenPageVariantOutline',
	requiresApp: 'openregister',
})

// work-packages-widget REQ-WP-001..004: open OpenProject work packages, read
// through integration_openproject with the viewer's own token.
registerDashboardWidget('work-packages', {
	renderer: WorkPackagesWidget,
	form: WorkPackagesWidgetForm,
	defaultContent: {
		scope: 'mine',
		project: '',
		limit: 4,
	},
	displayName: 'My work packages',
	icon: 'ClipboardCheckOutline',
	requiresApp: 'integration_openproject',
	// REQ-WP-008: the label of the card's link to the list in OpenProject.
	translatable: ['listLink'],
})

// assigned-cases-widget REQ-CASES-001..004: the viewer's open cases, deadline
// first, with counts per status; offered and shown only where dossiq is.
registerDashboardWidget('assigned-cases', {
	renderer: AssignedCasesWidget,
	form: AssignedCasesWidgetForm,
	defaultContent: {
		register: 'dossiq',
		schema: 'case',
		limit: 4,
	},
	displayName: 'My cases',
	icon: 'BriefcaseOutline',
	requiresApp: 'dossiq',
})

// dashboard-connections-widget REQ-LP-CONN-005: the connections the widgets
// on this dashboard use, with the state integriq holds; offered only with integriq.
registerDashboardWidget('connections', {
	renderer: ConnectionsWidget,
	form: ConnectionsWidgetForm,
	defaultContent: {},
	displayName: 'Connections of this dashboard',
	icon: 'PowerPlugOutline',
	requiresApp: 'integriq',
})

// chart-presets REQ-CHARTP-001..003: "Cirkeldiagram" and "Grafiek" of board
// LpManagement as presets of the chart stack, not a second one.
registerDashboardWidget('pie-chart', {
	renderer: ChartHost,
	form: ChartSourceForm,
	defaultContent: {
		chartKind: 'donut',
		source: 'register',
		dataSource: {
			register: '',
			schema: '',
			filter: {},
			groupBy: {
				field: '',
				metric: 'count',
				metricField: '',
				sort: 'desc',
				limit: 8,
			},
		},
		showTotal: true,
		legendValues: true,
		legendPosition: 'right',
	},
	displayName: 'Pie chart',
	translatable: ['labels[]'],
	icon: 'ChartDonut',
})

registerDashboardWidget('graph', {
	renderer: ChartHost,
	form: ChartSourceForm,
	defaultContent: {
		chartKind: 'bar',
		source: 'register',
		dataSource: {
			register: '',
			schema: '',
			filter: {},
			bucket: {
				field: '',
				interval: 'month',
				metric: 'count',
				metricField: '',
			},
		},
		legendPosition: 'bottom',
	},
	displayName: 'Graph',
	translatable: ['categories[]', 'series[].name'],
	icon: 'ChartBar',
})

// engagement-announcements REQ-ANN-001..003: targeted news with likes,
// comments and follow per category; notices show as banners instead.
registerDashboardWidget('announcements', {
	renderer: AnnouncementsWidget,
	form: AnnouncementsWidgetForm,
	defaultContent: {
		category: '',
		limit: 10,
		display: 'full',
	},
	displayName: 'Announcements',
	icon: 'BullhornOutline',
	// The renderer draws sample content under `preview`, so the configure
	// window shows it in its Preview section (board LpConfigureWidget).
	preview: true,
})

// `news` — RSS/Atom headlines fetched server-side
// (openspec/specs/news-widget). Registered after the shared catalog import, so
// this entry replaces the communal one while nc-vue still ships it.
registerDashboardWidget('news', {
	renderer: NewsWidget,
	form: NewsWidgetForm,
	defaultContent: {
		feedUrls: [],
		layout: 'list',
		itemLimit: 10,
		showThumbnails: true,
		showSummary: true,
		summaryMaxChars: 200,
		dateFormat: 'relative',
		metadataFilter: null,
	},
	displayName: 'News',
	icon: 'RssBox',
})

// Inject LaunchPad's form-overrides INTO the shared registry so the communal
// CnAddWidgetModal (which reads `dashboardWidgetRegistry` directly) can offer +
// configure these types too — the modal is now the single add/edit surface for
// both LaunchPad and OpenBuild. Grid rendering still uses LaunchPad's
// RENDERER_OVERRIDES via `widgetRegistry`/`getWidgetTypeEntry` below.
// #3488: Container's form carries its own Title (REQ-CONT-007), so Set up
// widget shows no second one under Appearance.
const REGISTRATION_OVERLAYS = { container: { ownsTitle: true } }
for (const [type, form] of Object.entries(FORM_OVERRIDES)) {
	const base = cnGetWidgetTypeEntry(type)
	if (base) {
		registerDashboardWidget(type, {
			...base,
			form,
			...REGISTRATION_OVERLAYS[type],
		})
	}
}

/**
 * Apply LaunchPad's overlay to a communal registry entry: swap in the host
 * renderer / app form when overridden, and re-localise the displayName.
 *
 * @param {string} type the widget type key.
 * @param {WidgetRegistryEntry|null} entry the communal entry (or null).
 * @return {WidgetRegistryEntry|null} the decorated entry, or null when unknown.
 */
function decorate(type, entry) {
	if (!entry) {
		return null
	}
	const out = { ...entry }
	if (RENDERER_OVERRIDES[type]) {
		out.renderer = RENDERER_OVERRIDES[type]
	}
	if (FORM_OVERRIDES[type]) {
		out.form = FORM_OVERRIDES[type]
	}
	if (typeof entry.displayName === 'string' && entry.displayName !== '') {
		out.displayName = t('launchpad', entry.displayName)
	}
	return out
}

/**
 * The app-dashboard widget types LaunchPad offers: the communal app-dashboard
 * set (non-null form) PLUS the types LaunchPad supplies a form for via
 * FORM_OVERRIDES (which the communal registry leaves form-less).
 *
 * @return {string[]} the offerable type keys.
 */
function offerableTypes() {
	const types = new Set(cnListWidgetTypes('app-dashboard'))
	for (const type of [...Object.keys(FORM_OVERRIDES), ...EXTRA_TYPES]) {
		if (cnGetWidgetTypeEntry(type)) {
			types.add(type)
		}
	}
	return [...types]
}

// The communal CnAddWidgetModal names the chosen type from the SHARED
// registry (its type select and option list), not from the decorated copy
// below, so a Dutch reader saw "Live-data tile" in a Dutch dialog (board
// LpConfigureWidget). Write the localised name back into the shared entry for
// every type LaunchPad offers. Assigned directly, not re-registered: it is the
// same entry with its label translated, not an override worth a warning.
for (const type of offerableTypes()) {
	const entry = dashboardWidgetRegistry[type]
	if (entry && typeof entry.displayName === 'string' && entry.displayName !== '') {
		dashboardWidgetRegistry[type] = {
			...entry,
			displayName: t('launchpad', entry.displayName),
		}
	}
}

// widget-menu-actions: a placement's own reader-menu actions
// (`content.menuActions`) carry reader texts, so every type with chrome lists
// their labels as translatable (REQ-WTL-008); lib/widget-text-paths.json lists
// the same. Assigned directly, as the displayName above.
export const MENU_ACTION_TEXT_PATH = 'menuActions[].label'
for (const type of Object.keys(dashboardWidgetRegistry)) {
	const entry = dashboardWidgetRegistry[type]
	if (!entry || entry.noChrome === true) {
		continue
	}
	const declared = Array.isArray(entry.translatable) ? entry.translatable : []
	if (!declared.includes(MENU_ACTION_TEXT_PATH)) {
		dashboardWidgetRegistry[type] = { ...entry, translatable: [...declared, MENU_ACTION_TEXT_PATH] }
	}
}

/**
 * LaunchPad's effective widget registry — the offerable types with LaunchPad's
 * overlay applied. Built once at module load (all widgets self-register when
 * `@conduction/nextcloud-vue` is imported above). Existing-placement lookups
 * that may reference a non-picker type go through `getWidgetTypeEntry`, which
 * resolves the full live catalog.
 *
 * @type {Record<string, WidgetRegistryEntry>}
 */
export const widgetRegistry = Object.fromEntries(
	offerableTypes().map((type) => [
		type,
		decorate(type, dashboardWidgetRegistry[type]),
	]),
)

/**
 * List every addable widget type for the app-dashboard surface: the
 * registry without the retired types.
 *
 * @spec openspec/changes/archive/2026-11-27-app-link-tile-widget/specs/app-tile-widget/spec.md#requirement-the-add-flow-offers-every-app-as-its-own-tile-req-apptile-001
 * @return {string[]} the offerable type keys.
 */
export function listWidgetTypes() {
	// REQ-APPTILE-001: a retired type renders but is not offered; REQ-TTL-002:
	// nor is the title, which every dashboard already has.
	return offerableTypes().filter(
		(type) => !RETIRED_TYPES.includes(type) && !COMPULSORY_TYPES.includes(type),
	)
}

/**
 * Look up a widget type entry (LaunchPad overlay applied), resolving against
 * the full live catalog so existing placements of any type still render.
 * Returns null for unknown types.
 *
 * @param {string} type the widget type key.
 * @return {WidgetRegistryEntry|null} the entry or null.
 */
export function getWidgetTypeEntry(type) {
	return decorate(type, cnGetWidgetTypeEntry(type))
}

/**
 * Return a fresh copy of a type's `defaultContent`, or `{}` for unknown types.
 *
 * @param {string} type the widget type key.
 * @return {object} the default content blob.
 */
export function getDefaultContent(type) {
	return cnGetDefaultContent(type)
}

/**
 * Whether the picker offers a widget type to this viewer: always, unless the
 * type reads through an app (`requiresApp`, `requiresAlso`) that is not enabled for them, or
 * through GraphQL of a set of apps (`requires.graphql`) none of which is
 * (#3733).
 *
 * @param {WidgetRegistryEntry|null} entry The type's entry.
 * @param {Record<string, boolean|string>} integrationApps Which apps are enabled for the viewer; a renamed fleet app answers with its installed id.
 * @return {boolean} Whether to offer it.
 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-picker-offers-the-wiki-only-where-it-can-work-req-wiki-004
 */
export function offeredForViewer(entry, integrationApps) {
	return (
		requiredAppOn(entry?.requiresApp, integrationApps)
		&& (entry?.requiresAlso ?? []).every((app) =>
			requiredAppOn(app, integrationApps),
		)
		&& anyAppOn(entry?.requires?.graphql, integrationApps)
	)
}

/**
 * Whether the page shows a placed widget of this type to the viewer: when
 * the picker would offer it, and also when the type explains itself without
 * its app (`explainsWithoutApp`). Recent work says "Recent work needs the
 * Activity app." and Communities that they need Talk (REQ-COMM-004), so a
 * placed one stays on the page instead of disappearing (#3485 keeps the
 * explanation; #3847 only meant the picker).
 *
 * @param {WidgetRegistryEntry|null} entry The type's entry.
 * @param {Record<string, boolean|string>} integrationApps Which apps are enabled for the viewer.
 * @return {boolean} Whether to show the placement.
 * @spec openspec/specs/widgets/spec.md
 * @spec openspec/specs/communities-widget/spec.md
 */
export function shownForViewer(entry, integrationApps) {
	return (
		entry?.explainsWithoutApp === true
		|| offeredForViewer(entry, integrationApps)
	)
}

/**
 * @param {string|undefined} app The app a type reads through, if any.
 * @param {Record<string, boolean|string>} apps The viewer's enabled apps.
 * @return {boolean} Whether there is none, or it is enabled.
 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-picker-offers-the-wiki-only-where-it-can-work-req-wiki-004
 */
function requiredAppOn(app, apps) {
	return !app || appOn(apps, app)
}

/**
 * @param {Array<string>|undefined} ids The apps of which one must be enabled; a source named `app:source` or `app.source` counts as its app.
 * @param {Record<string, boolean|string>} apps The viewer's enabled apps.
 * @return {boolean} Whether the list is empty or one of them is enabled.
 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-picker-offers-the-wiki-only-where-it-can-work-req-wiki-004
 * @spec openspec/specs/launchpad-spend-analytics-widget/spec.md#requirement-req-saw-001-the-system-shall-register-a-launchpad_spend_analytics-widget-type-discoverable-via-the-unified-add-widget-modal
 */
function anyAppOn(ids, apps) {
	return (
		!Array.isArray(ids)
		|| ids.length === 0
		|| ids.some((id) => appOn(apps, String(id).split(/[:.]/)[0]))
	)
}

/**
 * Whether an app is enabled for the viewer: its own key says so, or a fleet
 * app is installed under that id (`dossiq: 'procest'`).
 *
 * @param {Record<string, boolean|string>} apps The viewer's enabled apps.
 * @param {string} id The app id.
 * @return {boolean}
 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-picker-offers-the-wiki-only-where-it-can-work-req-wiki-004
 */
function appOn(apps, id) {
	const value = apps?.[id]
	return (
		value === true
		|| (typeof value === 'string' && value !== '')
		|| Object.values(apps ?? {}).includes(id)
	)
}
