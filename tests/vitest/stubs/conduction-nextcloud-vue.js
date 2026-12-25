/**
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest stub for `@conduction/nextcloud-vue`.
 *
 * The published package ships a CJS bundle that does `require('foo.vue')`
 * which Vite cannot transform under the unit-test pipeline (vue-loader is
 * a webpack plugin; the @vitejs/plugin-vue2 transform is gated on the
 * Vite resolver, not Node's `require`). Tests that mount these components
 * do not exercise their rendered markup — they only need the symbol to be
 * a valid Vue component object — so we substitute lightweight stubs at
 * the alias layer.
 *
 * Real visual coverage of `@conduction/nextcloud-vue` lives in the
 * upstream package's own test suite.
 *
 * CONSEQUENCE — read this before trusting a green unit run:
 *
 * No unit test in this suite exercises the real
 * `@conduction/nextcloud-vue`. The alias in `vitest.config.js` redirects
 * EVERY import to this file, so library integration is covered ONLY by the
 * Playwright e2e suite. A green unit run is not evidence that the library
 * works — it is evidence that this stub does. The suite structurally
 * cannot catch a library regression: not a breaking prop change, not a
 * renamed event, not a component that renders nothing.
 *
 * That last one is not hypothetical. Earlier in the Vue-3 migration the
 * library shipped a dist whose render wiring had been tree-shaken away, so
 * every `Cn` component rendered as a silent comment node — blank app, zero
 * console errors. The unit suite stayed fully green throughout, because
 * these stubs render fine. Only a browser caught it.
 *
 * Specs that need real component behaviour must opt in deliberately with
 * `vi.mock(...)`, and anything asserting on rendered library markup
 * belongs in `tests/e2e/`.
 *
 * Vue 3 no longer hands `h` to the render function as its first argument —
 * it is imported from `vue` instead, and the vnode data object is flat
 * (`h('img', { src })`) rather than Vue 2's nested `{ attrs: { src } }`.
 */

import { h } from 'vue'

// The real loader: a registry entry built with it behaves as in the app.
export {
	lazyComponent,
	loadLazyComponent,
	resolveLazyComponent,
} from '@conduction/nextcloud-vue/src/utils/lazyComponent.js'

const stub = (name) => ({ name, render: () => h('div') })

