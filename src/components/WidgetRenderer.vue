<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="widget-renderer" :class="{ 'widget-renderer--flush': isFullBleed }">
		<!-- Registry-driven custom widget (label, text, image, link, header,
		     divider, files, people, quicklinks, news, video, calendar, links,
		     menu, container, tile, nc-widget). The placement's content blob
		     is forwarded so each renderer reads its own type-specific shape
		     without further branching here. -->
		<component
			:is="registryEntry.renderer"
			v-if="registryEntry"
			ref="content"
			:content="periodContent"
			:placement="placement"
			v-bind="rendererProps"
			@data="onWidgetData"
			@loaded="settle"
			@status="(status) => $emit('status', status)"
			@header="(header) => $emit('header', header)"
			@edit="$emit('editRequest')"
			@editRequest="$emit('editRequest')"
			@addChild="(target) => $emit('addChild', target || {})"
			@update:content="(content) => $emit('childLayout', content)" />

		<CalculatedValues v-if="registryEntry" :placement="placement" />

		<!-- Custom Tile Widget (legacy path: widgetId === 'tile-{id}') -->
		<TileWidget
			v-else-if="isTileWidget && tileData"
			:tile="tileData"
			:placementId="placement.id"
			:content="normalizedContent"
			:healthPingEnabled="normalizedContent.healthPingEnabled === true"
			:pingInterval="normalizedContent.pingInterval"
			:linkTarget="normalizedContent.linkTarget || null" />

		<!-- API Widget V1 or V2 - Use NcDashboardWidget -->
		<template v-else-if="isApiWidget">
			<NcDashboardWidget
				:items="widgetItems"
				:showMoreUrl="widget.widgetUrl"
				:loading="loading || itemsLoading"
				:roundIcons="widget.itemIconsRound">
				<!-- #3840: the widget's icon URL, else its icon class, else no
				     icon box at all above the empty text. -->
				<template #empty-content>
					<NcEmptyContent
						class="widget-renderer__empty"
						:description="
							emptyContentMessage || t('launchpad', 'No data yet.')
						">
						<template v-if="widget.iconUrl || widget.iconClass" #icon>
							<img
								v-if="widget.iconUrl"
								:src="widget.iconUrl"
								alt=""
								class="widget-renderer__empty-icon"
								data-testid="widget-renderer-empty-icon" />
							<span
								v-else
								:class="widget.iconClass"
								data-testid="widget-renderer-empty-icon" />
						</template>
					</NcEmptyContent>
				</template>
			</NcDashboardWidget>
		</template>

		<!-- #3781: an older-type widget while the legacy widget bridge is off:
		     its script is not on the page, so it says so at once instead of
		     waiting and then staying blank. -->
		<NcEmptyContent
			v-else-if="legacyUnavailable"
			class="widget-renderer__unavailable"
			:name="t('launchpad', 'Widget not available')"
			:description="
				t(
					'launchpad',
					'An administrator has switched off the legacy widget bridge that this widget needs.',
				)
			"
			data-testid="widget-renderer-legacy-unavailable">
			<template #icon>
				<AlertCircleOutline :size="48" />
			</template>
		</NcEmptyContent>

		<!-- Legacy Widget - Mount via callback -->
		<div
			v-else-if="(widget || isTileWidget) && !loading"
			ref="legacyWidgetContainer"
			class="widget-renderer__legacy" />

		<!-- Loading state while a widget initialises -->
		<div v-else-if="loading" class="widget-renderer__loading">
			<NcLoadingIcon :size="32" />
		</div>

		<!-- Unknown widget type: no registry entry, tile or installed widget -->
		<NcEmptyContent v-else :description="t('launchpad', 'Widget not available')">
			<template #icon>
				<AlertCircleOutline :size="48" />
			</template>
		</NcEmptyContent>
	</div>
</template>

