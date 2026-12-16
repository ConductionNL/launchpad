<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="public-dashboard-grid"
		:class="{
			'public-dashboard-grid--embed': embedContext !== null,
			'public-dashboard-grid--screen': screen,
		}"
		:data-embed-mode="embedContext ? embedMode : undefined">
		<div v-if="items.length > 0" class="public-share-view__grid">
			<div
				v-for="item in items"
				:key="item.id"
				class="public-share-view__cell"
				:data-placement-id="item.id"
				:style="cellStyle(item)">
				<!-- REQ-TTL-007: the title widget, as on the dashboard page. -->
				<TitleWidget
					v-if="item.kind === 'title'"
					:content="placementOf(item).content || {}"
					:placement="placementOf(item)" />
				<!-- REQ-KIOSK-001: on a screen a tile is the dashboard's own tile
				     (CnDashTileWidget), so its logo, title and radius match. -->
				<CnDashTileWidget
					v-else-if="screen && item.kind === 'tile'"
					:content="tileContentOf(item)"
					:placement="placementOf(item)" />
				<!-- REQ-KIOSK-009: on a screen a widget that needs a login keeps
				     the dashboard's card and heading and says so calmly. Plain
				     text, not a live region: it never changes, and the screen's
				     only status is the reconnect note (REQ-KIOSK-005). -->
				<CnWidgetWrapper
					v-else-if="screen && item.kind === 'restricted'"
					class="public-share-view__screen-card"
					chrome="nc-dashboard"
					:title="screenTitleOf(item)"
					:showTitle="item.showTitle"
					:showRefresh="false"
					:showRequestFeature="false"
					:showActions="false">
					<div
						class="public-share-view__widget-signin"
						data-testid="kiosk-signin-state">
						<span class="public-share-view__widget-signin-icon">
							<AccountIcon :size="24" />
						</span>
						<strong class="public-share-view__widget-signin-title">
							{{ t('launchpad', 'Sign in to see this') }}
						</strong>
						<span class="public-share-view__widget-signin-text">
							{{
								t(
									'launchpad',
									'This widget shows the data of whoever is signed in. On a screen without a sign-in it stays empty.',
								)
							}}
						</span>
					</div>
				</CnWidgetWrapper>
				<!-- Tile — icon + label linking to its target. -->
				<a
					v-else-if="item.kind === 'tile'"
					class="public-share-view__tile"
					:href="tileHref(item)"
					:target="embedContext ? '_blank' : undefined"
					:rel="embedContext ? 'noopener noreferrer' : undefined"
					:aria-label="item.title ? undefined : t('launchpad', 'Tile')"
					:style="tileStyle(item)"
					@click="drillDown(item, $event)">
					<img
						v-if="
							item.tileIcon
							&& /^(data:|https?:|\/)/.test(item.tileIcon)
						"
						class="public-share-view__tile-icon"
						:src="item.tileIcon"
						alt="" />
					<span class="public-share-view__tile-title">{{
						item.title
					}}</span>
				</a>

				<!-- Static custom widgets that render safely for anonymous visitors. -->
				<div v-else class="public-share-view__widget">
					<h2
						v-if="
							item.showTitle && item.title && item.kind !== 'divider'
						"
						class="public-share-view__widget-title">
						{{ item.title }}
					</h2>
					<hr
						v-if="item.kind === 'divider'"
						class="public-share-view__divider" />
					<h3
						v-else-if="item.kind === 'header' || item.kind === 'label'"
						class="public-share-view__widget-heading">
						{{ item.text || item.title }}
					</h3>
					<!-- A section heading holds no one's data (board LpKiosk's
					     'Today's work' above the signed-in cards). -->
					<SectionHeadingWidget
						v-else-if="item.kind === 'section-heading'"
						:content="placementOf(item).content || {}" />
					<WeatherWidget
						v-else-if="item.kind === 'weather'"
						:content="placementOf(item).content || {}"
						:placement="placementOf(item)"
						:readingSource="readingSource" />
					<LiveTileWidget
						v-else-if="item.kind === 'livetile'"
						:content="placementOf(item).content || {}"
						:placement="placementOf(item)"
						:readingSource="readingSource" />
					<PublicNewsWidget
						v-else-if="item.kind === 'announcements'"
						:placementId="item.id"
						:readWidget="readWidget" />
					<CnTextWidget
						v-else-if="item.kind === 'text'"
						class="public-share-view__widget-text"
						:content="textContent(item)" />
					<img
						v-else-if="item.kind === 'image' && item.url"
						class="public-share-view__widget-image"
						:src="item.url"
						:alt="item.title" />
					<a
						v-else-if="item.kind === 'link' && item.url"
						class="public-share-view__widget-link"
						:href="item.url">
						{{ item.title || item.url }}
					</a>
					<p v-else class="public-share-view__widget-restricted">
						{{
							t(
								'launchpad',
								'This widget is only visible to signed-in users.',
							)
						}}
					</p>
				</div>
			</div>
		</div>
		<p v-else class="public-share-view__empty">
			{{ t('launchpad', 'This dashboard has no publicly viewable content.') }}
		</p>
	</div>