export const NcModal = stub('NcModal')
export const NcButton = stub('NcButton')
export const NcActions = stub('NcActions')
export const NcActionButton = stub('NcActionButton')
export const NcActionSeparator = stub('NcActionSeparator')
export const CnIcon = stub('CnIcon')
export const NcTextField = stub('NcTextField')
export const NcPasswordField = stub('NcPasswordField')
export const NcNoteCard = stub('NcNoteCard')
export const NcSelect = stub('NcSelect')
export const NcEmptyContent = stub('NcEmptyContent')
export const NcAppNavigation = stub('NcAppNavigation')
export const NcAppContent = stub('NcAppContent')
export const NcContent = stub('NcContent')
export const NcDashboardWidget = stub('NcDashboardWidget')
export const NcCheckboxRadioSwitch = stub('NcCheckboxRadioSwitch')
export const NcLoadingIcon = stub('NcLoadingIcon')
export const CnWidgetWrapper = stub('CnWidgetWrapper')
export const CnWidgetEditCog = stub('CnWidgetEditCog')
export const CnWidgetPicker = stub('CnWidgetPicker')
export const CnContextMenu = stub('CnContextMenu')
// The kit's cursor variables (useContextMenu.js), real values.
export const CTX_MENU_CSS_VAR_X = '--cn-ctx-menu-x'
export const CTX_MENU_CSS_VAR_Y = '--cn-ctx-menu-y'
export const CTX_MENU_DATA_ATTR = 'data-cn-ctx-menu'
export const CnWidgetStyleEditorModal = stub('CnWidgetStyleEditorModal')
// The kit's widget settings window (hydra shared-page-editor-kit 2.3).
export const CnWidgetSettingsModal = stub('CnWidgetSettingsModal')
export const CnDashboardGrid = stub('CnDashboardGrid')
export const CnIconPicker = stub('CnIconPicker')
export const CnIconBrowser = stub('CnIconBrowser')
// The admin page's own tour (runtime-shell REQ-SHELL-011): the overlay and
// the seen-version persistence. A spec that needs the real behaviour mocks
// the module with the library's own composable (see adminWalkthrough.spec.js).
export const CnWalkthrough = stub('CnWalkthrough')
// Renders its action and fact slots, so a page's own buttons in the card mount.
export const CnVersionInfoCard = {
	name: 'CnVersionInfoCard',
	props: [
		'appName',
		'appVersion',
		'configuredVersion',
		'isUpToDate',
		'look',
		'description',
		'showAppName',
		'inlineUpToDate',
		'compact',
	],
	render() {
		return h('div', [
			this.$slots.actions?.(),
			this.$slots['additional-items']?.(),
		])
	},
}
export const loadWalkthroughSeenVersion = async () => ''
export const persistWalkthroughSeenVersion = async () => false
// Bundled NL-government icon catalogues (self-contained data URIs in the real
// library). A small grouped stand-in is enough for the pickers to build a
// non-empty list; `NL_DESIGN_ICONS` is the flat combined list.
export const NL_DESIGN_ICON_GROUPS = [
	{
		key: 'rvo',
		label: 'RVO',
		icons: [
			{
				id: 'rvo-star',
				label: 'Star',
				url: 'data:image/svg+xml;base64,U1RBUg==',
			},
		],
	},
	{
		key: 'den-haag',
		label: 'Den Haag',
		icons: [
			{
				id: 'dh-bell',
				label: 'Bell',
				url: 'data:image/svg+xml;base64,QkVMTA==',
			},
		],
	},
]
export const NL_DESIGN_ICONS = NL_DESIGN_ICON_GROUPS.flatMap((g) => g.icons)