<script>
import {
	NcDashboardWidget,
	NcEmptyContent,
	NcLoadingIcon,
} from '@conduction/nextcloud-vue'
import { mapActions, storeToRefs } from 'pinia'
import { unref } from 'vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import TileWidget from './TileWidget.vue'
import CalculatedValues from './Widgets/CalculatedFields/CalculatedValues.vue'
import {
	FLAG_PROP,
	NULLABLE_OBJECT_PROP,
	REQUIRED_OBJECT_PROP,
} from '../constants/propDefinitions.js'
import { getWidgetTypeEntry } from '../constants/widgetRegistry.js'
import { widgetBridge } from '../services/widgetBridge.js'
import {
	buildRendererExtraProps,
	buildWidgetDataProvide,
} from '../services/widgetDataAdapters.js'
import { useCalculatedFieldsStore } from '../stores/calculatedFields.js'
import { useTileStore } from '../stores/tiles.js'
import { useWidgetStore } from '../stores/widgets.js'
import { calendarCardContent } from '../utils/calendarCardContent.js'
import { contentWithPeriod } from '../utils/dashboardPeriod.js'
import { isLegacyWidgetBridgeOn } from '../utils/loadInitialState.js'
import { logger } from '../utils/logger.js'
import { withLegacyNotepad } from '../utils/notepadPreferences.js'
import { placementContent } from '../utils/placementContent.js'
import { readerContent, readerText } from '../utils/readerLanguage.js'
import { isWelcomeBanner, welcomeBannerContent } from '../utils/welcomeBanner.js'
import { settleWhenRendered } from '../utils/widgetLoaded.js'

/** How many times a legacy widget mount is retried before giving up. */
const LEGACY_MOUNT_ATTEMPTS = 20

/*
 * Shared widgets that read edit mode from `isAdmin` + `canEdit`: they suppress
 * their clicks then, and the menu's empty-state gear asks for the editor.
 */
const EDIT_FLAG_WIDGETS = ['menu', 'link', 'links', 'quicklinks', 'tile', 'video']

/**
 * The first truthy value among an item's fields, or ''.
 *
 * @param {object} item The API item.
 * @param {Array<string>} keys The field names, in order of preference.
 * @return {string} the value.
 */
function firstOf(item, keys) {
	for (const key of keys) {
		if (item[key]) {
			return item[key]
		}
	}
	return ''
}

/**
 * Map an API item onto the NcDashboardWidgetItem props, keeping every
 * original field. The key is a compound of stable per-row data (sinceId +
 * id + link/targetUrl/title); the index is only a last-resort fallback.
 *
 * @param {object} item The API item.
 * @param {number} index Its position in the list.
 * @return {object} the dashboard item.
 */
function toDashboardItem(item, index) {
	return {
		...item,
		id: `${firstOf(item, ['sinceId'])}-${firstOf(item, ['id'])}-${firstOf(item, ['link', 'targetUrl', 'title']) || index}`,
		targetUrl: firstOf(item, ['link', 'targetUrl']),
		avatarUrl: firstOf(item, ['iconUrl', 'avatarUrl']),
		avatarUsername: firstOf(item, ['avatarUsername']),
		overlayIconUrl: firstOf(item, ['overlayIconUrl']),
		mainText: firstOf(item, ['title', 'mainText']),
		subText: firstOf(item, ['subtitle', 'subText']),
	}
}