</template>

<script>
import {
	CnDashTileWidget,
	CnTextWidget,
	CnWidgetWrapper,
} from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { computed, defineAsyncComponent } from 'vue'
import AccountIcon from 'vue-material-design-icons/Account.vue'
import TitleWidget from './Widgets/Renderers/TitleWidget.vue'
import { LIST_PROP, NULLABLE_OBJECT_PROP } from '../constants/propDefinitions.js'
import { isContentLinkTile, linkTileFields } from '../utils/linkTileFields.js'
import { resolveWidgetTitle } from '../utils/widgetTitle.js'

// The live widgets load only when a shared dashboard has one, so a public
// page without them does not download their code (ADR-124).
const LiveTileWidget = defineAsyncComponent(
	() => import('./Widgets/Renderers/LiveTileWidget.vue'),
)
const PublicNewsWidget = defineAsyncComponent(() => import('./PublicNewsWidget.vue'))
const WeatherWidget = defineAsyncComponent(
	() => import('./Widgets/Renderers/WeatherWidget.vue'),
)
const SectionHeadingWidget = defineAsyncComponent(
	() => import('./Widgets/Renderers/SectionHeadingWidget.vue'),
)

const STATIC_WIDGET_KINDS = [
	'title',
	'label',
	'header',
	'section-heading',
	'text',
	'image',
	'link',
	'divider',
]

/** The live widgets that read their data through the link's or playlist's token (REQ-PSHR-011). */
const LIVE_WIDGET_KINDS = ['announcements', 'weather', 'livetile']

/**
 * A placement's content when it is an object, else an empty object.
 *
 * @param {object} p The placement.
 * @return {object} The content.
 */
function placementContent(p) {
	return p.content && typeof p.content === 'object' ? p.content : {}
}

/**
 * How a placement renders: a tile, one of the static widget kinds, a live
 * widget when the grid can read it through a token, or restricted (only
 * visible to signed-in users).
 *
 * @param {object} p The placement.
 * @param {boolean} live Whether the grid has a token-scoped read.
 * @return {string} The display kind.
 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-live-widgets-on-a-public-link-and-a-kiosk-screen-req-pshr-011
 */
function placementKind(p, live) {
	const widgetId = p.widgetId || ''
	if (widgetId.startsWith('tile-') || p.tileType || isContentLinkTile(p)) {
		return 'tile'
	}
	if (live && LIVE_WIDGET_KINDS.includes(widgetId)) {
		return widgetId
	}
	return STATIC_WIDGET_KINDS.includes(widgetId) ? widgetId : 'restricted'
}

/**
 * The first non-empty value, else an empty string.
 *
 * @param {Array<string|undefined>} values The candidates, in order of preference.
 * @return {string} The first non-empty value or ''.
 */
function firstFilled(values) {
	return values.find(Boolean) || ''
}

/**
 * The tile look and link of a placement, with empty strings for unset values.
 *
 * @param {object} p The placement.
 * @return {object} Icon, background and text colour, and link.
 */
function tileFields(p) {
	return {
		tileIcon: p.tileIcon || '',
		tileBackgroundColor: p.tileBackgroundColor || '',
		tileTextColor: p.tileTextColor || '',
		tileLink: p.tileLinkValue || '',
	}
}

/**
 * A placement normalised for display.
 *
 * @param {object} p The placement.
 * @param {boolean} live Whether the grid has a token-scoped read.
 * @return {object} The display item.
 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-live-widgets-on-a-public-link-and-a-kiosk-screen-req-pshr-011
 */