// Icon-catalogue adapters — normalize an icon source into CnIconBrowser's
// catalogue shape. Real logic mirrored thinly so the launchpad icon-catalogue
// service builds a valid array in tests.
export function mdiCatalogue(ns) {
	return Object.keys(ns || {})
		.filter((k) => k.startsWith('mdi') && typeof ns[k] === 'string')
		.map((k) => ({
			key: k,
			label: k,
			value: ns[k],
			search: k.toLowerCase(),
			path: ns[k],
		}))
}
export function vmdiCatalogue(ctx) {
	return (ctx && ctx.keys ? ctx.keys() : []).map((f) => {
		const key = f.replace(/^\.\//, '').replace(/\.vue$/, '')
		return {
			key,
			label: key,
			value: key,
			search: key.toLowerCase(),
			component: stub(key),
		}
	})
}
// Faithful enough to mirror the real renderer: <img> for URLs, inline <svg>
// for SVG path strings, else a placeholder <div>. Keeps icon-rendering unit
// tests (e.g. org-nav REQ-ONAV-006) meaningful without the CJS .vue bundle.
export const CnDashboardIcon = {
	name: 'CnDashboardIcon',
	props: {
		name: { type: String, default: null },
		size: { type: Number, default: 20 },
		alt: { type: String, default: null },
	},
	computed: {
		isUrl() {
			return (
				typeof this.name === 'string'
				&& (this.name.startsWith('/') || this.name.startsWith('http'))
			)
		},
		isPath() {
			return (
				!this.isUrl
				&& typeof this.name === 'string'
				&& /^[Mm][\d\s.,-]/.test(this.name)
			)
		},
	},
	render() {
		if (this.isUrl) {
			return h('img', {
				src: this.name,
				alt: this.alt || 'icon',
				width: this.size,
				height: this.size,
			})
		}
		if (this.isPath) {
			return h(
				'svg',
				{ viewBox: '0 0 24 24', width: this.size, height: this.size },
				[h('path', { d: this.name })],
			)
		}
		return h('div')
	},
}
export function getDashboardColumnOpts() {
	return {
		breakpoints: [],
		layout: 'moveScale',
		breakpointForWindow: true,
	}
}
export const placeNewWidget = () => ({ x: 0, y: 0, w: 4, h: 4, pushed: [] })
export const DASHBOARD_ICONS = { ViewDashboard: {}, Star: {} }
export const DEFAULT_ICON = 'ViewDashboard'
export const getIconComponent = () => ({})
export function isCustomIconUrl(n) {
	return typeof n === 'string' && (n.startsWith('/') || n.startsWith('http'))
}

// Dashboard widget library (v2) — renderers + config forms now sourced from
// @conduction/nextcloud-vue and aliased in widgetRegistry.js. Stubbed here so
// the registry's `renderer`/`form` entries are valid component objects.
// Renders an identifiable element so registry-dispatch tests (e.g.
// ContainerWidget recursive dispatch) can assert the child rendered.
export const CnLabelWidget = {
	name: 'CnLabelWidget',
	render: () => h('div', { class: 'cn-label-widget' }),
}
export const CnTextWidget = stub('CnTextWidget')
export const CnImageWidget = stub('CnImageWidget')
export const CnLinkButtonWidget = stub('CnLinkButtonWidget')
export const CnFilesWidget = stub('CnFilesWidget')
export const CnNcWidgetWidget = stub('CnNcWidgetWidget')
export const CnHeaderWidget = stub('CnHeaderWidget')
export const CnDividerWidget = stub('CnDividerWidget')
export const CnVideoWidget = stub('CnVideoWidget')
export const CnQuicklinksWidget = stub('CnQuicklinksWidget')
export const CnLinksWidget = stub('CnLinksWidget')
export const CnMenuWidget = stub('CnMenuWidget')
export const CnPeopleWidget = stub('CnPeopleWidget')
export const CnNewsWidget = stub('CnNewsWidget')
export const CnSpendAnalyticsWidget = stub('CnSpendAnalyticsWidget')
export const CnCalendarWidget = stub('CnCalendarWidget')
// Functional contract stub (data + updateField + assembledContent + validate +
// emits update:content) so CnAddWidgetModal logic tests can drive a sub-form.
export const CnLabelWidgetForm = {
	name: 'CnLabelWidgetForm',
	props: {
		editingWidget: { type: Object, default: null },
		value: { type: Object, default: () => ({}) },
	},
	data() {
		const initial = this.editingWidget?.content || this.value || {}
		return {
			text: initial.text ?? '',
			fontSize: initial.fontSize ?? '16px',
			color: initial.color ?? '',
			backgroundColor: initial.backgroundColor ?? '',
			fontWeight: initial.fontWeight ?? 'bold',
			textAlign: initial.textAlign ?? 'center',
		}
	},
	computed: {
		assembledContent() {
			return {
				text: this.text,
				fontSize: this.fontSize,
				color: this.color,
				backgroundColor: this.backgroundColor,
				fontWeight: this.fontWeight,
				textAlign: this.textAlign,
			}
		},
	},
	methods: {
		updateField(field, val) {
			this[field] = val
			this.$emit('update:content', this.assembledContent)
		},
		validate() {
			return typeof this.text === 'string' && this.text.trim() !== ''
				? []
				: ['Label text is required']
		},
	},
	render() {
		return h('div', { class: 'cn-label-widget-form' })
	},
}
export const CnTextWidgetForm = stub('CnTextWidgetForm')
export const CnImageWidgetForm = stub('CnImageWidgetForm')
export const CnLinkButtonWidgetForm = stub('CnLinkButtonWidgetForm')
export const CnNcDashboardWidgetForm = stub('CnNcDashboardWidgetForm')
export const CnHeaderWidgetForm = stub('CnHeaderWidgetForm')
export const CnDividerWidgetForm = stub('CnDividerWidgetForm')
export const CnFilesWidgetForm = stub('CnFilesWidgetForm')
export const CnPeopleWidgetForm = stub('CnPeopleWidgetForm')
export const CnQuicklinksWidgetForm = stub('CnQuicklinksWidgetForm')
export const CnNewsWidgetForm = stub('CnNewsWidgetForm')
export const CnVideoWidgetForm = stub('CnVideoWidgetForm')
export const CnCalendarWidgetForm = stub('CnCalendarWidgetForm')
export const CnLinksWidgetForm = stub('CnLinksWidgetForm')
export const CnMenuWidgetForm = stub('CnMenuWidgetForm')
export const CnContainerWidgetForm = stub('CnContainerWidgetForm')
export const CnDashTileWidget = stub('CnDashTileWidget')

// The board look's stylesheet switch; nothing to switch in jsdom.
export function enableBoardLookStyle() {
	return false
}
export const CnDashTileWidgetForm = stub('CnDashTileWidgetForm')
export const CnSpendAnalyticsWidgetForm = stub('CnSpendAnalyticsWidgetForm')
// Analytics widgets (OpenBuild parity) — renderers + config forms.
export const CnStatWidget = stub('CnStatWidget')
export const CnAppTilesWidget = stub('CnAppTilesWidget')
export const CnAppTilesWidgetForm = stub('CnAppTilesWidgetForm')
export const CnAppTile = stub('CnAppTile')
export const CnAppTileWidget = stub('CnAppTileWidget')
export const CnAppTileWidgetForm = stub('CnAppTileWidgetForm')
export const CnStatusList = stub('CnStatusList')
export function appTileColourValue(key, appId = '') {
	return `var(--cn-app-tile-${key || appId})`
}
export const CnGroupedMenu = stub('CnGroupedMenu')
export const CnStatWidgetForm = stub('CnStatWidgetForm')
export const CnDeltaWidget = stub('CnDeltaWidget')
export const CnDeltaWidgetForm = stub('CnDeltaWidgetForm')
export const CnGaugeWidget = stub('CnGaugeWidget')
export const CnGaugeWidgetForm = stub('CnGaugeWidgetForm')
export const CnObjectListWidget = stub('CnObjectListWidget')
export const CnObjectListWidgetForm = stub('CnObjectListWidgetForm')
export const CnChartWidget = stub('CnChartWidget')
export const CnChartWidgetForm = stub('CnChartWidgetForm')
// Declares its props, so a host's hand-over can be asserted (StatsBlockHost
// without a data source, review item 30).
export const CnStatsBlock = {
	name: 'CnStatsBlock',
	props: [
		'title',
		'count',
		'breakdown',
		'countLabel',
		'variant',
		'showZeroCount',
		'horizontal',
	],
	render: () => h('div'),
}
export const CnStatsBlockWidget = stub('CnStatsBlockWidget')
export const CnStatsBlockWidgetForm = stub('CnStatsBlockWidgetForm')
export const CnMapWidget = stub('CnMapWidget')
export const CnMapWidgetForm = stub('CnMapWidgetForm')

// Communal dashboard widget catalog stub — mirrors nc-vue's
// `dashboardWidgetRegistry` so launchpad's widgetRegistry (which now CONSUMES
// it) resolves types. The four `form: null` types (calendar/people/
// spend-analytics/nc-widget) match the real catalog; launchpad re-adds their
// forms via its FORM_OVERRIDES overlay.
// Each entry uses the REAL component stub as renderer/form so registry-dispatch
// tests (e.g. ContainerWidget rendering `.cn-label-widget`) and form-driven
// tests work. `form: null` for the four communal form-less types (launchpad
// re-adds those forms via FORM_OVERRIDES). defaultContent mirrors the real
// registrations for the types unit tests assert (label fully; others minimal).
const _DASH = {
	label: {
		renderer: CnLabelWidget,
		form: CnLabelWidgetForm,
		defaultContent: {
			text: '',
			fontSize: '16px',
			color: '',
			backgroundColor: '',
			fontWeight: 'bold',
			textAlign: 'center',
		},
	},
	text: {
		renderer: CnTextWidget,
		form: CnTextWidgetForm,
		defaultContent: {
			text: '',
			fontSize: '14px',
			color: '',
			backgroundColor: '',
			textAlign: 'left',
			contentMode: 'markdown',
			tableMode: false,
			tableData: null,
		},
	},
	image: {
		renderer: CnImageWidget,
		form: CnImageWidgetForm,
		defaultContent: { url: '', alt: '', link: '', fit: 'cover' },
	},
	link: {
		renderer: CnLinkButtonWidget,
		form: CnLinkButtonWidgetForm,
		defaultContent: {
			label: '',
			url: '',
			icon: '',
			actionType: 'external',
			backgroundColor: '',
			textColor: '',
			displayMode: 'button',
			listOrientation: 'vertical',
			listItemGap: 'normal',
			links: [],
		},
	},
	divider: {
		renderer: CnDividerWidget,
		form: CnDividerWidgetForm,
		defaultContent: {
			style: 'line',
			lineColor: '',
			lineThickness: 1,
			lineStyle: 'solid',
			whitespaceSize: 'medium',
			headingText: '',
		},
	},
	header: {
		renderer: CnHeaderWidget,
		form: CnHeaderWidgetForm,
		defaultContent: {},
	},
	quicklinks: {
		renderer: CnQuicklinksWidget,
		form: CnQuicklinksWidgetForm,
		defaultContent: {},
	},
	video: { renderer: CnVideoWidget, form: CnVideoWidgetForm, defaultContent: {} },
	news: { renderer: CnNewsWidget, form: CnNewsWidgetForm, defaultContent: {} },
	tile: {
		renderer: CnDashTileWidget,
		form: CnDashTileWidgetForm,
		defaultContent: {},
	},
	links: { renderer: CnLinksWidget, form: CnLinksWidgetForm, defaultContent: {} },
	menu: { renderer: CnMenuWidget, form: CnMenuWidgetForm, defaultContent: {} },
	container: {
		renderer: stub('container-renderer'),
		form: CnContainerWidgetForm,
		defaultContent: {},
	},
	files: {
		renderer: CnFilesWidget,
		form: CnFilesWidgetForm,
		defaultContent: { folderPath: '/' },
	},
	stat: { renderer: CnStatWidget, form: CnStatWidgetForm, defaultContent: {} },
	'app-tiles': {
		renderer: CnAppTilesWidget,
		form: CnAppTilesWidgetForm,
		defaultContent: {},
	},
	'app-tile': {
		renderer: CnAppTileWidget,
		form: CnAppTileWidgetForm,
		defaultContent: { appId: '', colour: '', showCount: true },
	},
	delta: { renderer: CnDeltaWidget, form: CnDeltaWidgetForm, defaultContent: {} },
	gauge: { renderer: CnGaugeWidget, form: CnGaugeWidgetForm, defaultContent: {} },
	'object-list': {
		renderer: CnObjectListWidget,
		form: CnObjectListWidgetForm,
		defaultContent: {},
	},
	chart: { renderer: CnChartWidget, form: CnChartWidgetForm, defaultContent: {} },
	'stats-block': {
		renderer: CnStatsBlockWidget,
		form: CnStatsBlockWidgetForm,
		defaultContent: {},
	},
	table: {
		renderer: CnObjectListWidget,
		form: CnObjectListWidgetForm,
		defaultContent: {},
	},
	calendar: { renderer: CnCalendarWidget, form: null, defaultContent: {} },
	people: { renderer: CnPeopleWidget, form: null, defaultContent: {} },
	'spend-analytics': {
		renderer: CnSpendAnalyticsWidget,
		form: null,
		defaultContent: {},
	},
	'nc-widget': { renderer: CnNcWidgetWidget, form: null, defaultContent: {} },
	map: { renderer: CnMapWidget, form: CnMapWidgetForm, defaultContent: {} },
	// Library widgets the real registry offers on the app dashboard (lib/widget-types.json);
	// the data-reading ones carry the library's own `sampleContent` for the picker miniature.
	banner: {
		renderer: stub('banner-renderer'),
		form: stub('banner-form'),
		defaultContent: {},
	},
	'flow-runs': {
		renderer: stub('flow-runs-renderer'),
		form: stub('flow-runs-form'),
		defaultContent: {},
		sampleContent: { limit: 3, sampleRows: [] },
	},
	markdown: {
		renderer: stub('markdown-renderer'),
		form: stub('markdown-form'),
		defaultContent: {},
	},
	notepad: {
		renderer: stub('notepad-renderer'),
		form: stub('notepad-form'),
		defaultContent: {},
		sampleContent: { limit: 3, sampleRows: [] },
	},
	'object-table': {
		renderer: stub('object-table-renderer'),
		form: stub('object-table-form'),
		defaultContent: {},
		sampleContent: { limit: 3, sampleRows: [] },
	},
	'saved-view': {
		renderer: stub('saved-view-renderer'),
		form: stub('saved-view-form'),
		defaultContent: {},
		sampleContent: { limit: 3, sampleRows: [] },
	},
	'shared-with-me': {
		renderer: stub('shared-with-me-renderer'),
		form: stub('shared-with-me-form'),
		defaultContent: {},
		sampleContent: { limit: 3, sampleRows: [] },
	},
	'stacked-bar': {
		renderer: stub('stacked-bar-renderer'),
		form: stub('stacked-bar-form'),
		defaultContent: {},
	},
	tasks: {
		renderer: stub('tasks-renderer'),
		form: stub('tasks-form'),
		defaultContent: {},
		sampleContent: { limit: 3, sampleRows: [] },
	},
	'week-strip': {
		renderer: stub('week-strip-renderer'),
		form: stub('week-strip-form'),
		defaultContent: {},
	},
}
export const dashboardWidgetRegistry = Object.fromEntries(
	Object.entries(_DASH).map(([type, e]) => [
		type,
		{
			renderer: e.renderer,
			form: e.form,
			defaultContent: e.defaultContent,
			...(e.sampleContent ? { sampleContent: e.sampleContent } : {}),
			displayName: type,
			icon: 'ViewDashboard',
		},
	]),
)
export function registerDashboardWidget(type, entry) {
	dashboardWidgetRegistry[type] = entry
}
export function registerBuiltinDashboardWidgets() {}
export function listWidgetTypes() {
	return Object.keys(dashboardWidgetRegistry).filter(
		(t) => dashboardWidgetRegistry[t].form,
	)
}
// The placeholder resolver is a plain module: the real one, so the card and
// the shared placeholder fixture are tested against the library's own order.
export {
	normalizeWidgetPlaceholder,
	resolveWidgetPlaceholder,
} from '@conduction/nextcloud-vue/src/utils/resolveWidgetPlaceholder.js'
export { default as CnWidgetPlaceholder } from '@conduction/nextcloud-vue/src/components/CnWidgetPlaceholder/CnWidgetPlaceholder.vue'
export { default as CnWidgetEmptyState } from '@conduction/nextcloud-vue/src/components/CnWidgetEmptyState/CnWidgetEmptyState.vue'
// The real miniature, so launchpad's samples are drawn through the frame the picker shows.
export { default as CnWidgetMiniature } from '@conduction/nextcloud-vue/src/components/CnWidgetMiniature/CnWidgetMiniature.vue'
export const getWidgetTypeEntry = (type) => dashboardWidgetRegistry[type] || null
export function getDefaultContent(type) {
	return {
		...((dashboardWidgetRegistry[type]
			&& dashboardWidgetRegistry[type].defaultContent)
			|| {}),
	}
}

export default {
	NcModal,
	NcButton,
	NcTextField,
	NcPasswordField,
	NcNoteCard,
	NcSelect,
	NcEmptyContent,
	NcAppNavigation,
	NcAppContent,
	NcContent,
	NcDashboardWidget,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	CnWidgetWrapper,
	CnWidgetEditCog,
	CnWidgetStyleEditorModal,
	CnDashboardGrid,
	CnIconPicker,
	CnIconBrowser,
	mdiCatalogue,
	vmdiCatalogue,
	CnDashboardIcon,
	CnLabelWidget,
	CnTextWidget,
	CnImageWidget,
	CnHeaderWidget,
	CnDividerWidget,
	CnVideoWidget,
	CnQuicklinksWidget,
	CnLinksWidget,
	CnMenuWidget,
	CnLinkButtonWidget,
	CnFilesWidget,
	CnNcWidgetWidget,
	CnPeopleWidget,
	CnNewsWidget,
	CnSpendAnalyticsWidget,
	CnCalendarWidget,
	CnLabelWidgetForm,
	CnTextWidgetForm,
	CnImageWidgetForm,
	CnLinkButtonWidgetForm,
	CnNcDashboardWidgetForm,
	CnHeaderWidgetForm,
	CnDividerWidgetForm,
	CnFilesWidgetForm,
	CnPeopleWidgetForm,
	CnQuicklinksWidgetForm,
	CnNewsWidgetForm,
	CnVideoWidgetForm,
	CnCalendarWidgetForm,
	CnLinksWidgetForm,
	CnMenuWidgetForm,
	CnContainerWidgetForm,
	CnDashTileWidget,
	CnDashTileWidgetForm,
	CnSpendAnalyticsWidgetForm,
	CnStatWidget,
	CnStatWidgetForm,
	CnAppTilesWidget,
	CnAppTilesWidgetForm,
	CnAppTile,
	CnAppTileWidget,
	CnAppTileWidgetForm,
	CnStatusList,
	appTileColourValue,
	CnGroupedMenu,
	CnDeltaWidget,
	CnDeltaWidgetForm,
	CnGaugeWidget,
	CnGaugeWidgetForm,
	CnObjectListWidget,
	CnObjectListWidgetForm,
	CnChartWidget,
	CnChartWidgetForm,
	CnStatsBlock,
	CnStatsBlockWidget,
	CnStatsBlockWidgetForm,
	dashboardWidgetRegistry,
	registerBuiltinDashboardWidgets,
	registerDashboardWidget,
	listWidgetTypes,
	getWidgetTypeEntry,
	getDefaultContent,
}

// widget-texts-per-language: the real value-shape helpers (pure functions),
// with the path lookup over this stub's registry, so a launchpad type's
// `translatable` declaration is what the resolver reads.
export {
	asWidgetText,
	baseLanguage,
	CHROME_TITLE_PATH,
	countWidgetTexts,
	hasWidgetText,
	isLanguageMap,
	mapWidgetTexts,
	readWidgetReaderLanguage,
	resolveWidgetContent,
	resolveWidgetText,
	setWidgetText,
	trimWidgetText,
	WIDGET_READER_LANGUAGE,
	WIDGET_TEXT_LANGUAGE,
	widgetLanguageName,
	widgetTextIn,
	widgetTextLeaves,
} from '@conduction/nextcloud-vue/src/utils/widgetText.js'

export const CnTranslatableTextField = {
	name: 'CnTranslatableTextField',
	props: ['modelValue', 'label', 'placeholder', 'as', 'rows'],
	emits: ['update:modelValue'],
	render() {
		return h('input', {
			class: 'cn-translatable-text-field-stub',
			value:
				typeof this.modelValue === 'string'
					? this.modelValue
					: JSON.stringify(this.modelValue ?? ''),
			'aria-label': this.label,
			onInput: (event) => this.$emit('update:modelValue', event.target.value),
		})
	},
}

/**
 * The translatable paths of a type in this stub's registry, as nextcloud-vue
 * computes them: its declared paths plus `customTitle` for a type with chrome.
 *
 * @param {string} type The widget type.
 * @return {string[]}
 */
export function getTranslatablePaths(type) {
	const entry = dashboardWidgetRegistry[type]
	const declared = Array.isArray(entry?.translatable) ? entry.translatable : []
	return entry?.noChrome === true ? declared : [...declared, 'customTitle']
}

/**
 * The content paths of a type, without the chrome title.
 *
 * @param {string} type The widget type.
 * @return {string[]}
 */
export function getTranslatableContentPaths(type) {
	return getTranslatablePaths(type).filter((path) => path !== 'customTitle')
}
