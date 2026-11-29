<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="public-dashboard-grid"
		:class="{
			'public-dashboard-grid--embed': embedContext !== null,
			'public-dashboard-grid--page': pageGeometry,
		}"
		:data-embed-mode="embedContext ? embedMode : undefined">
		<div
			v-if="items.length > 0"
			class="public-share-view__grid"
			:style="pageGeometry ? gridStyle : undefined"
			:data-testid="pageGeometry ? 'public-dashboard-grid' : undefined">
			<div
				v-for="item in items"
				:key="item.id"
				class="public-share-view__cell"
				:style="pageGeometry ? pageCellStyle(item) : cellStyle(item)"
				:data-placement-id="pageGeometry ? item.id : undefined"
				:data-testid="pageGeometry ? 'public-dashboard-cell' : undefined">
				<!-- Tile — icon + label linking to its target. -->
				<a
					v-if="item.kind === 'tile'"
					class="public-share-view__tile"
					:href="tileHref(item)"
					:target="embedContext ? '_blank' : undefined"
					:rel="embedContext ? 'noopener noreferrer' : undefined"
					:aria-label="item.title ? undefined : t('launchpad', 'Tile')"
					:style="{
						backgroundColor: item.tileBackgroundColor || undefined,
						color: item.tileTextColor || undefined,
					}"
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
							item.showTitle && cardTitle(item) && item.kind !== 'divider'
						"
						class="public-share-view__widget-title">
						{{ cardTitle(item) }}
					</h2>
					<hr
						v-if="item.kind === 'divider'"
						class="public-share-view__divider" />
					<h3
						v-else-if="item.kind === 'header' || item.kind === 'label'"
						class="public-share-view__widget-heading">
						{{ item.text || item.title }}
					</h3>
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
					<!-- REQ-KIOSK-009: on a screen a widget that needs a login
					     keeps its card and heading and says, calmly, that a
					     sign-in shows it. -->
					<div
						v-else-if="pageGeometry"
						class="public-share-view__widget-signin"
						data-testid="public-widget-signin">
						<AccountOutline
							class="public-share-view__widget-signin-icon"
							:size="32"
							aria-hidden="true" />
						<p class="public-share-view__widget-signin-line">
							{{ t('launchpad', 'Sign in to see this') }}
						</p>
						<p class="public-share-view__widget-signin-hint">
							{{ t('launchpad', 'This widget shows the data of whoever is signed in.') }}
						</p>
					</div>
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
import { CnTextWidget } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { defineAsyncComponent } from 'vue'
import AccountOutline from 'vue-material-design-icons/AccountOutline.vue'
import { LIST_PROP } from '../constants/propDefinitions.js'
import { resolveWidgetTitle } from '../utils/widgetTitle.js'

// The live widgets load only when a shared dashboard has one, so a public
// page without them does not download their code (ADR-124).
const LiveTileWidget = defineAsyncComponent(() => import('./Widgets/Renderers/LiveTileWidget.vue'))
const PublicNewsWidget = defineAsyncComponent(() => import('./PublicNewsWidget.vue'))
const WeatherWidget = defineAsyncComponent(() => import('./Widgets/Renderers/WeatherWidget.vue'))

/** The dashboard grid's row height and inset (CnDashboardGrid :cellHeight="60" :margin="8" in Views.vue). */
export const PAGE_CELL_HEIGHT = 60