function displayItem(p, live) {
	const content = placementContent(p)
	return {
		id: p.id,
		kind: placementKind(p, live),
		gridX: Number.isFinite(Number(p.gridX)) ? Number(p.gridX) : null,
		gridY: Number.isFinite(Number(p.gridY)) ? Number(p.gridY) : null,
		gridWidth: p.gridWidth || 4,
		gridHeight: p.gridHeight || 4,
		title: firstFilled([
			p.customTitle,
			p.tileTitle,
			content.label,
			content.title,
		]),
		showTitle: p.showTitle !== 0 && p.showTitle !== false,
		...tileFields(p),
		text: firstFilled([content.text, content.body]),
		url: content.url || '',
	}
}

/**
 * PublicDashboardGrid: the read-only, anonymous-safe rendering of a
 * dashboard's placements. Tiles and static widgets (label, header, text,
 * image, link, divider) render; a text widget renders through the
 * dashboard's own CnTextWidget, so its Markdown shows as on the dashboard,
 * sanitised (REQ-PSHR-012). With a token-scoped read (`readWidget`) the
 * news, weather and live data widgets render with their data too
 * (REQ-PSHR-011). Any other widget shows that it is only visible to
 * signed-in users. Shared by the public share page and the kiosk player.
 *
 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-live-widgets-on-a-public-link-and-a-kiosk-screen-req-pshr-011
 */
