<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<!--
	WidgetWrapper — per-placement widget chrome.

	Renders the shared nc-vue `CnWidgetWrapper` (header, content, footer,
	styleConfig) so launchpad widgets match the OpenBuild widget surface, and
	overlays the single shared `WidgetEditCog` (Edit / Delete) in edit mode.
	In view mode the reader menu follows the board order (REQ-WDG-061): the
	widget's own actions, Refresh, Hide for me, then Documentation, Request a
	feature and Report a bug.
-->

<template>
	<div
		class="launchpad-widget"
		:class="{
			'launchpad-widget--editing': editMode,
			'launchpad-widget--announcement':
				asksForConfirmation || framedAsAnnouncement,
			'launchpad-widget--announcement-flat': framedAsAnnouncement,
			'launchpad-widget--list-head': drawsListHead,
			'launchpad-widget--banner': isBanner,
			'launchpad-widget--banner-plain': isPlainBannerLook,
			'launchpad-widget--ground': onGround,
			'launchpad-widget--menu-titled': showHeader && menuTitle !== '',
			'launchpad-widget--menu-title-unseen':
				showHeader
				&& menuTitle !== ''
				&& placement.content?.style !== 'tree',
			'launchpad-widget--menu-link-rows': drawsMenuLinkRows,
			'launchpad-widget--menu-group-rows': drawsMenuGroupRows,
			'launchpad-widget--people-hex': drawsPeopleHex,
			'launchpad-widget--needs-action': needsAction,
		}"
		:data-testid="
			placement?.id ? `widget-placement-${placement.id}` : 'widget-placement'
		"
		:data-widget-id="placement?.widgetId">
		<CnWidgetWrapper
			class="launchpad-widget__wrapper"
			:title="wrapperTitle"
			:translate="headerTranslate"
			:showTitle="showHeader"
			:chrome="wrapperChrome"
			:iconUrl="widgetIconUrl"
			:iconClass="widget && widget.iconClass ? widget.iconClass : null"
			:styleConfig="styleConfig"
			:buttons="widgetButtons"
			:headerLink="headerLink"
			:singleRow="singleRow"
			:headerActions="headerActions"
			:subtitle="headStatus.subtitle"
			:borderless="isChromelessFrame || onGround"
			:flush="isChromelessFrame || rendersOwnHeader || onGround"
			:showRefresh="refreshesFromMenu"
			:showRequestFeature="false"
			:documentationUrl="widgetDocsUrl"
			:docsAnchor="widgetDocsAnchor(placement && placement.widgetId)"
			:showActions="false"
			:needsAction="needsAction"
			:actionsMenuLabel="actionsMenuLabel"
			:loading="!contentLoaded || holdContent"
			:placeholder="placeholder"
			titleIconPosition="left"
			@refresh="onMenuRefresh">
			<!-- REQ-WDG-055: the placement's own icon left of the title
			     (`content.titleIcon`: a registry key, a URL or an SVG path). -->
			<template v-if="titleIcon" #title-icon>
				<CnDashboardIcon :name="titleIcon" :size="18" />
			</template>
			<!-- REQ-IFRAME-005: the "Outage" tag in the card head, by icon-free
			     text so it never relies on colour alone. -->
			<!-- REQ-WDG-056: a widget's header note ("9 of 11 present", the
			     `header` event's `note`) right of the title, before the header link. -->
			<!-- REQ-WDG-057: or the placement's own `content.headerNote` when the
			     widget reports none ("uit Dossiq en je agenda"). -->
			<!-- REQ-WDG-058: in a single-row card (`content.singleRow`) the note sits
			     right after the title, before the body, instead of among the actions. -->
			<template v-if="headerNoteText && !singleRow" #actions>
				<span
					class="launchpad-widget__head-note"
					data-testid="widget-head-note"
					>{{ headerNoteText }}</span
				>
			</template>
			<!-- REQ-WDG-059: the total a widget reports (`header` event `count`,
			     the list's `content.headerCount: true`) right after the title. -->
			<template
				v-if="
					headStatus.outage
					|| headCount !== null
					|| (singleRow && headerNoteText)
				"
				#title-meta>
				<span
					v-if="headCount !== null"
					class="launchpad-widget__head-count"
					data-testid="widget-head-count"
					>{{ headCount }}</span
				>
				<span
					v-if="headStatus.outage"
					class="launchpad-widget__outage-tag"
					data-testid="widget-outage-tag">
					{{ t('launchpad', 'Outage') }}
				</span>
				<span
					v-if="singleRow && headerNoteText"
					class="launchpad-widget__head-note"
					data-testid="widget-head-note"
					>{{ headerNoteText }}</span
				>
			</template>
			<!-- REQ-ACK-002: the read confirmation the reader still owes, as the
			     card's foot row under its content (board LpIntranet). Not in
			     edit mode, so an author can still configure the widget. -->
			<template v-if="showAcknowledgementGate" #footer>
				<AcknowledgementPrompt
					:placement="placement"
					@acknowledged="$emit('acknowledged', placement)" />
			</template>
			<!-- REQ-WDG-044: the content below the fold mounts when it comes
			     into view (or once the page has settled); the card shows at once. -->
			<!-- REQ-WDG-046: until then the card waits in the widget's
			     declared placeholder (widget-declared-placeholders: CnWidgetWrapper
			     draws it, aria-busy on the card), and a widget that fails to show
			     keeps its error inside this card. -->
			<!-- REQ-FPS-004: the card leaves its placeholder when the renderer
			     says its first content has settled (`loaded`), or fails to show. -->
			<!-- REQ-TMPL-022: a widget whose source is still being asked for keeps
			     its placeholder, so it does not show before the answer; it is
			     created and reads beside the question (REQ-TMPL-022b). -->
			<LazyMount :eager="mountsAtOnce" :rootMargin="contentRootMargin">
				<WidgetErrorBoundary @failed="contentLoaded = true">
					<WidgetMenuActionsRelay @change="widgetMenuActions = $event">
						<WidgetRenderer
							ref="renderer"
							:widget="widget"
							:placement="placement"
							:editMode="editMode"
							@loaded="contentLoaded = true"
							@unavailable="unavailable = true"
							@status="onRendererStatus"
							@header="onRendererHeader"
							@editRequest="$emit('edit', placement)"
							@addChild="
								(target) => $emit('addChild', placement, target)
							"
							@childLayout="
								(content) => $emit('childLayout', placement, content)
							" />
					</WidgetMenuActionsRelay>
				</WidgetErrorBoundary>
			</LazyMount>
		</CnWidgetWrapper>

		<!-- One shared edit cog for every widget type (data, NC, chrome-less),
		     shown in edit mode. Sits top-right over the wrapper's header area.
		     The absolute positioning lives on this wrapper DIV, not on
		     the menu itself: the cog's root is an NcActions `.action-item`
		     which sets `position: relative` at equal specificity, so positioning
		     the component directly loses the cascade tie and the cog drops into
		     flow (pushing content). Wrapping matches the shared nc-vue
		     CnDashboardPage pattern. -->
		<!-- dashboards-personal-hide-ui REQ-PERSUI-001: in view mode a widget
		     on a shared dashboard can be hidden for this person only. Not
		     offered for a compulsory widget (the server refuses it anyway). -->
		<!-- REQ-WDG-050: in view mode the menu only holds actions for the
		     reader; Create embed token lives in the edit menu below. -->
		<!-- REQ-WDG-050: in view mode every reader gets the card's menu, at
		     rest, whatever the dashboard (an admin template, a published group
		     dashboard, their own). Refresh, Documentation, Request a feature
		     and Report a bug are always there; Hide for me only where the reader
		     may hide the widget (REQ-WDG-061). -->
		<div
			v-if="showReaderMenu"
			class="launchpad-widget__cog launchpad-widget__cog--reader">
			<CnActionsMenu
				:iconOnly="true"
				:actionsMenuLabel="
					t('launchpad', 'Actions for {name}', { name: menuName })
				"
				:title="menuName"
				:widgetId="placement && placement.widgetId ? placement.widgetId : ''"
				:surface="`widget:${placement && placement.widgetId ? placement.widgetId : ''}`"
				:documentationUrl="widgetDocsUrl"
				:docsAnchor="widgetDocsAnchor(placement && placement.widgetId)"
				:showRefresh="false"
				testidBase="widget-reader">
				<!-- REQ-WDG-061: the board order (WidgetChrome): the widget's own
				     actions, Refresh, Hide for me, one separator, then the help
				     items CnActionsMenu draws (Documentation, Request a feature,
				     Report a bug). -->
				<template #primary-items>
					<NcActionButton
						v-for="entry in widgetMenuActions"
						:key="entry.key"
						:closeAfterClick="true"
						:data-testid="`widget-reader-menu-action-${entry.key}`"
						@click="entry.run()">
						<template v-if="entry.icon" #icon>
							<CnIcon :name="entry.icon" :size="20" />
						</template>
						{{ entry.label }}
					</NcActionButton>
					<!-- widget-menu-actions: the placement's own content.menuActions,
					     after the widget's relayed actions and before Refresh. -->
					<NcActionButton
						v-for="entry in placementMenuEntries"
						:key="entry.key"
						:closeAfterClick="true"
						:data-testid="`widget-reader-placement-action-${entry.key}`"
						@click="entry.run()">
						<template v-if="entry.icon" #icon>
							<CnIcon :name="entry.icon" :size="20" />
						</template>
						{{ entry.label }}
					</NcActionButton>
					<NcActionButton
						:closeAfterClick="true"
						data-testid="widget-reader-action-refresh"
						@click="onMenuRefresh">
						<template #icon>
							<Refresh :size="20" />
						</template>
						{{ t('launchpad', 'Refresh') }}
					</NcActionButton>
					<NcActionButton
						v-if="showHideForMe"
						:closeAfterClick="true"
						data-testid="widget-hide-for-me"
						@click="$emit('hideForMe', placement)">
						<template #icon>
							<EyeOff :size="20" />
						</template>
						{{ t('launchpad', 'Hide for me') }}
					</NcActionButton>
					<NcActionSeparator />
				</template>
			</CnActionsMenu>
		</div>
		<!-- LpEdit: in edit mode every widget shows a drag grip at its top
		     left and the three-dot menu at its top right. -->
		<span
			v-if="editMode"
			class="launchpad-widget__grip"
			aria-hidden="true"
			data-testid="widget-drag-grip">
			<DragVertical :size="16" />
		</span>
		<!-- REQ-PERM-004: in edit mode a compulsory widget carries a lock, beside
		     its menu, so the author sees why it has no Delete. Never in view mode. -->
		<!-- REQ-TTL-003: the title widget, which every dashboard has once,
		     says "Fixed" beside its menu instead of the lock. -->
		<span
			v-if="showCompulsoryIndicator && isCompulsoryType"
			class="launchpad-widget__fixed"
			:title="
				t(
					'launchpad',
					'Fixed widget: every dashboard has exactly one title. It cannot be removed or doubled.',
				)
			"
			data-testid="widget-fixed-pill">
			<LockOutline :size="12" />
			{{ t('launchpad', 'Fixed') }}
		</span>
		<span
			v-else-if="showCompulsoryIndicator"
			class="launchpad-widget__compulsory"
			role="img"
			:aria-label="t('launchpad', 'Required: this widget cannot be removed')"
			:title="t('launchpad', 'Required: this widget cannot be removed')"
			data-testid="widget-compulsory-indicator">
			<LockOutline :size="16" />
		</span>
		<div v-if="editMode" class="launchpad-widget__cog">
			<!-- REQ-CVUI-007: the menu also holds "Who sees this widget?".
			     REQ-TTL-003: the title's menu holds Configure and a note only. -->
			<WidgetEditMenu
				:menuLabel="t('launchpad', 'Widget menu')"
				:removeLocked="!canRemove || isCompulsoryType"
				:editLabel="isCompulsoryType ? t('launchpad', 'Configure') : ''"
				:showWhoSees="!isCompulsoryType"
				:showMove="!isCompulsoryType"
				:showReadConfirmation="!isCompulsoryType"
				:hideDuplicate="isCompulsoryType"
				:note="
					isCompulsoryType
						? t(
								'launchpad',
								'The title belongs to the dashboard. You can move and resize it, not remove or duplicate it.',
							)
						: ''
				"
				:embedHref="isCompulsoryType ? '' : embedHref"
				:embedDisabled="embedDisabled"
				:embedAsksFirst="embedAsksFirst"
				@edit="$emit('edit', placement)"
				@move="$emit('move', placement)"
				@whoSees="$emit('whoSees', placement)"
				@readConfirmation="$emit('readConfirmation', placement)"
				@duplicate="$emit('duplicate', placement.id)"
				@embed="$emit('embed', $event)"
				@remove="$emit('remove', placement.id)" />
		</div>
	</div>
</template>

<script>
import {
	CnActionsMenu,
	CnDashboardIcon,
	CnIcon,
	CnWidgetWrapper,
	NcActionButton,
	NcActionSeparator,
} from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import DragVertical from 'vue-material-design-icons/DragVertical.vue'
import EyeOff from 'vue-material-design-icons/EyeOff.vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import AcknowledgementPrompt from './AcknowledgementPrompt.vue'
import LazyMount from './LazyMount.vue'
import WidgetErrorBoundary from './WidgetErrorBoundary.vue'
import WidgetMenuActionsRelay from './WidgetMenuActionsRelay.vue'
import WidgetRenderer from './WidgetRenderer.vue'
import WidgetEditMenu from './Widgets/WidgetEditMenu.vue'
import {
	FLAG_PROP,
	LIST_PROP,
	NULLABLE_OBJECT_PROP,
	REQUIRED_OBJECT_PROP,
	TEXT_PROP,
} from '../constants/propDefinitions.js'
import { getWidgetTypeEntry } from '../constants/widgetRegistry.js'
import { placementShowsTitle } from '../utils/calendarCardContent.js'
import { isDraftPlacement } from '../utils/editDraft.js'
import { inFirstViewport } from '../utils/firstViewport.js'
import { syncScrollRegions } from '../utils/focusableScrollRegion.js'
import { withQuery } from '../utils/objectListExtras.js'
import { placementMenuActions } from '../utils/placementMenuActions.js'
import { readerText } from '../utils/readerLanguage.js'
import { isTilePlacement } from '../utils/tilePlacement.js'
import { isPlainBanner, isWelcomeBanner } from '../utils/welcomeBanner.js'
import { WIDGET_DOCS_URL, widgetDocsAnchor } from '../utils/widgetDocs.js'
import { placementPlaceholder } from '../utils/widgetPlaceholder.js'
import {
	menuTitle as placementMenuTitle,
	readerCardName,
	resolveWidgetTitle,
	visibleCardName,
} from '../utils/widgetTitle.js'

/**
 * The observer margin of a widget's content: none, so content below the first
 * screen mounts when its card comes into view.
 */
export const WIDGET_ROOT_MARGIN = '0px'

/**
 * A text as written: the identity translate.
 *
 * @param {string} text The text.
 * @return {string} The same text.
 */
const asWritten = (text) => text

/**
 * Whether two links lead to the same page, ignoring the host, `/index.php`
 * and a trailing slash.
 *
 * @param {string} a A link.
 * @param {string} b Another link.
 * @return {boolean}
 */
export function sameDestination(a, b) {
	const path = (link) =>
		String(link ?? '')
			.replace(/^[a-z]+:\/\/[^/]+/i, '')
			.replace(/^\/index\.php/, '')
			.replace(/\/+$/, '')
	return a !== undefined && a !== null && path(a) === path(b)
}

/**
 * Whether this page is the headless export render (`?export=1`).
 *
 * @param {Location} [location] Injected for tests.
 * @return {boolean}
 * @spec openspec/changes/archive/2026-11-25-widgets-below-the-fold-load-on-view/specs/widgets/spec.md#requirement-a-widget-below-the-fold-loads-when-it-comes-into-view-req-wdg-044
 */
export function isExportRender(
	location = typeof window !== 'undefined' ? window.location : null,
) {
	if (!location || typeof location.search !== 'string') {
		return false
	}
	return new URLSearchParams(location.search).get('export') === '1'
}

/** Widget types whose card draws a hairline under its title on the board look. */
const LIST_HEAD_TYPES = [
	'files',
	'calendar',
	'announcements',
	'status-report',
	'nc-widget',
]

/**
 * Where a widget's `content.headerLink` may sit, and the name nextcloud-vue's
 * CnWidgetWrapper gives that spot: the card footer (the default), the header
 * right of the title (the library's `actions`, before the menu; it reads any
 * other value as the footer), or under the title (REQ-WDG-054).
 */
const HEADER_LINK_PLACEMENTS = {
	footer: 'footer',
	header: 'actions',
	title: 'title',
}

export default {
	name: 'WidgetWrapper',

	components: {
		CnActionsMenu,
		CnDashboardIcon,
		CnIcon,
		CnWidgetWrapper,
		DragVertical,
		EyeOff,
		LockOutline,
		NcActionButton,
		NcActionSeparator,
		Refresh,
		WidgetMenuActionsRelay,
		WidgetRenderer,
		WidgetEditMenu,
		AcknowledgementPrompt,
		LazyMount,
		WidgetErrorBoundary,
	},

	/**
	 * REQ-WDG-050: the widget on the dashboard that holds a well's or tabs
	 * widget's children, for their edit menu (embed subject, duplicate, remove).
	 *
	 * @return {object}
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
	 */
	provide() {
		return {
			launchpadChildOwner: () => this.placement ?? null,
		}
	},

	props: {
		placement: REQUIRED_OBJECT_PROP,

		widget: NULLABLE_OBJECT_PROP,

		/**
		 * The Nextcloud Dashboard widget catalog.
		 *
		 * Needed in addition to `widget` because an `nc-widget` placement
		 * proxies a DIFFERENT widget than its own `widgetId` names, and
		 * resolving that title needs the whole catalog rather than the single
		 * pre-resolved entry. Passed as a prop rather than read from the store
		 * so this stays a presentational component that mounts without pinia.
		 */
		availableWidgets: LIST_PROP,

		editMode: FLAG_PROP,

		// REQ-TMPL-022: keep the placeholder while the page asks whether the
		// widget's source is on this instance; the widget is created and reads
		// meanwhile (REQ-TMPL-022b).
		holdContent: FLAG_PROP,

		// REQ-ACK-002: whether this placement is an outstanding mandatory-read
		// item for the current user. Resolved by the parent from the pending
		// set; defaults false so widgets without a requirement are unchanged.
		outstandingAcknowledgement: FLAG_PROP,

		// dashboards-personal-hide-ui: the host allows "Hide for me" here
		// (a shared dashboard the viewer does not own).
		canHideForMe: FLAG_PROP,

		// REQ-PERM: the host refuses removal (a compulsory widget on a dashboard
		// held with less than full permission), so the cog offers no Delete.
		removeLocked: FLAG_PROP,

		// embedded-analytics task 40: the Beheer ▸ Embeds link that creates an
		// embed token for this widget; '' when the viewer may not create one.
		embedHref: TEXT_PROP,

		// REQ-WDG-050 / REQ-EDIT-003: the draft has unsaved changes, so Create
		// embed token emits `embed` for the host to ask to save first.
		embedAsksFirst: FLAG_PROP,
	},

	emits: [
		'remove',
		'style',
		'edit',
		'move',
		'whoSees',
		'readConfirmation',
		'duplicate',
		'embed',
		'acknowledged',
		'hideForMe',
		'menuAction',
		'addChild',
		'childLayout',
	],

	data() {
		return {
			// #3732: Actions → Documentation opens Launchpad's widget page.
			widgetDocsUrl: WIDGET_DOCS_URL,
			// What the renderer reports for the card head (REQ-IFRAME-005):
			// the source line under the title and the outage tag.
			headStatus: { subtitle: '', outage: false },
			// #3781: the renderer says the widget cannot be shown (an
			// older-type widget with the legacy bridge off); its own footer
			// links then stay out so the whole message can be read.
			unavailable: false,
			headNote: '',
			headLink: null,
			// REQ-WDG-061: the actions the widget hands to the card's ⋯ menu.
			widgetMenuActions: [],
			headCount: null,
			// Whether the widget says it holds something needing action
			// (`header` event `attention`, a list's `content.attentionWhen`).
			headAttention: false,
			// Whether the content has settled: the renderer's `loaded`, or its
			// first render when it does not emit one, or a failure to show.
			// Until then the card waits in its placeholder (REQ-FPS-004,
			// widget-declared-placeholders).
			contentLoaded: false,
		}
	},

	computed: {
		/**
		 * Whether the placement lies on the page ground (`styleConfig.surface:
		 * 'ground'`): no card frame and no body padding, the title kept, so its
		 * heading and content line up with the page column (board kvk/LpStart's
		 * "Nieuws van KVK" and "Werkinstructies").
		 *
		 * @return {boolean}
		 * @spec openspec/changes/widget-on-page-ground/specs/widgets/spec.md
		 */
		onGround() {
			return this.styleConfig?.surface === 'ground'
		},

		/**
		 * Whether the placement is the welcome banner, which the page styles
		 * as board LpIntranet's "Welkom" (REQ-DWB-008).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
		 */
		isBanner() {
			return isWelcomeBanner(this.placement)
		},

		/**
		 * @return {boolean} The welcome banner in LpToday's plain look (`content.bannerLook: "plain"`).
		 * @spec openspec/specs/default-widget-bundle/spec.md
		 */
		isPlainBannerLook() {
			return isPlainBanner(this.placement)
		},

		/**
		 * Whether the card draws the hairline under its title that a list
		 * card has on the board look (files, calendar, announcements, status
		 * report), known from the type, so it is there while the card waits
		 * and the rows do not drop when the renderer arrives (live 28 Nov:
		 * 9 px on Agenda vandaag, first-paint-skeleton REQ-FPS-003).
		 *
		 * A placement may say otherwise with `content.listHead` (a boolean):
		 * board conduction/LpToday rules off its task list under the title and
		 * draws its news card without that rule.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
		 */
		drawsListHead() {
			const own = this.placement?.content?.listHead
			if (typeof own === 'boolean') {
				return own
			}
			return LIST_HEAD_TYPES.includes(this.placement?.widgetId)
		},

		/**
		 * The shape the card waits in: the placement's own declaration, the
		 * registry's for its type, the Nextcloud widget's from the catalogue,
		 * else rows; the order the first-paint shell uses on the server.
		 *
		 * @return {{shape: string, count?: number}}
		 * @spec openspec/changes/archive/2026-11-28-widget-declared-placeholders/specs/first-paint-shell/spec.md#requirement-the-placeholder-shape-comes-from-the-widgets-declaration-req-fps-009
		 */
		placeholder() {
			return placementPlaceholder(this.placement, this.widget)
		},

		/**
		 * REQ-WDG-050: Create embed token is disabled for a widget that is not
		 * stored yet: no placement, or one the draft added.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 */
		embedDisabled() {
			const id = this.placement?.id
			return (
				id === undefined || id === null || isDraftPlacement(this.placement)
			)
		},

		/**
		 * Whether the content mounts at once instead of when it comes into
		 * view: in edit mode, in the headless export render (`?export=1`),
		 * which prints the whole dashboard, and on the first screen. A widget
		 * further down waits until its card is in view or the page has
		 * settled, so its source read is not part of the page's load
		 * (widgets-below-first-screen-wait-for-view).
		 *
		 * @return {boolean}
		 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
		 */
		mountsAtOnce() {
			return (
				this.editMode || isExportRender() || inFirstViewport(this.placement)
			)
		},

		/**
		 * How far ahead of the visible area a widget below the first screen
		 * mounts: not ahead at all, so a card mounts when it comes into view
		 * (or once the page has settled), not as soon as the observer first
		 * reports a card one screen down.
		 *
		 * @return {string} The observer's rootMargin.
		 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-a-widget-below-the-fold-loads-when-it-comes-into-view-req-wdg-044
		 */
		contentRootMargin() {
			return WIDGET_ROOT_MARGIN
		},

		/**
		 * Whether "Hide for me" is offered: view mode, allowed by the host,
		 * and not a compulsory widget.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		showHideForMe() {
			return (
				this.canHideForMe
				&& !this.editMode
				&& Number(this.placement?.isCompulsory) !== 1
				// REQ-TTL-003: the title widget is never hidden, whatever its stored flag says.
				&& !this.isCompulsoryType
			)
		},

		/**
		 * Whether this placement renders a reusable tile, identified by the
		 * `tile-` widgetId prefix.
		 *
		 * @spec openspec/specs/tiles/spec.md#requirement-list-user-tiles-req-tile-002
		 * @return {boolean} True for tile placements.
		 */
		isTileWidget() {
			return (
				this.placement.widgetId
				&& this.placement.widgetId.startsWith('tile-')
			)
		},

		/**
		 * REQ-ACK-011: whether the placement asks its readers to confirm they
		 * read it. Such a placement is an announcement and wears the boards'
		 * announcement frame (LpToday, LpIntranet), confirmed or not.
		 *
		 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-a-placement-that-asks-for-confirmation-looks-like-an-announcement-req-ack-011
		 * @return {boolean}
		 */
		asksForConfirmation() {
			return Number(this.placement?.requiresAcknowledgement) === 1
		},

		/**
		 * REQ-ACK-012: whether the placement asks for the announcement frame
		 * itself (`content.frame: 'announcement'`), without a read gate. Its
		 * card is then the frame: the item inside draws no box of its own.
		 *
		 * @return {boolean}
		 */
		framedAsAnnouncement() {
			return this.placement?.content?.frame === 'announcement'
		},

		/**
		 * REQ-MENU-014: whether a menu placement draws its links as rows
		 * (`content.linkRows: true`): each link a 34px row on the card's inset
		 * with a chevron at its end, the groups as small captions (board
		 * LpDepartment). Absent or false keeps the flat link list.
		 *
		 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-014-a-menu-placement-can-draw-its-links-as-rows
		 * @return {boolean}
		 */
		drawsMenuLinkRows() {
			return (
				this.placement?.widgetId === 'menu'
				&& this.placement?.content?.linkRows === true
			)
		},

		/**
		 * REQ-MENU-015: whether a menu placement draws its groups as
		 * collapsible headings over indented links (`content.groupRows: true`):
		 * a chevron at the start of each heading, the links along a rule
		 * (board LpToday "Intranet menu"). Absent or false keeps the flat list.
		 *
		 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-015-a-menu-placement-can-draw-its-groups-as-headings-over-indented-links
		 * @return {boolean}
		 */
		drawsMenuGroupRows() {
			return (
				this.placement?.widgetId === 'menu'
				&& this.placement?.content?.groupRows === true
			)
		},

		/**
		 * Whether a people list draws its initials in pointy-top hexagons and
		 * its status as a chip (`content.avatarShape: 'hex'`, board
		 * conduction/LpToday "Team"). Any other value keeps the round badge.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/widgets/spec.md
		 */
		drawsPeopleHex() {
			return (
				this.placement?.widgetId === 'people'
				&& this.placement?.content?.avatarShape === 'hex'
			)
		},

		/**
		 * REQ-ACK-002: whether the forced-delivery read-gate should overlay
		 * this widget — the placement requires an acknowledgement the current
		 * user still owes, and we are NOT in edit mode (an author configuring
		 * the widget is not a recipient sign-off context).
		 *
		 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
		 * @return {boolean} true when the sign-off prompt must block the widget.
		 */
		showAcknowledgementGate() {
			if (this.editMode) {
				return false
			}
			return (
				Number(this.placement?.requiresAcknowledgement) === 1
				&& this.outstandingAcknowledgement
			)
		},

		/**
		 * Widget types that own their entire visual surface — labels, dividers,
		 * header banners, the registry-driven `tile`, the `app-tile` and the
		 * `today-first` hero (its own ground and radius; a card round it reads as
		 * a widget in a widget). They keep a borderless
		 * / flush wrapper (no frame, no wrapper header) so the renderer paints
		 * edge to edge; the edit cog still overlays on top. (nc-widget is NOT
		 * here: CnNcWidgetWidget renders just a header + content, so it needs the
		 * card frame — see `rendersOwnHeader`.)
		 *
		 * @spec openspec/specs/widgets/spec.md
		 */
		isChromelessType() {
			return [
				'label',
				'section-heading',
				'title',
				'divider',
				'header',
				'tile',
				'app-tile',
				'today-first',
			].includes(this.placement?.widgetId)
		},

		/**
		 * Types whose renderer paints its own header/title, so the wrapper must
		 * keep the card frame but suppress its own header to avoid a double
		 * title: the NC Dashboard widget (CnNcWidgetWidget). A Menu's own title
		 * goes in the card header instead, see `menuTitle`.
		 *
		 * @spec openspec/specs/widgets/spec.md
		 * @return {boolean} true when the renderer owns the header.
		 */
		rendersOwnHeader() {
			return (
				this.placement?.widgetId === 'nc-widget'
				&& this.placement?.content?.showHeader !== false
			)
		},

		/**
		 * A Menu's own title (`content.title`). With the card title shown, the
		 * card heads the menu with it, so the Menu has the same title place and
		 * Actions as other cards; a bar or mega menu keeps it for screen
		 * readers only (#3498). With the card title off, the menu draws its
		 * own heading as before.
		 *
		 * @return {string} The title, or '' for another widget or an untitled menu.
		 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-001-widget-registration-and-default-structure
		 */
		menuTitle() {
			return placementMenuTitle(this.placement || {})
		},

		/**
		 * Whether the card carries its attention mark (the Conduction look's
		 * orange hex before the title): only while the widget reports a row
		 * that needs the reader's action, never in edit mode.
		 *
		 * @spec openspec/specs/widgets/spec.md
		 * @return {boolean}
		 */
		needsAction() {
			return !this.editMode && this.headAttention
		},

		/**
		 * Whether the reader's menu shows: by default on every card in view
		 * mode, for every reader, on any dashboard; a placement whose content
		 * sets `showActions: false` opts out. In edit mode the widget's own
		 * three-dot menu takes its place (LpEdit); a tile, the title, the
		 * today-first hero (it holds the page's More) and the export render
		 * have none.
		 *
		 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 * @return {boolean}
		 */
		showReaderMenu() {
			return (
				!this.editMode
				&& !isTilePlacement(this.placement)
				// REQ-TTL-003: the title widget is the dashboard's heading, not a card.
				&& !this.isCompulsoryType
				&& this.placementAllowsReaderMenu
				&& !isExportRender()
			)
		},

		/**
		 * Whether the placement itself leaves room for the reader's menu: the
		 * today-first hero holds the page's More at its top right
		 * (headerActionsDock HERO_DOCK_CLASS), where a card menu sat under it,
		 * and a placement whose content sets `showActions: false` opts out.
		 *
		 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 * @return {boolean}
		 */
		placementAllowsReaderMenu() {
			return (
				this.placement?.widgetId !== 'today-first'
				&& this.placement?.content?.showActions !== false
			)
		},

		/**
		 * Whether the card's Actions menu offers Refresh. Only the people
		 * widget refreshes from there: the board look (LpIntranet, LpToday)
		 * draws its search field without the inline refresh button, so the
		 * force refresh REQ-PPL-012 requires moves into the card's menu.
		 *
		 * @spec openspec/specs/people-widget/spec.md
		 * @return {boolean}
		 */
		refreshesFromMenu() {
			return this.placement?.widgetId === 'people'
		},

		/**
		 * Buttons in the card's title row. The compact Files list draws its
		 * Upload there (LpWorkspace "Bestanden") and asks the widget to open
		 * its file picker.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/widgets/spec.md
		 */
		headerActions() {
			const content = this.placement?.content || {}
			if (
				this.editMode
				|| this.placement?.widgetId !== 'files'
				|| content.layout !== 'compact'
				|| content.allowUpload !== true
			) {
				return []
			}
			const placementId = this.placement.id
			return [
				{
					key: 'upload',
					label: this.t('launchpad', 'Upload'),
					icon: 'Upload',
					variant: 'secondary',
					run: () =>
						window.dispatchEvent(
							new CustomEvent('cn-files-widget:upload', {
								detail: { placementId },
							}),
						),
				},
			]
		},

		/**
		 * The placement's own reader-menu actions (`content.menuActions`): a
		 * link opens in this tab, an event goes to the dashboard as
		 * `menuAction`, and as a `launchpad:widget-menu-action` window event
		 * and a window event of its own name, both naming the placement, so the
		 * widget that handles it can listen for its placement.
		 *
		 * @return {Array<{key: string, label: string, icon: string, run: () => unknown}>}
		 * @spec openspec/changes/widget-menu-actions/specs/widgets/spec.md#requirement-a-placement-adds-its-own-actions-to-its-reader-menu
		 */
		placementMenuEntries() {
			const placement = this.placement
			return placementMenuActions(placement, {
				text: readerText,
				navigate: (href) => window.location.assign(href.startsWith('/apps/') ? generateUrl(href) : href),
				dispatch: (action) => {
					const detail = { placementId: placement?.id ?? null, event: action.event, payload: action.payload }
					this.$emit('menuAction', detail)
					window.dispatchEvent(new CustomEvent('launchpad:widget-menu-action', { detail }))
					// The event's own name too, naming the placement, as the
					// files widget's `cn-files-widget:upload`: a widget listens
					// for its own events without knowing LaunchPad.
					window.dispatchEvent(new CustomEvent(action.event, { detail }))
				},
			})
		},

		/** @spec openspec/specs/widgets/spec.md */
		isChromelessFrame() {
			return this.isTileWidget || this.isChromelessType
		},

		/**
		 * Card chrome variant forwarded to CnWidgetWrapper. Card widgets (NC
		 * dashboard widgets + data widgets) use the shared `nc-dashboard`
		 * variant so they are visually identical to the native Nextcloud
		 * dashboard (apps/dashboard) by default — same tokens, user-overridable
		 * via styleConfig. Chromeless surfaces (tiles, labels, dividers,
		 * headers) keep the default chrome since they paint their own surface.
		 *
		 * @spec openspec/specs/widgets/spec.md
		 * @return {string} 'nc-dashboard' for card widgets, else 'default'.
		 */
		wrapperChrome() {
			return this.isChromelessFrame ? 'default' : 'nc-dashboard'
		},

		/** @spec openspec/specs/widgets/spec.md */
		showHeader() {
			if (this.isTileWidget || this.rendersOwnHeader) {
				return false
			}
			if (this.isChromelessType && !this.placement.customTitle) {
				return false
			}
			return placementShowsTitle(this.placement)
		},

		/** @spec openspec/specs/widgets/spec.md */
		/**
		 * The header title. Shares one resolver with quick search so the name
		 * shown on the tile and the name it is findable by cannot drift — see
		 * `utils/widgetTitle.js`.
		 *
		 * `availableWidgets` rather than the single `widget` prop, because an
		 * `nc-widget` placement proxies a DIFFERENT widget than its own
		 * `widgetId` names, and resolving that needs the whole catalog.
		 *
		 * @return {string} the title to render.
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-002
		 */
		widgetTitle() {
			return resolveWidgetTitle(this.placement, this.availableWidgets)
		},

		/**
		 * The title handed to CnWidgetWrapper. With a header row it is the
		 * header's text; without one it only names the card's content region,
		 * so it is the card's own name ("Omgevingen"), not the widget type
		 * ("Statistic / KPI") five KPI cards would otherwise all share.
		 *
		 * @return {string}
		 * @spec openspec/specs/grid-layout/spec.md#req-grid-008
		 */
		wrapperTitle() {
			if (this.showHeader) {
				return this.widgetTitle
			}
			return readerCardName(this.placement, this.availableWidgets)
		},

		/**
		 * The name the card's action menu carries: the header title when the
		 * card draws one, else the name its body shows (a stat card's label,
		 * a heading's text), so the menu reads "Actions for Leads" and not
		 * the widget type the reader never sees.
		 *
		 * @return {string}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 */
		menuName() {
			if (this.showHeader) {
				return this.widgetTitle
			}
			return visibleCardName(this.placement) || this.widgetTitle
		},

		/**
		 * The menu trigger's label for CnWidgetWrapper: empty while the header
		 * shows a title (the wrapper names the menu after it), else
		 * "Actions for <name in the body>".
		 *
		 * @return {string}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 */
		actionsMenuLabel() {
			if (this.showHeader) {
				return ''
			}
			return t('launchpad', 'Actions for {name}', { name: this.menuName })
		},

		/**
		 * The placement's own title icon (`content.titleIcon`), following the
		 * dashboard icon convention: a registry key, a URL or an SVG path.
		 * Null when the placement names none.
		 *
		 * @return {string|null}
		 * @spec openspec/changes/archive/2026-12-04-widget-title-icon/specs/widgets/spec.md#requirement-req-wdg-055-a-placement-can-carry-its-own-title-icon
		 */
		/**
		 * The translate function for the card head: the texts as the author
		 * wrote them when the placement says `content.headerTextAsWritten: true`
		 * (a Dutch title "Mail" stays "Mail"), else null so the app's catalogue
		 * translates them as before.
		 *
		 * @return {((text: string) => string)|null}
		 * @spec openspec/changes/archive/2026-12-04-cards-own-height/specs/widgets/spec.md#requirement-a-card-head-can-show-its-texts-as-written
		 */
		headerTranslate() {
			return this.placement?.content?.headerTextAsWritten === true
				? asWritten
				: null
		},

		titleIcon() {
			const icon = this.placement?.content?.titleIcon
			return typeof icon === 'string' && icon.trim() !== '' ? icon : null
		},

		/** @spec openspec/specs/widgets/spec.md */
		widgetIconUrl() {
			return this.widget?.iconUrl || null
		},

		/** @spec openspec/specs/widgets/spec.md */
		widgetButtons() {
			if (this.unavailable) {
				return []
			}
			const buttons = this.widget?.buttons || []
			const headerHref = this.headerLink?.href
			if (!headerHref) {
				return buttons
			}
			return buttons.filter(
				(button) => !sameDestination(button?.link, headerHref),
			)
		},

		/**
		 * The card's link to its app (`content.headerLink`, `{ label, href,
		 * placement? }`), by default at the foot of the card under a rule, as
		 * LpToday draws "Agenda openen" and the LpDemo boards "Mail openen".
		 * `placement` `header` puts it right of the title, `title` under it.
		 * `lead` is plain text drawn right before a header link.
		 * Null without a label and a link. The label is shown in the reader's
		 * language.
		 *
		 * @return {{label: string, href: string, placement: string}|null}
		 * @spec openspec/changes/archive/2026-12-04-header-link-placement/specs/widgets/spec.md#requirement-req-wdg-054-a-widgets-link-sits-where-its-placement-says
		 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-a-widgets-header-link-can-carry-query-parameters-req-wdg-078
		 * @spec openspec/changes/lpvandaag-start-page/specs/lpvandaag-start-page/spec.md#requirement-the-start-page-fits-the-screen
		 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
		 */
		/**
		 * The note right of the title: the one the widget reports, else the
		 * placement's own `content.headerNote` (REQ-WDG-057); '' shows none.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-12-04-attention-plain-rows/specs/widgets/spec.md#requirement-req-wdg-057-a-placement-can-set-its-own-header-note
		 */
		headerNoteText() {
			if (this.headNote !== '') {
				return this.headNote
			}
			const note = this.placement?.content?.headerNote
			return note ? readerText(note) || '' : ''
		},

		/**
		 * Whether the card lays out as one row: title, note, body, header link
		 * (`content.singleRow`, nextcloud-vue CnWidgetWrapper `singleRow`).
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-12-04-kvk-team-strip-single-row/specs/widgets/spec.md#requirement-req-wdg-058-a-placement-can-lay-its-card-out-as-one-row
		 */
		singleRow() {
			return this.placement?.content?.singleRow === true
		},

		/**
		 * @spec openspec/specs/widgets/spec.md
		 */
		headerLink() {
			// The placement's own link wins; else the one the widget reports (REQ-WDG-060).
			const link = this.placement?.content?.headerLink || this.headLink
			const label = readerText(link?.label)
			if (
				!link
				|| label === ''
				|| typeof link.href !== 'string'
				|| link.href === ''
			) {
				return null
			}
			const placement = Object.hasOwn(HEADER_LINK_PLACEMENTS, link.placement)
				? HEADER_LINK_PLACEMENTS[link.placement]
				: 'footer'
			// headerLink.query: parameters appended to the href (REQ-WDG-078).
			const href = withQuery(link.href, link.query)
			// headerLink.lead: plain text before the link (nextcloud-vue CnWidgetWrapper).
			const lead = readerText(link.lead)
			return lead
				? { label, href, placement, lead }
				: { label, href, placement }
		},

		/** @spec openspec/specs/permissions/spec.md */
		canRemove() {
			return !this.removeLocked
		},

		/**
		 * Whether the widget's type is one every dashboard has once, the
		 * title (REQ-TTL-003): no Delete, Duplicate, embed or rules for it.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-title-widget-cannot-be-removed-duplicated-or-hidden-req-ttl-003
		 */
		isCompulsoryType() {
			return getWidgetTypeEntry(this.placement?.widgetId)?.compulsory === true
		},

		/**
		 * Whether the compulsory lock shows: in edit mode only, on a placement
		 * flagged compulsory (REQ-PERM-004).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/permissions/spec.md
		 */
		showCompulsoryIndicator() {
			return (
				Boolean(this.editMode) && Number(this.placement?.isCompulsory) === 1
			)
		},

		/**
		 * Placement style overrides forwarded to CnWidgetWrapper. Includes
		 * `headerStyle.{backgroundColor,textColor}`, which CnWidgetWrapper now
		 * applies to its header natively (no per-app CSS-var workaround needed).
		 *
		 * @spec openspec/specs/widgets/spec.md
		 * @return {object} the styleConfig blob.
		 */
		styleConfig() {
			// The backend (`WidgetPlacement::jsonSerialize()`) emits `{}` for an
			// empty styleConfig, so a plain `|| {}` fallback satisfies
			// CnWidgetWrapper's Object-typed prop.
			return this.placement.styleConfig || {}
		},
	},

	/**
	 * @spec openspec/specs/widgets/spec.md
	 */
	mounted() {
		// The people list scrolls inside its card: keep it keyboard-reachable.
		if (
			this.placement?.widgetId !== 'people'
			|| typeof ResizeObserver === 'undefined'
		) {
			return
		}
		const sync = () =>
			syncScrollRegions(
				this.$el,
				'.cn-people-widget__items',
				this.t('launchpad', 'People'),
			)
		this.scrollObserver = new ResizeObserver(sync)
		this.scrollObserver.observe(this.$el)
		this.$nextTick(sync)
	},

	beforeUnmount() {
		this.scrollObserver?.disconnect()
	},

	methods: {
		widgetDocsAnchor,
		/**
		 * The Actions menu's Refresh: the widget drops its cache and fetches
		 * again at once (REQ-PPL-012). The menu's default broadcast is not
		 * needed, the renderer is reached directly.
		 *
		 * @param {object} _payload The menu's `{ widgetId, title }`.
		 * @param {{ preventDefault: () => void }} [ev] The menu's synthetic event.
		 * @return {void}
		 * @spec openspec/specs/people-widget/spec.md
		 */
		onMenuRefresh(_payload, ev) {
			ev?.preventDefault?.()
			this.$refs.renderer?.refresh?.()
		},

		/**
		 * Keep the header note a widget reports (REQ-WDG-056), shown right of
		 * the title; '' clears it. Also the total it reports (REQ-WDG-059),
		 * drawn right after the title; a payload without one clears it.
		 *
		 * A `link` (`{ label, href }`) it reports is the card's foot link when
		 * the placement sets no `content.headerLink` (REQ-WDG-060); a payload
		 * without one clears it.
		 *
		 * @param {{note?: string, count?: number, link?: {label: string|object, href: string}}|null} header The widget's `header` payload.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-12-04-widget-header-note/specs/widgets/spec.md#requirement-req-wdg-056-a-widgets-header-note-shows-right-of-the-title
		 * @spec openspec/specs/widgets/spec.md#requirement-req-wdg-059-a-widgets-reported-total-shows-after-the-title
		 */
		onRendererHeader(header) {
			this.headNote = typeof header?.note === 'string' ? header.note : ''
			this.headCount = Number.isFinite(header?.count) ? header.count : null
			this.headAttention = header?.attention === true
			this.headLink =
				header?.link && typeof header.link === 'object' ? header.link : null
		},

		/**
		 * Keep the card-head state a renderer reports (REQ-IFRAME-005): the
		 * source line under the title and whether the "Outage" tag shows.
		 *
		 * @param {{subtitle?: string, outage?: boolean}|null} status The renderer's head status.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-embed-outage-state/specs/iframe-embed-widget/spec.md#requirement-the-outage-state-of-an-embedded-report-req-iframe-005
		 */
		onRendererStatus(status) {
			this.headStatus = {
				subtitle:
					typeof status?.subtitle === 'string' ? status.subtitle : '',

				outage: status?.outage === true,
			}
		},
	},
}
</script>

<style scoped>
/* --cn-widget-head-note-font-size: a placement's styleConfig can size the
   note to its board (kvk team strip: 14px); 13px otherwise. */
.launchpad-widget__head-note {
	color: var(--color-text-maxcontrast);
	font-size: var(--cn-widget-head-note-font-size, 13px);
	white-space: nowrap;
}

/* REQ-WDG-059: a reported total after the title. A chip by default; a
   placement's --cn-widget-count-* variables (styleConfig.cssVars, the same
   names nextcloud-vue's dashboard page reads) can draw it as plain text. */
.launchpad-widget__head-count {
	align-self: var(--cn-widget-count-align, center);
	padding: var(--cn-widget-count-padding, 1px 8px);
	border-radius: var(--cn-widget-count-radius, 10px);
	background: var(--cn-widget-count-background, var(--color-background-dark));
	color: var(--cn-widget-count-color, var(--color-main-text));
	font-size: var(--cn-widget-count-font-size, 13px);
	font-weight: var(--cn-widget-count-font-weight, 600);
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
}

.launchpad-widget__outage-tag {
	display: inline-flex;
	align-items: center;
	padding: 0 8px;
	border-radius: var(--border-radius-pill, 12px);
	border: 1px solid var(--color-element-error, var(--color-error));
	color: var(--color-error-text, var(--color-error));
	font-size: 0.75rem;
	font-weight: 600;
	line-height: 20px;
	white-space: nowrap;
}

.launchpad-widget {
	position: relative;
	height: 100%;
}

.launchpad-widget__wrapper {
	height: 100%;
}

/* first-paint-skeleton D7: a waiting card's frame is in work-field, as the
   server's shell draws it, so the hand-over keeps the frame; a loaded card's
   frame is in work-line. Without the design tokens the frames keep
   Nextcloud's border colours. A borderless card stays borderless. */
.launchpad-widget__wrapper[aria-busy='true']:not(.cn-widget-wrapper--borderless) {
	border-color: var(--sc-work-field, var(--color-border-dark));
}

.launchpad-widget__wrapper:not([aria-busy='true'], .cn-widget-wrapper--borderless) {
	border-color: var(--sc-work-line, var(--color-border));
}

/* A widget on the page ground: no background, its title and body start at
   the card's edge, so they line up with the page column. */
.launchpad-widget--ground .launchpad-widget__wrapper {
	background: transparent;
}

.launchpad-widget--ground:not(.launchpad-widget--editing)
	:deep(.cn-widget-wrapper__header) {
	padding-inline: 0;
}

/* The links widget keeps a 12px inset of its own inside the card; on the
   ground its cards start at the widget's edge, under the title. */
.launchpad-widget--ground :deep(.cn-links-widget) {
	padding: 0;
}

/* A placement can colour a bar-list row past its norm (default warning tone)
   through --cn-chart-bar-over-norm-fill and --cn-chart-bar-over-norm-value-color
   (styleConfig.cssVars passes only --cn-* names). Left unset, both fall back
   to the library's own colours, so nothing changes.
   @spec openspec/changes/archive/2026-12-04-chart-over-norm-colours/specs/widget-style-config/spec.md */
.launchpad-widget
	:deep(
		.cn-chart-widget__bar-row--over-norm.cn-chart-widget__bar-row--warning
			.cn-chart-widget__bar-fill
	) {
	background: var(
		--cn-chart-bar-over-norm-fill,
		var(--color-element-warning, var(--color-warning))
	);
}

.launchpad-widget
	:deep(
		.cn-chart-widget__bar-row--over-norm.cn-chart-widget__bar-row--warning
			.cn-chart-widget__bar-value
	) {
	color: var(
		--cn-chart-bar-over-norm-value-color,
		var(--color-warning-text, var(--color-warning))
	);
}

/* The drag grip sits at the top left of a widget in edit mode; the card's
   title moves right to make room for it (LpEdit). One look on cards, tiles
   and widgets with their own title: the icon on a small translucent plate
   with a blur behind it, so it shows on any tile colour (#3496). TileWidget's
   own grip uses the same plate. */
.launchpad-widget__grip {
	position: absolute;
	top: 18px;
	inset-inline-start: 14px;
	z-index: 10;
	display: flex;
	align-items: center;
	justify-content: center;
	width: 20px;
	height: 20px;
	border-radius: 4px;
	background: color-mix(in srgb, var(--color-main-background) 70%, transparent);
	backdrop-filter: blur(4px);
	color: var(--color-main-text);
	pointer-events: none;
}

.launchpad-widget--editing :deep(.cn-widget-wrapper__header) {
	padding-inline-start: 42px;
}

.launchpad-widget--editing:has(
		.tile-widget,
		.cn-app-tile-widget,
		.cn-dash-tile-widget
	)
	.launchpad-widget__grip {
	top: 6px;
	inset-inline-start: 6px;
}

/* An app tile is a square in the middle of its placement: the grip and the
   menu go to the square's own corners, not the placement's (#3496). */
.launchpad-widget--editing:has(.cn-app-tile-widget) {
	container-type: size;
	--lp-app-tile-inset-x: calc((100cqw - min(100cqw, 100cqh)) / 2);
	--lp-app-tile-inset-y: calc((100cqh - min(100cqw, 100cqh)) / 2);
}

.launchpad-widget--editing:has(.cn-app-tile-widget) .launchpad-widget__grip {
	top: calc(var(--lp-app-tile-inset-y) + 6px);
	inset-inline-start: calc(var(--lp-app-tile-inset-x) + 6px);
}

.launchpad-widget--editing:has(.cn-app-tile-widget) .launchpad-widget__cog {
	top: calc(var(--lp-app-tile-inset-y) + 8px);
	right: calc(var(--lp-app-tile-inset-x) + 8px);
}

/* A titled Menu is headed by the card (#3498): the menu's own heading would
   say it twice. A bar or mega menu keeps the title for screen readers only,
   as the menu drew it. The card lays out as a grid: the bar and its Actions
   button share the first row, which takes all spare height, and a footer
   keeps its own height below them. */
.launchpad-widget--menu-titled :deep(.cn-menu-widget__title--card) {
	display: none;
}

.launchpad-widget--menu-title-unseen :deep(.cn-widget-wrapper__header-left) {
	position: absolute;
	width: 1px;
	height: 1px;
	margin: -1px;
	padding: 0;
	overflow: hidden;
	clip-path: inset(50%);
	white-space: nowrap;
	border: 0;
}

.launchpad-widget--menu-title-unseen :deep(.cn-widget-wrapper) {
	display: grid;
	grid-template-columns: minmax(0, 1fr) auto;
	grid-template-rows: minmax(0, 1fr) auto auto;
}

/* Stronger than the board look's header padding in workspace.css. */
.launchpad-widget.launchpad-widget--menu-title-unseen
	:deep(.cn-widget-wrapper > .cn-widget-wrapper__header) {
	grid-area: 1 / 2;
	align-self: start;
	padding-block: 0;
	border-bottom: 0;
}

.launchpad-widget--menu-title-unseen :deep(.cn-widget-wrapper__content) {
	grid-area: 1 / 1;
	min-width: 0;
}

.launchpad-widget--menu-title-unseen :deep(.cn-widget-wrapper__link-footer) {
	grid-area: 2 / 1 / auto / -1;
}

.launchpad-widget--menu-title-unseen :deep(.cn-widget-wrapper__footer) {
	grid-area: 3 / 1 / auto / -1;
}

/* A Section heading draws its own title: it moves right of the grip (#3496). */
.launchpad-widget--editing :deep(.lp-section-heading) {
	padding-inline-start: 42px;
}

/* So does the label of a statistic tile without a card title (Statistic / KPI,
   Statistic card, Comparison / delta, Gauge): it starts where a card's title
   does (#3496). Only the top tile moves: the later tiles of a Figures grid and
   the children of a Container or Tabs widget (below its header in edit mode)
   are clear of the grip, and so is the number below. */
.launchpad-widget--editing:not(
		:has(.cn-widget-wrapper__header-left, .container-widget)
	)
	:deep(
		.cn-kpi-card--board.cn-kpi-card--stacked:not(.cn-kpi-card ~ .cn-kpi-card)
			.cn-kpi-card__title
	) {
	padding-inline-start: 24px;
}

/* REQ-PERM-004: the compulsory lock sits left of the menu in edit mode. */
.launchpad-widget__compulsory {
	position: absolute;
	top: 14px;
	right: 52px;
	z-index: 10;
	display: flex;
	align-items: center;
	justify-content: center;
	width: 24px;
	height: 24px;
	border-radius: 50%;
	background: var(--color-main-background);
	color: var(--color-text-maxcontrast);
}

/* REQ-TTL-003: the "Fixed" pill of the title widget (board LpTitleWidget). */
.launchpad-widget__fixed {
	position: absolute;
	inset-block-start: 10px;
	inset-inline-end: 52px;
	z-index: 10;
	display: inline-flex;
	align-items: center;
	gap: 4px;
	height: 24px;
	padding: 0 8px;
	border-radius: var(--border-radius-pill);
	background: var(--color-background-dark);
	color: var(--color-main-text);
	font-size: 12px;
	font-weight: 600;
}

/* The shared cog overlays the wrapper's top-right (the header's action area
   when a header is shown, otherwise over the content). */
.launchpad-widget__cog {
	position: absolute;
	top: 8px;
	right: 8px;
	z-index: 10;
}

/* REQ-WDG-050: in view mode the reader's menu (Hide for me) is drawn at rest,
   like the board conduction/WidgetChrome draws every widget's menu trigger
   (design-system#1571 section 1); it used to appear only on hover. */

/* The reader's menu sits over the header's right end, so the header keeps
   that end free for it (a head note or header link would slide under it). */
.launchpad-widget:has(> .launchpad-widget__cog--reader)
	:deep(.cn-widget-wrapper__header) {
	padding-inline-end: 44px;
}

/* REQ-PPL-008: the rows of a people grid keep their own height instead of
   stretching to fill a tall card. */
.launchpad-widget :deep(.cn-people-widget--grid .cn-people-widget__items) {
	align-content: start;
}

/* A people list that asks for hexagons (`content.avatarShape: 'hex'`, board
   conduction/LpToday "Team"): the initials sit in a pointy-top hexagon, the
   name and role read as plain text (no link underline) and the status is a
   chip. Colours come from the library's own variables, so a set restyles them. */
.launchpad-widget--people-hex :deep(.cn-people-widget__list-initials) {
	width: var(--cn-people-list-initials-size, 36px);
	height: calc(var(--cn-people-list-initials-size, 36px) * 1.1547);
	border-radius: 0;
	clip-path: polygon(50% 0, 100% 25%, 100% 75%, 50% 100%, 0 75%, 0 25%);
}

.launchpad-widget--people-hex :deep(.cn-people-widget__link),
.launchpad-widget--people-hex :deep(.cn-people-widget__name),
.launchpad-widget--people-hex :deep(.cn-people-widget__sub) {
	text-decoration: none;
}

.launchpad-widget--people-hex :deep(.cn-people-widget__status) {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	height: 24px;
	padding: 0 10px;
	border-radius: 999px;
	background: var(--cn-people-status-chip-bg, var(--color-primary-element-light));
	font-size: 12px;
	font-weight: 600;
	white-space: nowrap;
}
</style>