const STATIC_WIDGET_KINDS = ['label', 'header', 'text', 'image', 'link', 'divider']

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
	if (widgetId.startsWith('tile-') || p.tileType) {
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

	components: { AccountOutline, CnTextWidget, LiveTileWidget, PublicNewsWidget, WeatherWidget },

	props: {
		placements: LIST_PROP,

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
		 * REQ-KIOSK-001: lay the placements out as the dashboard page does
		 * (its columns, 60 px rows, the same insets and card surfaces) instead
		 * of the public page's flowing grid. Set by the kiosk player; false
		 * (the default) keeps the public share page as it is.
		 */
		pageGeometry: {
			type: Boolean,
			default: false,
		},

		/** The dashboard's column count, used with `pageGeometry`. */
		columns: {
			type: Number,
			default: 12,
		},
	},

	emits: ['drillDown'],

	computed: {
		/**
		 * The page grid's column count and height in rows (REQ-KIOSK-001).
		 *
		 * @return {object} The grid's custom properties.
		 * @spec openspec/changes/kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-001-chrome-less-kiosk-render-flag
		 */
		gridStyle() {
			const rows = this.pageItems.reduce((max, item) => Math.max(max, item.y + item.h), 1)
			return { '--lp-cols': this.pageColumns, '--lp-rows': rows }
		},

		/**
		 * @return {number} The column count the page grid draws, 1 to 24.
		 * @spec openspec/changes/kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-001-chrome-less-kiosk-render-flag
		 */
		pageColumns() {
			const columns = Math.round(Number(this.columns))
			return Number.isFinite(columns) && columns >= 1 ? Math.min(columns, 24) : 12
		},

		/**
		 * Every item at its column and row as the dashboard grid places it;
		 * a placement without a position goes below the ones that have one,
		 * left to right, as the grid's float would put it.
		 *
		 * @return {Array<object>} `{id, x, y, w, h}` per item.
		 * @spec openspec/changes/kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-001-chrome-less-kiosk-render-flag
		 */
		pageItems() {
			const cols = this.pageColumns
			let bottom = 0
			const placed = this.items.map((item) => {
				const w = Math.max(1, Math.min(item.gridWidth, cols))
				const h = Math.max(1, item.gridHeight)
				if (item.gridX === null || item.gridY === null) {
					return { id: item.id, x: null, y: null, w, h }
				}
				const x = Math.max(0, Math.min(item.gridX, cols - w))
				bottom = Math.max(bottom, item.gridY + h)
				return { id: item.id, x, y: Math.max(0, item.gridY), w, h }
			})
			let x = 0
			let rowHeight = 0
			for (const item of placed) {
				if (item.x !== null) {
					continue
				}
				if (x + item.w > cols) {
					bottom += rowHeight
					x = 0
					rowHeight = 0
				}
				item.x = x
				item.y = bottom
				x += item.w
				rowHeight = Math.max(rowHeight, item.h)
			}
			return placed
		},

		/**
		 * @return {string} The embed's scope mode, read when unknown.
		 * @spec openspec/changes/embedded-analytics/tasks.md#task-13
		 */
		embedMode() {
			return this.embedContext?.scope?.mode === 'read-with-interactions' ? 'read-with-interactions' : 'read'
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
		 * Where a cell sits: at its column and row when the placement has
		 * them, so a narrow column beside a wide card stacks as on the
		 * dashboard (boards LpPubliek, LpKiosk); else it flows by its width.
		 *
		 * @param {object} item The display item.
		 * @return {object} The cell's grid style.
		 * @spec openspec/specs/dashboard-public-share/spec.md
		 */
		cellStyle(item) {
			const width = Math.min(item.gridWidth, 12)
			if (item.gridX === null || item.gridY === null) {
				return { gridColumn: 'span ' + width }
			}
			return {
				gridColumn: (Math.min(item.gridX, 11) + 1) + ' / span ' + width,
				gridRow: (item.gridY + 1) + ' / span ' + item.gridHeight,
			}
		},

		/**
		 * A card's heading: the placement's own title; on the page grid,
		 * without one, the widget type's name as the dashboard page heads the
		 * card (REQ-KIOSK-001, REQ-KIOSK-009: a sign-in card keeps its heading).
		 *
		 * @param {object} item The display item.
		 * @return {string} The heading, or ''.
		 * @spec openspec/changes/kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-009-a-widget-that-needs-a-login-shows-its-sign-in-state-on-a-screen
		 */
		cardTitle(item) {
			// A heading or label is its own words, with no card heading above it.
			if (item.title || !this.pageGeometry || ['header', 'label', 'divider'].includes(item.kind)) {
				return item.title
			}
			const placement = this.placementOf(item)
			// The server names the widget type from its catalogue (KioskService).
			return placement.catalogueTitle || resolveWidgetTitle(placement, [])
		},

		/**
		 * Where a cell sits on the page grid: left and width as a share of the
		 * columns, top and height in 60 px rows (REQ-KIOSK-001), the geometry
		 * the dashboard page and its first-paint shell draw.
		 *
		 * @param {object} item The display item.
		 * @return {object} The cell's custom properties.
		 * @spec openspec/changes/kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-001-chrome-less-kiosk-render-flag
		 */
		pageCellStyle(item) {
			const at = this.pageItems.find((entry) => entry.id === item.id) ?? { x: 0, y: 0, w: 1, h: 1 }
			return { '--lp-x': at.x, '--lp-y': at.y, '--lp-w': at.w, '--lp-h': at.h }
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
			return scope.mode === 'read-with-interactions' && (scope.allowedActions ?? []).includes(action)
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
	grid-auto-rows: minmax(0, auto);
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
	/* LpPubliek: the title sets solid (21.6px), not on the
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

/* REQ-KIOSK-001: the dashboard page's geometry (CnDashboardGrid with 60 px
   rows and an 8 px inset, as the first-paint shell draws it in
   templates/index.php) and its card surface. */
.public-dashboard-grid--page .public-share-view__grid {
	position: relative;
	display: block;
	max-width: none;
	height: calc(var(--lp-rows) * 60px);
}

.public-dashboard-grid--page .public-share-view__cell {
	position: absolute;
	box-sizing: border-box;
	inset-inline-start: calc(var(--lp-x) * 100% / var(--lp-cols));
	top: calc(var(--lp-y) * 60px);
	width: calc(var(--lp-w) * 100% / var(--lp-cols));
	height: calc(var(--lp-h) * 60px);
	padding: 8px;
}

.public-dashboard-grid--page .public-share-view__widget {
	display: flex;
	flex-direction: column;
	height: 100%;
	overflow: hidden;
	padding: 0 18px 12px;
	border: 1px solid var(--sc-work-field, var(--color-border-dark));
	border-radius: 12px;
	background: var(--color-main-background);
}

/* The dashboard card's header row (CnWidgetWrapper: 16px 18px 8px, a 40px
   row, a hairline under it, the body 8px below), measured live. */
.public-dashboard-grid--page .public-share-view__widget-title {
	display: flex;
	flex: none;
	align-items: center;
	min-height: 40px;
	margin: 0 -18px 8px;
	padding: 16px 18px 8px;
	overflow: hidden;
	border-bottom: 1px solid var(--sc-work-field, var(--color-border-dark));
	font-size: 16px !important;
	line-height: 1.2 !important;
	white-space: nowrap;
	text-overflow: ellipsis;
}

/* The text widget starts at the top of the card body, as on the page. */
.public-dashboard-grid--page .public-share-view__widget-text {
	height: auto !important;
	align-items: flex-start !important;
}

/* The tile as the page draws it: 16px inside its frame, small corners, a
   64px logo over a 16px title. */
.public-dashboard-grid--page .public-share-view__cell:has(> .public-share-view__tile) {
	padding: 24px;
}

.public-dashboard-grid--page .public-share-view__tile {
	box-sizing: border-box;
	gap: 12px;
	min-height: 0;
	border-radius: 4px;
	font-size: 16px;
	line-height: 1.3;
}

.public-dashboard-grid--page .public-share-view__tile-icon {
	width: auto;
	max-width: 100%;
	height: 64px;
}

/* REQ-KIOSK-009: the sign-in state, calm and muted, in the card's body. */
.public-share-view__widget-signin {
	display: flex;
	flex: 1 1 auto;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 6px;
	min-height: 0;
	text-align: center;
	color: var(--color-text-maxcontrast);
}

.public-share-view__widget-signin-icon {
	color: var(--color-text-maxcontrast);
}

.public-share-view__widget-signin-line {
	margin: 0;
	font-size: 15px;
	font-weight: 600;
	color: var(--color-main-text);
}

.public-share-view__widget-signin-hint {
	margin: 0;
	font-size: 14px;
	color: var(--color-text-maxcontrast);
}

/* Below a tablet the page grid stacks its cards, as the dashboard does. */
@media (max-width: 768px) {
	.public-dashboard-grid--page .public-share-view__grid {
		display: flex;
		flex-direction: column;
		height: auto;
	}

	.public-dashboard-grid--page .public-share-view__cell {
		position: static;
		width: auto;
		height: calc(var(--lp-h) * 60px);
	}
}

.public-share-view__empty {
	color: var(--color-text-maxcontrast);
	font-style: italic;
}
</style>