export default {
	name: 'PublicDashboardGrid',

	components: {
		AccountIcon,
		CnDashTileWidget,
		CnTextWidget,
		CnWidgetWrapper,
		LiveTileWidget,
		PublicNewsWidget,
		SectionHeadingWidget,
		TitleWidget,
		WeatherWidget,
	},

	/** @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-route-renders-the-title-widget-the-same-req-ttl-007 */
	provide() {
		return {
			// The title widget names the shown dashboard; a visitor has no
			// rights or kind of their own to read.
			dashboardTitleContext: computed(() => ({
				dashboard: this.dashboard ?? {},
				source: 'default',
				permissionLevel: 'full',
			})),
		}
	},

	props: {
		placements: LIST_PROP,

		/** The shown dashboard (`name`, `description`), which the title widget names. */
		dashboard: NULLABLE_OBJECT_PROP,

		/**
		 * embedded-analytics task 13: set when the grid renders inside an embed,
		 * `{scope: {mode, allowedActions}, filters}`. The tenant theme's `--c-*`
		 * variables then colour the tiles and widgets, a tile link opens outside
		 * the embed and only when the scope allows `interact`. Null (the
		 * default) is the normal public-share rendering, unchanged.
		 */
		embedContext: {
			type: Object,
			default: null,
		},

		/**
		 * The token-scoped read of a live widget: placement id to
		 * `{widget, data}` (REQ-PSHR-011). Set by the public share page and
		 * the kiosk player; without it (null, the default) the news, weather
		 * and live data widgets show that they need a sign-in.
		 */
		readWidget: {
			type: Function,
			default: null,
		},

		/**
		 * Set by the kiosk player: the grid takes the dashboard page's
		 * geometry (12 columns of 68 px rows with 16 px between the cards,
		 * as CnDashboardGrid lays them out) and a widget that needs a login
		 * shows its sign-in state (REQ-KIOSK-001, REQ-KIOSK-009).
		 */
		screen: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['drillDown'],

	computed: {
		/**
		 * @return {string} The embed's scope mode, read when unknown.
		 * @spec openspec/changes/embedded-analytics/tasks.md#task-13
		 */
		embedMode() {
			return this.embedContext?.scope?.mode === 'read-with-interactions'
				? 'read-with-interactions'
				: 'read'
		},

		/**
		 * @return {Array<object>} Visible placements in reading order, normalised for display.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		items() {
			const list = [...this.placements].filter(
				(p) => p.isVisible !== 0 && p.isVisible !== false,
			)
			list.sort((a, b) => a.gridY - b.gridY || a.gridX - b.gridX)
			const live = this.readWidget !== null
			return list.map((p) => displayItem(p, live))
		},

		/**
		 * The weather and live data widgets' reading source: the token-scoped
		 * read, answering the reading itself.
		 *
		 * @return {(function((number|string)): Promise<object>)|null} The reading source.
		 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-live-widgets-on-a-public-link-and-a-kiosk-screen-req-pshr-011
		 */
		readingSource() {
			const read = this.readWidget
			if (read === null) {
				return null
			}
			return async (placementId) => (await read(placementId))?.data ?? {}
		},
	},

	methods: {
		t,

		/**
		 * The content a text widget renders with: the placement's own content,
		 * as the dashboard passes it to CnTextWidget (its Markdown or HTML,
		 * sanitised there); a legacy `body` stands in for a missing `text`.
		 *
		 * @param {object} item The display item.
		 * @return {object} The text widget's content.
		 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-text-in-markdown-on-public-screens-req-pshr-012
		 */
		textContent(item) {
			const placement = this.placements.find((p) => p.id === item.id)
			const content = placement ? placementContent(placement) : {}
			return { ...content, text: item.text }
		},

		/**
		 * The placement a display item came from.
		 *
		 * @param {object} item The display item.
		 * @return {object} The placement.
		 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-live-widgets-on-a-public-link-and-a-kiosk-screen-req-pshr-011
		 */
		placementOf(item) {
			return this.placements.find((p) => p.id === item.id) ?? { id: item.id }
		},

		/**
		 * A tile's fields as the dashboard hands them to CnDashTileWidget:
		 * from its content when it keeps them there, else from its columns.
		 *
		 * @param {object} item The display item.
		 * @return {object} The tile content.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		tileContentOf(item) {
			return linkTileFields(this.placementOf(item))
		},

		/**
		 * A card's heading on a screen, by the dashboard's own rule: the
		 * author's title, else the widget's name.
		 *
		 * @param {object} item The display item.
		 * @return {string} The heading.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		screenTitleOf(item) {
			return resolveWidgetTitle(this.placementOf(item), [])
		},

		/**
		 * Where a cell sits: at its column and row when the placement has
		 * them, so a narrow column beside a wide card stacks as on the
		 * dashboard (boards LpPublic, LpKiosk); else it flows by its width,
		 * and on a screen by its height too.
		 *
		 * @param {object} item The display item.
		 * @return {object} The cell's grid style.
		 * @spec openspec/specs/dashboard-public-share/spec.md
		 * @spec openspec/changes/archive/2026-11-29-kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-001-chrome-less-kiosk-render-flag
		 */
		cellStyle(item) {
			const width = Math.min(item.gridWidth, 12)
			if (item.gridX === null || item.gridY === null) {
				return this.screen
					? {
							gridColumn: 'span ' + width,
							gridRow: 'span ' + item.gridHeight,
						}
					: { gridColumn: 'span ' + width }
			}
			return {
				gridColumn: Math.min(item.gridX, 11) + 1 + ' / span ' + width,
				gridRow: item.gridY + 1 + ' / span ' + item.gridHeight,
			}
		},

		/**
		 * A tile's own colours. A tile without its own background draws on the
		 * theme's primary colour with the theme's text colour for it, so a
		 * stored text colour cannot end up white on a light primary.
		 *
		 * @param {object} item The display item.
		 * @return {object} Inline style.
		 * @spec openspec/specs/tiles/spec.md#requirement-tile-styling-req-tile-009
		 */
		tileStyle(item) {
			if (!item.tileBackgroundColor) {
				return {}
			}
			return {
				backgroundColor: item.tileBackgroundColor,
				color: item.tileTextColor || undefined,
			}
		},

		/**
		 * Where a tile links to: its target, '#' without one; inside an embed
		 * nowhere (no href) unless the scope allows `interact`, and '#' when it
		 * allows only `drillDown`, so the tile stays a focusable control.
		 *
		 * @param {object} item The display item.
		 * @return {string|undefined}
		 * @spec openspec/changes/embedded-analytics/tasks.md#task-13
		 */
		tileHref(item) {
			if (this.embedContext !== null && !this.embedAllows('interact')) {
				return this.embedAllows('drillDown') ? '#' : undefined
			}
			return item.tileLink || '#'
		},

		/**
		 * Inside an embed whose scope allows `drillDown`, emit `drillDown` with
		 * what the visitor opened; without `interact` the link is not followed.
		 *
		 * @param {object} item The display item.
		 * @param {MouseEvent} event The click.
		 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-006--js-sdk-exposes-render-event-and-resize-apis
		 */
		drillDown(item, event) {
			if (this.embedContext === null || !this.embedAllows('drillDown')) {
				return
			}
			if (!this.embedAllows('interact')) {
				event.preventDefault()
			}
			this.$emit('drillDown', {
				placementId: item.id,
				title: item.title,
				link: item.tileLink || null,
				source: 'user-interaction',
			})
		},

		/**
		 * Whether the embed's scope allows an action.
		 *
		 * @param {string} action The action.
		 * @return {boolean}
		 * @spec openspec/changes/embedded-analytics/tasks.md#task-13
		 */
		embedAllows(action) {
			const scope = this.embedContext?.scope ?? {}
			return (
				scope.mode === 'read-with-interactions'
				&& (scope.allowedActions ?? []).includes(action)
			)
		},
	},
}
</script>

<style scoped>
/* embedded-analytics task 13: inside an embed the tenant theme's variables,
   injected on :root by the embed page, colour the grid; without a theme
   they fall back to the Nextcloud ones. */
.public-dashboard-grid--embed .public-share-view__tile {
	background: var(--c-primary, var(--color-primary-element));
}

.public-dashboard-grid--embed .public-share-view__widget {
	border-color: var(--c-border, var(--color-border));
	background: var(--c-surface, var(--color-main-background));
	color: var(--c-text, var(--color-main-text));
}

.public-share-view__grid {
	display: grid;
	grid-template-columns: repeat(12, minmax(0, 1fr));
	grid-auto-rows: minmax(52px, auto);
	gap: 16px;
	align-items: start;
	max-width: 1200px;
}

.public-share-view__cell {
	min-width: 0;
}

.public-share-view__tile {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 8px;
	height: 100%;
	min-height: 96px;
	padding: 16px;
	border-radius: var(--border-radius-large);
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
	text-decoration: none;
	text-align: center;
	font-weight: 600;
}

.public-share-view__tile-icon {
	width: 40px;
	height: 40px;
}

.public-share-view__widget {
	box-sizing: border-box;
	padding: 18px 20px;
	border: 1px solid var(--color-border);
	border-radius: 12px;
	background: var(--color-main-background);
	font-size: 14px;
}

.public-share-view__widget-title {
	margin: 0 0 8px;
	font-size: 18px !important;
	font-weight: 700 !important;
	/* LpPublic: the title sets solid (21.6px), not on the
	   page's 1.5 body leading. */
	line-height: 1.2 !important;
}

.public-share-view__widget-heading {
	margin: 0;
	font-weight: 700;
}

/* The card already pads its content; the text widget's own inline padding
   would double it. */
.public-share-view__widget-text {
	margin: 0;
	padding: 0 !important;
}

.public-share-view__widget-image {
	max-width: 100%;
	height: auto;
	border-radius: var(--border-radius);
}

.public-share-view__widget-restricted {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-style: italic;
}

.public-share-view__divider {
	border: none;
	border-top: 1px solid var(--color-border);
	margin: 8px 0;
}

.public-share-view__empty {
	color: var(--color-text-maxcontrast);
	font-style: italic;
}
/* REQ-KIOSK-001: on a screen the grid is the dashboard page's grid. Each card
   sits as CnDashboardGrid places it: 68 px rows and 8 px around every card, so
   16 px between cards, and the cell fills its rows. */
.public-dashboard-grid--screen .public-share-view__grid {
	grid-auto-rows: 52px;
	gap: 16px;
	align-items: stretch;
	max-width: none;
	padding: 8px;
}

.public-dashboard-grid--screen .public-share-view__cell {
	min-height: 0;
}

/* The title and its line start on the cell's left edge, as on the dashboard
   page (workspace.css drops the title widget's own inset there). */
.public-dashboard-grid--screen .public-share-view__cell :deep(.lp-title-widget) {
	padding: 0;
}

.public-dashboard-grid--screen .public-share-view__widget {
	display: flex;
	flex-direction: column;
	height: 100%;
	overflow: hidden;
	border-radius: var(--border-radius-large);
}

/* The card and the tile fill their cell, as on the dashboard grid. */
.public-dashboard-grid--screen .public-share-view__screen-card,
.public-dashboard-grid--screen .cn-dash-tile-widget {
	box-sizing: border-box;
	height: 100%;
}

.public-share-view__widget-signin {
	box-sizing: border-box;
	height: 100%;
	display: flex;
	flex: 1 1 auto;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 10px;
	padding: 24px 12px;
	text-align: center;
}

.public-share-view__widget-signin-icon {
	display: flex;
	align-items: center;
	justify-content: center;
	width: 48px;
	height: 48px;
	border-radius: 24px;
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
}

.public-share-view__widget-signin-title {
	font-size: 15px;
	font-weight: 600;
}

.public-share-view__widget-signin-text {
	font-size: 13px;
	line-height: 1.45;
	color: var(--color-text-maxcontrast);
}
</style>