export default {
	name: 'WidgetRenderer',

	components: {
		NcDashboardWidget,
		NcEmptyContent,
		NcLoadingIcon,
		AlertCircleOutline,
		CalculatedValues,
		TileWidget,
	},

	/**
	 * Provide the data-source adapters the nc-vue data widgets inject
	 * (`cnPeopleSource` / `cnSpendAnalyticsSource`), bridging them to
	 * launchpad's existing endpoints/services so the shared renderers stay
	 * app-agnostic.
	 *
	 * @return {object} the injected data-source adapters.
	 * @spec openspec/specs/people-widget/spec.md
	 * @spec openspec/specs/widgets/spec.md
	 */
	provide() {
		return {
			...buildWidgetDataProvide(
				() => this.placement?.id,
				() => this.placement?.content,
			),

			// #3755: the Notepad keys its note by this widget's dashboard, and
			// an empty Notepad takes over the note all Notepads shared before
			// (the injections are resolved before provide() runs).
			cnDashboardPageId: () => this.placement?.dashboardId || null,
			cnUserPreferences: withLegacyNotepad(this.parentUserPreferences),
		}
	},

	inject: {
		/** The period the dashboard's dated widgets follow (REQ-DPD-002), a ref, or null. */
		dashboardPeriod: { from: 'dashboardPeriod', default: null },
		/** The reader's preference group CnAppRoot provides (#3755). */
		parentUserPreferences: { from: 'cnUserPreferences', default: null },
	},

	props: {
		widget: NULLABLE_OBJECT_PROP,

		placement: REQUIRED_OBJECT_PROP,

		editMode: FLAG_PROP,
	},

	// `status`: a renderer's card-head state (the iframe widget's source line
	// and outage tag, REQ-IFRAME-005), passed up to WidgetWrapper.
	emits: [
		'editRequest',
		'status',
		'header',
		'loaded',
		'addChild',
		'childLayout',
		'unavailable',
	],

	data() {
		return {
			loading: false, // Start false, will be set to true for API widgets only
			itemsLoading: false,
			// Whether `loaded` went out (first-paint-skeleton REQ-FPS-004): once.
			settled: false,
			refreshInterval: null,
			// Local reactive data for widget items.
			localWidgetItemsData: { items: [], loading: false },
			// #3781: an older-type widget that cannot load with the bridge off.
			legacyUnavailable: false,
		}
	},

	computed: {
		/**
		 * Widget `content` blob, guaranteed to be a plain object.
		 *
		 * The backend (`WidgetPlacement::jsonSerialize()`) emits `{}` for an
		 * unset content column, so a plain `|| {}` fallback covers the
		 * remaining null/undefined cases.
		 *
		 * @return {object} the content object (empty when unset).
		 *
		 * @spec openspec/specs/widgets/spec.md
		 * @spec openspec/specs/files-widget/spec.md
		 */
		normalizedContent() {
			return placementContent(this.placement)
		},

		/**
		 * The content a registry renderer gets: with the dashboard's period on
		 * every register source that names a period field, so the stat card,
		 * stats block, chart and table count only the chosen period. A widget
		 * without a period field gets its content as stored. A calendar under
		 * its card title draws no title of its own (#3441).
		 *
		 * @return {object} the content.
		 *
		 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
		 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-008-render-modes
		 */
		periodContent() {
			if (isWelcomeBanner(this.placement)) {
				return welcomeBannerContent(this.readerContent)
			}
			const content = calendarCardContent(this.placement, this.readerContent)
			const period = unref(this.dashboardPeriod)
			// In edit mode a container writes its children back from this
			// content, so the period is left off there: a move must never
			// store the period's date filter.
			if (
				!period
				|| (this.editMode && Array.isArray(this.readerContent?.placements))
			) {
				return content
			}
			return contentWithPeriod(content, period, new Date())
		},

		/**
		 * The content with its widget texts in the reader's language, so a
		 * renderer never gets a language map (REQ-WTL-003).
		 *
		 * @return {object} the content.
		 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
		 */
		readerContent() {
			return readerContent(this.registryEntry, this.normalizedContent)
		},

		/**
		 * Resolve the registry entry for this placement's widget type.
		 * Returns null when the widgetId is not a registry-driven custom
		 * type — falling back to the existing tile / API-widget / legacy
		 * branches. The registry filters out entries with a null `form`,
		 * but this dispatcher only needs `renderer`, so we go through
		 * `getWidgetTypeEntry` to keep types like `nc-widget` (renderer-only
		 * proxy) flowing through this branch as well.
		 *
		 * @spec openspec/specs/widgets/spec.md
		 */
		registryEntry() {
			const widgetId = this.placement?.widgetId
			if (typeof widgetId !== 'string' || widgetId === '') {
				return null
			}
			const entry = getWidgetTypeEntry(widgetId)
			if (!entry || !entry.renderer) {
				return null
			}
			return entry
		},

		/**
		 * Full-bleed widget types paint their own edge-to-edge surface (banner
		 * image/colour, divider rule) and must not be inset by the renderer's
		 * default 16px padding — otherwise a header banner leaves a gap inside
		 * its cell. The today-first hero is one too: it paints its own ground
		 * and radius, and the 16px left it 16px inside the cards below it on
		 * each side (TodayFirst board: the hero spans the same gutters as the
		 * KPI row). Other widgets keep the padding for breathing room.
		 *
		 * @spec openspec/specs/widgets/spec.md
		 * @return {boolean} true when the widget should render edge-to-edge.
		 */
		isFullBleed() {
			return [
				'header',
				'image',
				'divider',
				'section-heading',
				'today-first',
			].includes(this.placement?.widgetId)
		},

		/**
		 * Per-widget-type extra props bound onto the registry renderer —
		 * nc-vue's CnFilesWidget takes its launchpad backend as an `apiBase`
		 * prop rather than an injection.
		 *
		 * @return {object} extra props for `<component :is>` (empty for most types).
		 * @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md#requirement-a-tiles-group-and-the-groups-order-req-tile-041
		 */
		rendererProps() {
			const props = buildRendererExtraProps(
				this.placement?.widgetId,
				this.placement,
			)
			if (EDIT_FLAG_WIDGETS.includes(this.placement?.widgetId)) {
				return { ...props, isAdmin: this.editMode, canEdit: this.editMode }
			}
			// REQ-TILE-041: a group shows its tiles' menu, and its stored
			// layout, only in edit mode, so it is told when that is.
			// REQ-CONT-010, REQ-TABS-006: a container and a tabs widget offer
			// Add widget here only in edit mode.
			if (
				this.placement?.widgetId === 'container'
				|| this.placement?.widgetId === 'tabs'
			) {
				return { ...props, editMode: this.editMode, addable: this.editMode }
			}
			return props
		},

		/** @spec openspec/specs/widgets/spec.md */
		isTileWidget() {
			if (
				this.placement.widgetId
				&& this.placement.widgetId.startsWith('tile-')
			) {
				return true
			}
			// Inline tiles carry their config on the placement (tileType set)
			// and may use a non-`tile-` widgetId — the export/import and demo-
			// showcase format tags them `mydash-tile`. Treat any placement
			// with a tileType as a tile so those render too.
			return Boolean(this.placement.tileType)
		},

		/** @spec openspec/specs/widgets/spec.md */
		tileId() {
			if (!this.isTileWidget) return null
			return parseInt(this.placement.widgetId.replace('tile-', ''))
		},

		/** @spec openspec/specs/widgets/spec.md */
		tileData() {
			if (!this.isTileWidget) return null
			// Inline tile: the config lives on the placement itself
			// (export/import + demo-showcase format), so build the tile
			// object directly instead of resolving it from the tile store.
			if (this.placement.tileType) {
				return {
					id: this.placement.id,
					// REQ-WTL-003: the column arrives as a language map.
					title: readerText(this.placement.tileTitle),
					icon: this.placement.tileIcon,
					iconType: this.placement.tileIconType,
					backgroundColor: this.placement.tileBackgroundColor,
					textColor: this.placement.tileTextColor,
					linkType: this.placement.tileLinkType,
					linkValue: this.placement.tileLinkValue,
					internalUrl:
						(this.placement.content
							&& this.placement.content.internalUrl)
						|| '',
				}
			}
			// Referenced tile: resolve the Tile entity from the store by id.
			const { tiles } = storeToRefs(useTileStore())
			return tiles.value.find((t) => t.id === this.tileId)
		},

		isApiWidgetV2() {
			return this.widget?.itemApiVersions?.includes(2)
		},

		isApiWidgetV1() {
			return this.widget?.itemApiVersions?.includes(1)
		},

		isApiWidget() {
			return this.isApiWidgetV1 || this.isApiWidgetV2
		},

		/** @spec openspec/specs/widgets/spec.md */
		widgetItemsData() {
			// Return local reactive data that is updated by watcher.
			return this.localWidgetItemsData
		},

		/** @spec openspec/specs/widgets/spec.md */
		widgetItems() {
			const items = this.widgetItemsData.items || []
			logger.debug('[WidgetRenderer] widgetItems computed:', {
				widgetId: this.widget?.id,
				rawItems: items,
				itemsLength: items.length,
				widgetItemsData: this.widgetItemsData,
			})
			// Pass through all original item fields and add NcDashboardWidgetItem
			// prop aliases on top. This ensures custom widget fields are preserved
			// while mapping standard Nextcloud API fields (title, subtitle, link,
			// iconUrl, sinceId) to the prop names NcDashboardWidgetItem expects
			// (mainText, subText, targetUrl, avatarUrl, id).
			// NcDashboardWidget keys its item list by `item.id`. Some API
			// widgets (e.g. recommendations) reuse a shared `sinceId` across
			// rows, so build a compound key from stable per-row data
			// (sinceId + id + targetUrl/title) to stay unique. The key is
			// anchored on stable values — never the array index alone — so a
			// reorder of the upstream items moves DOM nodes instead of tearing
			// them down. `index` is only a last-resort fallback when a row
			// carries no stable identifying field at all.
			return items.map(toDashboardItem)
		},

		/**
		 * The widget's own empty text; the card says 'No data yet.' when it sends none (#3788).
		 *
		 * @return {string}
		 * @spec openspec/specs/widgets/spec.md
		 */
		emptyContentMessage() {
			return this.widgetItemsData.emptyContentMessage || ''
		},
	},

	watch: {
		widget: {
			immediate: false, // Don't run immediately, wait for mounted
			/**
			 * Reload items when the bound widget definition changes.
			 *
			 * @param {object|null} newWidget The new widget definition.
			 * @spec openspec/specs/widgets/spec.md
			 */
			handler(newWidget) {
				logger.debug(
					'[WidgetRenderer] widget watch triggered:',
					newWidget?.id,
					newWidget,
				)
				if (newWidget || this.isTileWidget) {
					this.initWidget()
				}
			},
		},

		placement: {
			immediate: false, // Don't run immediately
			/** @spec openspec/specs/widgets/spec.md */
			handler() {
				logger.debug(
					'[WidgetRenderer] placement watch triggered:',
					this.placement,
				)
				if (this.isTileWidget) {
					this.loading = false
				}
			},
		},
	},

	/**
	 * @spec openspec/specs/widgets/spec.md
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
	 */
	mounted() {
		// Initialize widget after component is mounted and refs are available
		logger.debug('[WidgetRenderer] mounted hook called')
		// Set up store subscription.
		this.setupStoreSubscription()
		// Registry-driven custom widgets render their own template directly
		// from `placement.content` and never need the API/legacy bootstrap
		// paths — skip initWidget() so we don't fire a `loadWidgetItems`
		// fetch keyed on a Nextcloud-Dashboard widget id that doesn't exist.
		if (this.registryEntry) {
			// A renderer that emits `loaded` is waited for; any other counts
			// as loaded once it has rendered its content, after its chunk
			// when it loads on demand (REQ-FPS-004).
			settleWhenRendered(
				this.registryEntry.renderer,
				this.settle,
				this.$nextTick,
			)
			return
		}
		if (this.widget || this.isTileWidget) {
			this.initWidget()
		} else {
			this.$nextTick(this.settle)
		}
	},

	/** @spec openspec/specs/widgets/spec.md */
	beforeUnmount() {
		if (this.refreshInterval) {
			clearInterval(this.refreshInterval)
		}
		// Clean up store subscription.
		if (this.unsubscribe) {
			this.unsubscribe()
		}
	},

	methods: {
		...mapActions(useWidgetStore, ['loadWidgetItems', 'refreshWidgetItems']),

		/**
		 * Refresh the widget now, from the card's Actions menu: a renderer
		 * with a `forceRefresh` (the people widget) drops its cache and
		 * fetches again (REQ-PPL-012). Others are left as they are.
		 *
		 * @return {void}
		 * @spec openspec/specs/people-widget/spec.md
		 */
		refresh() {
			this.$refs.content?.forceRefresh?.()
		},

		/**
		 * Say once that the first content has settled, loaded or failed, so
		 * the card swaps its placeholder for it (first-paint-skeleton
		 * REQ-FPS-004); later reloads do not emit again.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
		 */
		settle() {
			if (this.settled) {
				return
			}
			this.settled = true
			this.$emit('loaded')
		},

		/**
		 * Hand what a self-fetching widget shows to the calculated fields of
		 * its placement, so they evaluate over it (REQ-CALC-003).
		 *
		 * @param {object} data The widget's `data` summary.
		 * @return {void}
		 * @spec openspec/changes/widget-calculated-fields/tasks.md#task-19
		 */
		onWidgetData(data) {
			if (this.placement?.id !== undefined && this.placement?.id !== null) {
				useCalculatedFieldsStore().setWidgetData(
					String(this.placement.id),
					data,
				)
			}
		},

		/** @spec openspec/specs/widgets/spec.md */
		setupStoreSubscription() {
			// Subscribe to store changes.
			const widgetStore = useWidgetStore()

			this.unsubscribe = widgetStore.$subscribe((mutation, state) => {
				// Check if our widget's items were updated.
				if (this.widget?.id && state.widgetItems[this.widget.id]) {
					const newData = state.widgetItems[this.widget.id]
					logger.debug(
						'[WidgetRenderer] Store subscription fired for:',
						this.widget.id,
						newData,
					)
					this.localWidgetItemsData = { ...newData }
				}
			})
		},

		/** @spec openspec/specs/widgets/spec.md */
		updateLocalWidgetItems() {
			if (!this.widget?.id) return
			const widgetStore = useWidgetStore()
			const data = widgetStore.widgetItems[this.widget.id]
			if (data) {
				logger.debug(
					'[WidgetRenderer] updateLocalWidgetItems:',
					this.widget.id,
					data,
				)
				this.localWidgetItemsData = { ...data }
			}
		},

		/** @spec openspec/specs/widgets/spec.md */
		async initWidget() {
			this.logInitWidget()

			if (!this.widget || this.isTileWidget) {
				// Nothing to load, and tiles don't need initialization.
				this.loading = false
				this.$nextTick(this.settle)
				return
			}

			logger.debug(
				'[WidgetRenderer] Initializing widget:',
				this.widget.id,
				this.widget,
			)

			if (this.isApiWidget) {
				await this.initApiWidget()
			} else {
				await this.initLegacyWidget()
			}
		},

		/** Log the widget kind flags `initWidget` decides on. */
		logInitWidget() {
			logger.debug('[WidgetRenderer] initWidget called:', {
				widgetId: this.widget?.id,
				isTileWidget: this.isTileWidget,
				isApiWidget: this.isApiWidget,
				isApiWidgetV1: this.isApiWidgetV1,
				isApiWidgetV2: this.isApiWidgetV2,
				itemApiVersions: this.widget?.itemApiVersions,
				fullWidget: this.widget,
			})
		},

		/**
		 * Load an API widget's items (v1 and v2) behind a loading state and
		 * arm its auto-refresh when it has a reload interval.
		 *
		 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
		 */
		async initApiWidget() {
			// Only API widgets show loading; legacy widgets render themselves.
			this.loading = true
			try {
				logger.debug('[WidgetRenderer] Detected as API widget')
				await this.loadWidgetItems([this.widget.id])
				// Explicitly sync local data from store after loading.
				this.updateLocalWidgetItems()

				if (this.widget.reloadInterval && this.widget.reloadInterval > 0) {
					this.setupAutoRefresh(this.widget.reloadInterval)
				}
			} catch (error) {
				logger.error('Failed to initialize widget:', error)
			} finally {
				this.loading = false
				// Loaded or failed, the items have settled (REQ-FPS-004).
				this.$nextTick(this.settle)
			}
		},

		/**
		 * Mount a legacy widget via its callback once the DOM is ready.
		 *
		 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
		 */
		async initLegacyWidget() {
			// #3781: with the bridge off the widget's script is not on the
			// page; say so at once and count the card as settled.
			if (
				!isLegacyWidgetBridgeOn()
				&& !widgetBridge.hasWidgetCallback(this.widget.id)
			) {
				this.legacyUnavailable = true
				// The card leaves out the widget's own footer links, so the
				// whole message fits (#3781 recheck: Teams' footer hid it).
				this.$emit('unavailable')
				this.$nextTick(this.settle)
				return
			}
			try {
				logger.debug(
					'[WidgetRenderer] Legacy widget detected:',
					this.widget.id,
				)
				// Wait for DOM to be ready, then a bit more for the ref.
				await this.$nextTick()
				await new Promise((resolve) => setTimeout(resolve, 50))
				this.mountLegacyWidget()
			} catch (error) {
				logger.error('Failed to initialize widget:', error)
				this.settle()
			}
		},

		/** @spec openspec/specs/widgets/spec.md */
		mountLegacyWidget() {
			if (!this.$refs.legacyWidgetContainer) {
				logger.error('[WidgetRenderer] No legacyWidgetContainer ref found!')
				this.settle()
				return
			}

			logger.debug(
				'[WidgetRenderer] Mounting legacy widget:',
				this.widget.id,
				'Container:',
				this.$refs.legacyWidgetContainer,
			)

			// Widget scripts are loaded with defer, so we need to wait for them
			// to register their callbacks. Try multiple times with increasing delays.
			this.$nextTick(() => {
				this.tryMountLegacyWidget()
			})
		},

		/**
		 * Mount the legacy widget when its callback is registered, else retry
		 * with a growing delay until the attempts run out.
		 *
		 * @param {number} [attempt] Zero-based attempt number.
		 */
		tryMountLegacyWidget(attempt = 0) {
			logger.debug(
				`[WidgetRenderer] Mount attempt ${attempt + 1}/${LEGACY_MOUNT_ATTEMPTS} for:`,
				this.widget.id,
			)

			if (widgetBridge.hasWidgetCallback(this.widget.id)) {
				this.mountViaBridge()
			} else if (attempt < LEGACY_MOUNT_ATTEMPTS) {
				this.retryLegacyMount(attempt)
			} else {
				this.reportLegacyMountFailure()
			}
		},

		/**
		 * Hand the container and widget data to the registered callback; the card stops waiting.
		 *
		 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
		 */
		mountViaBridge() {
			logger.debug(
				'[WidgetRenderer] Callback found! Mounting:',
				this.widget.id,
			)
			// Pass widget data to the bridge so callbacks can access it
			widgetBridge.mountWidget(
				this.widget.id,
				this.$refs.legacyWidgetContainer,
				this.widget,
			)
			logger.debug(
				'[WidgetRenderer] After mountWidget, container innerHTML length:',
				this.$refs.legacyWidgetContainer?.innerHTML.length,
			)
			this.settle()
		},

		/**
		 * Schedule the next mount attempt.
		 *
		 * @param {number} attempt Zero-based number of the attempt that failed.
		 */
		retryLegacyMount(attempt) {
			const delay = Math.min(100 * (attempt + 1), 1000) // Exponential backoff up to 1s
			logger.debug(
				`[WidgetRenderer] Callback not found yet, retrying in ${delay}ms...`,
			)
			setTimeout(() => this.tryMountLegacyWidget(attempt + 1), delay)
		},

		/**
		 * Log that the legacy widget never registered its callback; its card stops waiting.
		 *
		 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
		 */
		reportLegacyMountFailure() {
			// A widget that never mounts counts as settled: its card stops waiting.
			this.settle()
			logger.error(
				'[WidgetRenderer] Failed to mount widget after',
				LEGACY_MOUNT_ATTEMPTS,
				'attempts:',
				this.widget.id,
			)
			logger.debug(
				'[WidgetRenderer] Available callbacks:',
				widgetBridge.getRegisteredWidgetIds(),
			)
		},

		/**
		 * (Re)arm the periodic item refresh, clearing any existing timer
		 * first so repeated calls cannot leak intervals.
		 *
		 * @param {number} intervalSeconds Seconds between refreshes.
		 * @spec openspec/specs/widgets/spec.md
		 */
		setupAutoRefresh(intervalSeconds) {
			if (this.refreshInterval) {
				clearInterval(this.refreshInterval)
			}

			this.refreshInterval = setInterval(() => {
				this.itemsLoading = true
				this.refreshWidgetItems(this.widget.id).finally(() => {
					this.itemsLoading = false
				})
			}, intervalSeconds * 1000)
		},
	},
}
</script>

<style scoped>
.widget-renderer {
	height: 100%;
	padding: 16px;
}

/* #3781: the message keeps to its card. It scrolls rather than being cut off,
   and in a narrow card the icon and heading are smaller. */
.widget-renderer__unavailable {
	box-sizing: border-box;
	height: 100%;
	overflow-y: auto;
	justify-content: safe center;
	container-type: inline-size;
}

@container (max-width: 320px) {
	.widget-renderer__unavailable :deep(.empty-content__icon) {
		width: 32px;
		height: 32px;
		margin-bottom: 8px;
	}

	.widget-renderer__unavailable :deep(.empty-content__icon svg) {
		width: 32px !important;
		height: 32px !important;
		max-width: 32px !important;
		max-height: 32px !important;
	}

	.widget-renderer__unavailable :deep(.empty-content__name) {
		margin-bottom: 4px;
		font-size: 16px;
		line-height: 1.3;
	}
}

/* Full-bleed widgets (header banner, image, divider) paint edge-to-edge; a
   section heading starts on the grid's line, as the boards draw it. */
.widget-renderer--flush {
	padding: 0;
}

.widget-renderer__loading {
	display: flex;
	align-items: center;
	justify-content: center;
	height: 100%;
}

.widget-renderer__legacy {
	height: 100%;
}

/* #3840: NcDashboardWidget pads its empty state by 5vh for Nextcloud's
   full-height panels; in a card of fixed height that pushed the text out of
   the card on a tall window. A fixed gap keeps it in place at any height. */
.widget-renderer :deep(.dashboard-widget .empty-content),
.widget-renderer :deep(.widget-renderer__empty) {
	padding-top: 8px;
	margin-top: 0;
}

.widget-renderer__empty-icon {
	width: 48px;
	height: 48px;
	object-fit: contain;
	/* Apps' dashboard icons are dark glyphs; Nextcloud inverts them in dark theme (#3840). */
	filter: var(--background-invert-if-dark);
}
</style>
