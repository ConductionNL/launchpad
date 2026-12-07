<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- shared-page-editor-kit 2.1 (hydra): "Add widget" is the kit's one
	     add-widget window, CnWidgetPickerModal (board LpChooseWidget): the
	     dashboard over the title, the search, the kinds with their counts, the
	     cards in two columns under "Widgets from Launchpad", "App tiles" and
	     "From other Nextcloud apps", Cancel and Add widget at the foot. This
	     file only feeds it launchpad's cards and fills its slots: the
	     assistant line, the tile form, Add at… and "Can't find your app?". -->
	<CnWidgetPickerModal
		:open="open"
		class="widget-picker-modal widget-picker"
		:class="{ 'widget-picker-modal--tray': tray }"
		:pageName="dashboardName"
		:title="t('launchpad', 'Add widget')"
		:items="kitItems"
		:includeRegistry="false"
		:kinds="kitKinds"
		:sections="kitSections"
		:detail="tileForm"
		draggable
		:placeOnEnter="false"
		@select="place($event.card)"
		@enter="openAddAt($event.card)"
		@dragstart="(item, event) => onDragStart(item.card, event)"
		@dragend="onDragEnd"
		@search="searchQuery = $event"
		@close="$emit('close')">
		<template #before>
			<!-- REQ-WDG-045: the assistant line, only when the server has a
			     text-to-text assistant; its proposal is one of the cards. -->
			<form
				v-if="assistantReady"
				class="widget-picker__assistant"
				data-testid="widget-picker-assistant"
				:aria-label="t('launchpad', 'Describe what you need')"
				@submit.prevent="askAssistant">
				<div class="widget-picker__assistant-ask">
					<NcTextField
						v-model="assistantNeed"
						:label="t('launchpad', 'Describe what you need')"
						data-testid="widget-picker-assistant-need" />
					<NcButton
						type="submit"
						data-testid="widget-picker-assistant-ask"
						:disabled="assistantBusy || assistantNeed.trim() === ''">
						{{ t('launchpad', 'Ask') }}
					</NcButton>
				</div>
				<div
					v-if="assistantProposal"
					class="widget-picker__assistant-proposal"
					data-testid="widget-picker-assistant-proposal"
					role="status">
					<p class="widget-picker__assistant-text">
						<strong>{{ assistantProposal.card.title }}</strong>
						<span v-if="assistantProposal.reason">&#32;{{ assistantProposal.reason }}</span>
					</p>
					<NcButton
						variant="primary"
						data-testid="widget-picker-assistant-place"
						@click="placeProposal">
						{{ t('launchpad', 'Place it like this') }}
					</NcButton>
				</div>
				<p
					v-else-if="assistantMessage"
					class="widget-picker__assistant-text"
					data-testid="widget-picker-assistant-message"
					role="status">
					{{ assistantMessage }}
				</p>
			</form>

		</template>
		<template #detail>
			<div v-if="tileForm" class="widget-picker__tile-form" data-testid="widget-picker-tile-form">
				<p class="widget-picker__crumbs">
					<NcButton
						variant="tertiary"
						data-testid="widget-picker-tile-back"
						@click="tileForm = false">
						{{ t('launchpad', 'Tiles and links') }}
					</NcButton>
					<span aria-hidden="true">/</span>
					<strong>{{ t('launchpad', 'App or link tile') }}</strong>
					<span class="widget-picker__crumbs-line">{{ t('launchpad', 'One tile of one cell, moved on its own and grouped in a Container or Tabs.') }}</span>
				</p>
				<TileEditor
					embedded
					:open="true"
					:tile="null"
					:preselectedApp="tileFormApp"
					:dashboardName="dashboardName"
					:catalogueApps="catalogueApps"
					:discoveredApps="discoveredApps"
					:foundServices="foundServices"
					:officeTiles="officeTiles"
					:placements="placements"
					:requestAppFn="requestAppFn"
					@close="tileForm = false"
					@save="$emit('tileSave', $event)"
					@addApps="$emit('addApps', $event)"
					@importBookmarks="$emit('importBookmarks', $event)" />
			</div>
		</template>
		<template #over-cards>
			<!-- REQ-WDG-052: Add at… for the card Enter was pressed on, a
			     WAI-ARIA menu whose labels carry the computed spots. -->
			<!-- Board LpDragWidget: the menu opens over the cards, and stays
			     in view while the list scrolls. -->
			<div v-if="addAtMenu" class="widget-picker__add-at-anchor">
			<div
				ref="addAtMenu"
				class="widget-picker__add-at"
				role="menu"
				:aria-label="addAtMenu.heading"
				data-testid="widget-picker-add-at"
				@keydown="onAddAtKey">
				<p class="widget-picker__add-at-heading" aria-hidden="true">
					{{ addAtMenu.heading }}
				</p>
				<button
					v-for="(choice, index) in addAtMenu.choices"
					:key="choice.id"
					type="button"
					role="menuitem"
					class="widget-picker__add-at-item"
					:class="{ 'widget-picker__add-at-item--current': index === 0 }"
					:aria-current="index === 0 ? 'true' : undefined"
					:aria-haspopup="choice.id === 'choose' ? 'dialog' : undefined"
					:data-testid="`widget-picker-add-at-${choice.id}`"
					@click="chooseAddAt(choice)">
					<Check v-if="index === 0" :size="18" class="widget-picker__add-at-check" />
					{{ choice.label }}
				</button>
				<p class="widget-picker__add-at-hint" aria-hidden="true">
					{{ t('launchpad', 'Arrow keys choose, Enter places, Esc goes back to the card.') }}
				</p>
			</div>
			</div>
		</template>
		<template #card-preview="{ item }">
			<WidgetMiniature
				class="widget-picker__miniature"
				:type="item.card.miniature && item.card.miniature.type || ''"
				:entry="item.card.miniature && item.card.miniature.type ? entryOf(item.card.miniature.type) : null"
				:content="item.card.miniature && item.card.miniature.content || null"
				:ncWidget="item.card.miniature && item.card.miniature.ncWidget || null">
				<template #icon>
					<component :is="typeIcon(item.card)" :size="32" />
				</template>
			</WidgetMiniature>
		</template>
		<template #card-icon="{ item }">
			<span
				v-if="item.card.icon.kind === 'tile' || item.card.icon.kind === 'own'"
				class="widget-picker__widget-icon widget-picker__tile-swatch"
				:class="{ 'widget-picker__tile-swatch--own': item.card.icon.kind === 'own' }"
				:style="item.card.icon.kind === 'tile' ? { '--widget-picker-tile-colour': tileColour(item.card.icon.appId) } : {}"
				aria-hidden="true">
				<Plus v-if="item.card.icon.kind === 'own'" :size="18" />
				<img
					v-else-if="item.card.icon.url"
					:src="item.card.icon.url"
					alt=""
					class="widget-picker__tile-image">
				<span
					v-else-if="item.card.icon.className"
					:class="item.card.icon.className"
					class="widget-picker__tile-image" />
				<span
					v-else-if="item.card.icon.mask"
					class="widget-picker__tile-glyph"
					:style="{ '--widget-picker-tile-icon': `url(&quot;${item.card.icon.mask}&quot;)` }" />
			</span>
			<img
				v-else-if="item.card.icon.url"
				:src="item.card.icon.url"
				alt=""
				class="widget-picker__widget-icon">
			<span
				v-else-if="item.card.icon.className"
				:class="item.card.icon.className"
				class="widget-picker__widget-icon"
				aria-hidden="true" />
			<component
				:is="typeIcon(item.card)"
				v-else
				:size="18"
				class="widget-picker__widget-icon widget-picker__widget-icon--type" />
		</template>
		<template #after-cards>
			<section
				v-if="requestAppFn"
				class="widget-picker__section widget-picker__section--request"
				data-testid="widget-picker-request">
				<NcButton
					v-if="!requestFormOpen"
					variant="tertiary"
					@click="openRequestForm">
					{{ t('launchpad', 'Can\'t find your app?') }}
				</NcButton>
				<form
					v-else
					class="widget-picker__request"
					:aria-label="t('launchpad', 'Ask IT for an app')"
					@submit.prevent="submitRequest">
					<h4 class="widget-picker__request-title">
						{{ t('launchpad', 'Ask IT for an app') }}
					</h4>
					<NcTextField
						v-model="requestAppName"
						:label="t('launchpad', 'App name')"
						:required="true" />
					<NcTextField
						v-model="requestPurpose"
						:label="t('launchpad', 'What do you need it for?')" />
					<p
						v-if="requestMessage"
						class="widget-picker__request-message"
						:class="{ 'widget-picker__request-message--error': requestFailed }"
						role="status">
						{{ requestMessage }}
					</p>
					<div class="widget-picker__request-actions">
						<NcButton
							variant="primary"
							type="submit"
							:disabled="requestBusy || requestAppName.trim() === ''">
							{{ t('launchpad', 'Send request') }}
						</NcButton>
						<NcButton variant="tertiary" @click="closeRequestForm">
							{{ t('launchpad', 'Cancel') }}
						</NcButton>
					</div>
				</form>
			</section>
		</template>
	</CnWidgetPickerModal>
	<!-- REQ-WDG-051, board LpDragWidget: while a card is dragged (or placed
	     by keyboard) the window steps aside into a slim tray at the bottom. -->
	<Teleport v-if="open && tray" to="body">
		<section
			class="widget-picker-tray"
			data-testid="widget-picker-tray"
			:aria-label="t('launchpad', 'Add widget, collapsed while dragging')">
			<div class="widget-picker-tray__head">
				<p v-if="dashboardName" class="widget-picker-tray__kicker">
					{{ dashboardName }}
				</p>
				<h2 class="widget-picker-tray__title">
					{{ t('launchpad', 'Add widget') }}
				</h2>
				<p class="widget-picker-tray__hint">
					{{ t('launchpad', 'Drag a card onto the dashboard. The window comes back when you drop or press Esc.') }}
				</p>
			</div>
			<ul class="widget-picker-tray__cards" :aria-label="traySectionLabel">
				<li
					v-for="card in trayCards"
					:key="card.key"
					class="widget-picker-tray__card"
					:class="{ 'widget-picker-tray__card--slot': card.key === dragKey }"
					:aria-label="card.key === dragKey ? t('launchpad', '{widget}, being dragged', { widget: card.title }) : undefined"
					:data-testid="card.key === dragKey ? 'widget-picker-tray-slot' : undefined">
					<template v-if="card.key === dragKey">
						{{ t('launchpad', '{widget} is on the dashboard', { widget: card.title }) }}
					</template>
					<template v-else>
						<span class="widget-picker-tray__card-title">
							<component :is="typeIcon(card)" :size="14" class="widget-picker-tray__card-icon" />
							<span class="widget-picker-tray__card-name">{{ card.title }}</span>
						</span>
						<span class="widget-picker-tray__card-line">{{ card.line }}</span>
					</template>
				</li>
			</ul>
			<div class="widget-picker-tray__actions">
				<NcButton
					v-if="dragCard"
					variant="secondary"
					aria-haspopup="menu"
					data-testid="widget-picker-tray-add-at"
					@click="$emit('trayOpen'); openAddAt(dragCard)">
					<template #icon>
						<KeyboardOutline :size="16" />
					</template>
					<span class="widget-picker-tray__add-at-label">
						{{ t('launchpad', 'Add at…') }}
						<ChevronDown :size="18" />
					</span>
				</NcButton>
				<NcButton variant="secondary" data-testid="widget-picker-tray-open" @click="$emit('trayOpen')">
					{{ t('launchpad', 'Open window') }}
				</NcButton>
				<NcButton
					variant="tertiary"
					:aria-label="t('launchpad', 'Close')"
					:title="t('launchpad', 'Close')"
					data-testid="widget-picker-tray-close"
					@click="$emit('close')">
					<template #icon>
						<Close :size="20" />
					</template>
				</NcButton>
			</div>
		</section>
	</Teleport>
</template>

<script>
import { appTileColourValue, CnWidgetPickerModal } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import { NcButton, NcTextField } from '@nextcloud/vue'
import { defineAsyncComponent } from 'vue'
import Check from 'vue-material-design-icons/Check.vue'
import ChevronDown from 'vue-material-design-icons/ChevronDown.vue'
import Close from 'vue-material-design-icons/Close.vue'
import KeyboardOutline from 'vue-material-design-icons/KeyboardOutline.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import ViewDashboardOutline from 'vue-material-design-icons/ViewDashboardOutline.vue'
import WidgetMiniature from '../components/WidgetMiniature.vue'
import { FLAG_PROP, LIST_PROP, TEXT_PROP } from '../constants/propDefinitions.js'
import { getWidgetTypeEntry } from '../constants/widgetRegistry.js'
import { assistantAvailable, proposeWidget } from '../services/widgetAssistant.js'
import { addAtChoices, cardSize, placeableCard } from '../utils/addAtChoices.js'
import { assistantOnlyCards, filterCards, kindLabel, KINDS, pickerCards, sectionHint, sectionLabel, SECTIONS } from '../utils/widgetPickerCards.js'
import { resolveWidgetTitle } from '../utils/widgetTitle.js'
import { pickerIconFor } from './widgetPickerIcons.js'

/** The add events after which the window closes itself (a Launchpad type opens its form instead). */
const CLOSING_EVENTS = ['add', 'addApp', 'addCatalogueApp']

/**
 * WidgetPickerModal — launchpad's configuration of the kit's one add-widget
 * window, CnWidgetPickerModal (hydra shared-page-editor-kit 2.1, board
 * LpChooseWidget). It hands the kit launchpad's cards, kinds and sections and
 * fills its slots with what only launchpad has: the assistant line, the App or
 * link tile form, Add at… and "Can't find your app?"; the tray while a card is
 * dragged stays here. Each card still places through the event it always did
 * (`add`, `addCustom`, `addApp`, `addCatalogueApp`), now when Add widget is
 * pressed.
 *
 * @spec openspec/specs/widgets/spec.md
 * @spec openspec/specs/widgets/spec.md#requirement-widget-picker-req-wdg-010
 */
export default {
	name: 'WidgetPickerModal',

	components: {
		CnWidgetPickerModal,
		NcButton,
		NcTextField,
		Plus,
		Check,
		ChevronDown,
		Close,
		KeyboardOutline,
		ViewDashboardOutline,
		WidgetMiniature,
		TileEditor: defineAsyncComponent(() => import('./TileEditor.vue')),
	},

	props: {
		open: FLAG_PROP,

		widgets: {
			type: Array,
			required: true,
		},

		placedWidgetIds: LIST_PROP,

		/**
		 * The apps this server runs for the user (`GET /api/tiles/discover`):
		 * `[{ appId, name, href, icon }]`.
		 */
		discoveredApps: LIST_PROP,

		/** The discovered app ids already on the dashboard. */
		placedAppIds: LIST_PROP,

		/**
		 * The widget types Launchpad builds itself (text, image, news and
		 * more): `[{ type, title }]`. Picking one opens its form on that type.
		 */
		customTypes: LIST_PROP,

		/**
		 * The app catalogue entries the user's groups may see
		 * (`GET /api/catalogue`): `[{ uuid, name, description, icon, iconType, linkType, linkValue }]`.
		 */
		catalogueApps: LIST_PROP,

		/**
		 * The services found on the server, the office tiles and the
		 * dashboard's placements, for the App or link tile's form
		 * (REQ-WDG-040, app-link-tile-widget REQ-APPTILE-004).
		 */
		foundServices: LIST_PROP,

		officeTiles: LIST_PROP,

		placements: LIST_PROP,

		/** The dashboard the widget goes on, shown over the title. */
		dashboardName: TEXT_PROP,

		/**
		 * The widget ids the viewer's role may add (initial state
		 * `allowedWidgets`, REQ-RFP-010); `null` for no restriction.
		 */
		allowedWidgets: {
			type: Array,
			default: null,
		},

		/**
		 * Sends a request for a missing app: `({ appName, purpose }) => Promise`.
		 * Without it the "Can't find your app?" form is not offered.
		 */
		requestAppFn: {
			type: Function,
			default: null,
		},

		/** The dashboard's column count, for where a widget lands (REQ-WDG-051). */
		columns: {
			type: Number,
			default: 12,
		},

		/** REQ-WDG-051: the window has stepped aside into the tray (board LpDragWidget). */
		tray: FLAG_PROP,
	},

	emits: ['close', 'add', 'addApp', 'addCatalogueApp', 'addCustom', 'tileForm', 'tileSave', 'addApps', 'importBookmarks', 'spot', 'dragCard', 'dragEnd', 'chooseSpot', 'trayOpen'],

	data() {
		return {
			// The kit's search text, for the request form and the tray.
			searchQuery: '',
			requestFormOpen: false,
			requestAppName: '',
			requestPurpose: '',
			requestBusy: false,
			requestMessage: '',
			requestFailed: false,
			assistantReady: false,
			assistantNeed: '',
			assistantBusy: false,
			assistantProposal: null,
			assistantMessage: '',
			// REQ-WDG-040: the App or link tile's form is shown in this dialog.
			tileForm: false,
			// REQ-WDG-045: the catalogue app the assistant proposed, ticked in the tile form.
			tileFormApp: null,
			// REQ-WDG-052: the card whose Add at… menu is open.
			addAtCard: null,
			// REQ-WDG-051: the card being dragged onto the grid.
			dragCard: null,
		}
	},

	computed: {
		/**
		 * @return {string} The key of the card being dragged, or ''.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		dragKey() {
			return this.dragCard ? this.dragCard.key : ''
		},

		/**
		 * The tray's one row of cards: the ones in view, the dragged one's
		 * place drawn as its slot (board LpDragWidget).
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		trayCards() {
			const all = this.visibleSections.flatMap((section) => section.cards)
			const at = Math.max(0, all.findIndex((card) => card.key === this.dragKey))
			const from = Math.max(0, Math.min(at - 1, all.length - 8))
			return all.slice(from, from + 8)
		},

		/**
		 * The name of the tray's row: the section the dragged card is in
		 * (board LpDragWidget, "Widgets from other Nextcloud apps").
		 *
		 * @return {string}
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		traySectionLabel() {
			const section = this.visibleSections.find((candidate) => candidate.cards.some((card) => card.key === this.dragKey))
			return section ? section.label : t('launchpad', 'Add widget')
		},

		/**
		 * The open Add at… menu, or null.
		 *
		 * @return {object|null}
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
		 */
		addAtMenu() {
			if (!this.addAtCard) {
				return null
			}
			return addAtChoices({
				title: this.addAtCard.title,
				size: cardSize(this.addAtCard, this.columns),
				placements: this.placements,
				columns: this.columns,
				titleOf: (placement) => resolveWidgetTitle(placement, this.widgets),
			})
		},

		/**
		 * Every card the picker offers.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/widgets/spec.md
		 */
		cards() {
			return pickerCards({
				customTypes: this.customTypes,
				catalogueApps: this.catalogueApps,
				discoveredApps: this.discoveredApps,
				widgets: this.widgets,
				allowedWidgets: this.allowedWidgets,
				placedWidgetIds: this.placedWidgetIds,
				placedAppIds: this.placedAppIds,
			}, t)
		},

		/**
		 * The cards as the kit's catalog items; each keeps its card for placing.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
		 */
		kitItems() {
			return this.cards.map((card) => ({
				type: card.key,
				name: card.title,
				description: card.line,
				category: card.kind,
				section: card.section,
				testid: card.testid,
				disabled: card.disabled === true,
				disabledReason: card.disabled ? t('launchpad', 'Not allowed for your role') : '',
				badge: card.badge || (!card.disabled && card.legacy ? t('launchpad', 'Older widget type') : ''),
				card,
			}))
		},

		/**
		 * The kinds in the column, after the kit's own All.
		 *
		 * @return {Array<{id: string, label: string}>}
		 * @spec openspec/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
		 */
		kitKinds() {
			return KINDS.filter((kind) => kind !== 'all').map((id) => ({ id, label: kindLabel(id, t) }))
		},

		/**
		 * The headings over the cards, in board order.
		 *
		 * @return {Array<{id: string, label: string, hint: string}>}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
		 */
		kitSections() {
			return SECTIONS.map((id) => ({ id, label: sectionLabel(id, t), hint: sectionHint(id, t) }))
		},

		/**
		 * What the assistant may propose: every card the picker offers and the
		 * reader's catalogue apps as one-cell app tiles (REQ-WDG-045).
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
		 */
		assistantCards() {
			return [...this.cards, ...assistantOnlyCards({
				catalogueApps: this.catalogueApps,
				allowedWidgets: this.allowedWidgets,
			}, t)]
		},

		/**
		 * The sections with a card matching the search, in board order, for the tray.
		 *
		 * @return {Array<{id: string, label: string, cards: Array<object>}>}
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		visibleSections() {
			const shown = filterCards(this.cards, 'all', this.searchQuery)
			return SECTIONS
				.map((id) => ({ id, label: sectionLabel(id, t), cards: shown.filter((card) => card.section === id) }))
				.filter((section) => section.cards.length > 0)
		},
	},

	watch: {
		open: {
			immediate: true,
			/**
			 * On open, show the assistant line when the server can answer.
			 * On close, clear the search, the kind, the choice and the
			 * assistant line, so the next open starts from every widget.
			 *
			 * @param {boolean} isOpen Whether the picker is now open.
			 * @spec openspec/specs/widgets/spec.md
			 * @spec openspec/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
			 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
			 */
			handler(isOpen) {
				if (isOpen) {
					this.checkAssistant()
					return
				}
				this.searchQuery = ''
				this.tileForm = false
				this.closeRequestForm()
				this.clearAssistant()
			},
		},
	},

	methods: {
		/**
		 * The icon a widget card draws: the widget type's own icon from the
		 * registry (board LpChooseWidget), else the generic widget icon.
		 *
		 * @param {object} card A picker card.
		 * @return {object} The icon component.
		 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
		 */
		typeIcon(card) {
			return pickerIconFor(card && card.icon && card.icon.name) || ViewDashboardOutline
		},

		/**
		 * The registry entry a card's miniature draws.
		 *
		 * @param {string} type The widget type.
		 * @return {object|null}
		 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-a-widgets-miniature-is-the-widget-itself-scaled-down-req-wdg-048
		 */
		entryOf(type) {
			return getWidgetTypeEntry(type)
		},

		t,

		/**
		 * The colour an app's tile gets when placed, for its card.
		 *
		 * @param {string} appId The app id.
		 * @return {string} A CSS colour value.
		 * @spec openspec/changes/app-tile-widget/specs/app-tile-widget/spec.md#requirement-the-add-flow-offers-every-app-as-its-own-tile-req-apptile-001
		 */
		tileColour(appId) {
			return appTileColourValue('', appId)
		},

		/**
		 * @param {object} card A card.
		 * @return {boolean} Whether it can be dragged or placed with Add at….
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		canPlaceAt(card) {
			return placeableCard(card)
		},

		/**
		 * Start dragging a card onto the grid: the host collapses the window
		 * into the tray and shows the drop outline at the card's size.
		 *
		 * @param {object} card The card.
		 * @param {DragEvent} event The drag start.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		onDragStart(card, event) {
			if (!placeableCard(card)) {
				event.preventDefault()
				return
			}
			if (event.dataTransfer) {
				event.dataTransfer.effectAllowed = 'copy'
				event.dataTransfer.setData('text/plain', card.title)
			}
			this.addAtCard = null
			this.dragCard = card
			this.$emit('dragCard', { card, title: card.title, size: cardSize(card, this.columns) })
		},

		/**
		 * The drag ended, dropped or not; the host brings the window back.
		 *
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		onDragEnd() {
			this.$emit('dragEnd')
		},

		/**
		 * Place a card at a spot: the host takes the spot for the add that
		 * follows (REQ-WDG-051 drop, REQ-WDG-052 Add at…).
		 *
		 * After a drop the window comes back (REQ-WDG-051) instead of closing
		 * as it does after Add widget; a type with a set-up form opens it.
		 *
		 * @param {object} card The card.
		 * @param {{x: number, y: number, w: number, h: number, makeRoom: (boolean|string)}} spot Where it goes.
		 * @param {boolean} [keepOpen] Keep the window open after placing (a drop).
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		placeAt(card, spot, keepOpen = false) {
			this.dragCard = null
			if (!placeableCard(card)) {
				return
			}
			this.$emit('spot', spot)
			this.place(card, keepOpen)
		},

		/**
		 * Enter on a card opens its Add at… menu, focused on the first choice;
		 * a card that cannot be placed that way stays chosen (the kit chose it).
		 *
		 * @param {object} card The card.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
		 */
		openAddAt(card) {
			if (!placeableCard(card)) {
				return
			}
			this.addAtCard = card
			this.$nextTick(() => this.$refs.addAtMenu?.querySelector('[role="menuitem"]')?.focus())
		},

		/**
		 * A choice in the Add at… menu: a spot places the widget there; Choose
		 * column and row hands the outline to the host's keyboard mode.
		 *
		 * @param {{id: string, spot: object}} choice The choice.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
		 */
		chooseAddAt(choice) {
			const card = this.addAtCard
			this.addAtCard = null
			if (!card) {
				return
			}
			if (choice.id === 'choose') {
				this.dragCard = card
				this.$emit('chooseSpot', { card, title: card.title, size: cardSize(card, this.columns), start: choice.spot })
				return
			}
			this.placeAt(card, choice.spot)
		},

		/**
		 * The menu's keys: up and down move between the choices, Escape goes
		 * back to the card without closing the window.
		 *
		 * @param {KeyboardEvent} event The key.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
		 */
		onAddAtKey(event) {
			const items = [...(this.$refs.addAtMenu?.querySelectorAll('[role="menuitem"]') ?? [])]
			const at = items.indexOf(document.activeElement)
			if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
				event.preventDefault()
				const next = (at + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length
				items[next]?.focus()
				return
			}
			if (event.key === 'Escape') {
				event.preventDefault()
				event.stopPropagation()
				const card = this.addAtCard
				this.addAtCard = null
				this.$nextTick(() => document.querySelector(`[data-testid="${card?.testid}"]`)?.focus())
			}
		},

		/**
		 * Place a card through its own event. The picker closes after a
		 * Nextcloud widget or an app tile; for a Launchpad type the host opens
		 * the form or closes it itself.
		 *
		 * @param {object|null} card The card.
		 * @param {boolean} [keepOpen] Keep the window open (after a drop, REQ-WDG-051).
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
		 * @spec openspec/specs/app-tile-widget/spec.md#requirement-the-tile-form-starts-with-app-or-link-req-apptile-004
		 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
		 */
		place(card, keepOpen = false) {
			if (!card || card.disabled) {
				return
			}
			const { event, arg } = card.action
			// REQ-WDG-040: the App or link tile opens its form inside this dialog;
			// REQ-WDG-045: an app the assistant proposed opens it with that app ticked.
			if ((event === 'addCustom' && arg === 'tile') || event === 'tileForm') {
				this.tileFormApp = event === 'tileForm' ? arg : null
				this.tileForm = true
				this.$emit('tileForm')
				return
			}
			if (arg === undefined) {
				this.$emit(event)
			} else {
				this.$emit(event, arg)
			}
			if (!keepOpen && CLOSING_EVENTS.includes(event)) {
				this.$emit('close')
			}
		},

		/**
		 * Show the assistant line when the server can answer.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
		 */
		async checkAssistant() {
			this.assistantReady = await assistantAvailable()
		},

		/**
		 * Forget the need, the proposal and the message.
		 *
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
		 */
		clearAssistant() {
			this.assistantNeed = ''
			this.assistantBusy = false
			this.assistantProposal = null
			this.assistantMessage = ''
		},

		/**
		 * Ask the assistant which of the offered cards fits the need.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
		 */
		async askAssistant() {
			const need = this.assistantNeed.trim()
			if (need === '' || this.assistantBusy) {
				return
			}
			this.assistantBusy = true
			this.assistantProposal = null
			this.assistantMessage = ''
			const outcome = await proposeWidget(need, this.assistantCards)
			this.assistantBusy = false
			if (outcome.status === 'proposed') {
				this.assistantProposal = { card: outcome.card, reason: outcome.reason }
				return
			}
			this.assistantMessage = outcome.status === 'none'
				? t('launchpad', 'No widget fits; choose one below')
				: t('launchpad', 'The assistant could not answer; choose a widget below')
		},

		/**
		 * Place the proposed card as Add widget does.
		 *
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
		 */
		placeProposal() {
			const card = this.assistantProposal?.card ?? null
			this.assistantProposal = null
			this.place(card)
		},

		/**
		 * Open the request form, starting from what the user searched for.
		 *
		 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/specs/app-catalogue/spec.md#requirement-users-can-ask-for-a-missing-app-req-acat-003
		 */
		openRequestForm() {
			this.requestFormOpen = true
			this.requestAppName = this.searchQuery.trim()
			this.requestPurpose = ''
			this.requestMessage = ''
			this.requestFailed = false
		},

		/**
		 * Close the request form and forget what was typed.
		 *
		 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/specs/app-catalogue/spec.md#requirement-users-can-ask-for-a-missing-app-req-acat-003
		 */
		closeRequestForm() {
			this.requestFormOpen = false
			this.requestAppName = ''
			this.requestPurpose = ''
			this.requestMessage = ''
			this.requestFailed = false
		},

		/**
		 * Send the request and say how it went: sent, refused because the
		 * user has too many open requests, or not sent.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/specs/app-catalogue/spec.md#requirement-users-can-ask-for-a-missing-app-req-acat-003
		 */
		async submitRequest() {
			const appName = this.requestAppName.trim()
			if (appName === '' || this.requestBusy) {
				return
			}
			this.requestBusy = true
			this.requestMessage = ''
			try {
				await this.requestAppFn({ appName, purpose: this.requestPurpose.trim() })
				this.requestFailed = false
				this.requestMessage = t('launchpad', 'Your request was sent to IT')
				this.requestAppName = ''
				this.requestPurpose = ''
			} catch (error) {
				this.requestFailed = true
				this.requestMessage = error?.response?.data?.code === 'request_limit'
					? t('launchpad', 'You have 10 open requests. Wait for an answer first.')
					: t('launchpad', 'Your request could not be sent. Try again later.')
			} finally {
				this.requestBusy = false
			}
		},
	},
}
</script>

<style scoped>
/* REQ-WDG-051, board LpDragWidget: while a card is dragged the window
   steps aside; the page under it takes the drop. */
.widget-picker-modal--tray {
	background: transparent !important;
	pointer-events: none;
}

.widget-picker-modal--tray :deep(.modal-wrapper) {
	visibility: hidden;
}

.widget-picker-tray {
	position: fixed;
	z-index: 10002;
	inset-inline: 0;
	inset-block-end: 0;
	box-sizing: border-box;
	display: flex;
	align-items: center;
	gap: 20px;
	padding: 14px 28px 16px;
	border-top: 1px solid var(--color-border);
	background: var(--color-main-background);
	box-shadow: 0 -12px 32px rgba(0, 0, 0, 0.18);
}

.widget-picker-tray__head {
	display: flex;
	flex: none;
	flex-direction: column;
	gap: 4px;
	width: 220px;
}

.widget-picker-tray__kicker {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
	font-weight: 600;
}

.widget-picker-tray__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
	line-height: 1.45;
}

.widget-picker-tray__title {
	margin: 0;
	font-size: 17px;
	font-weight: 700;
}

/* The row of cards fades out at its end, as on the board. */
.widget-picker-tray__cards {
	display: flex;
	flex: 1 1 auto;
	gap: 10px;
	min-width: 0;
	margin: 0;
	padding: 0;
	overflow: hidden;
	list-style: none;
	mask-image: linear-gradient(to right, #000 92%, transparent);
}

.widget-picker-tray__card {
	box-sizing: border-box;
	display: flex;
	flex: none;
	flex-direction: column;
	gap: 4px;
	width: 168px;
	height: 84px;
	padding: 8px 10px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 10px);
	background: var(--color-main-background);
}

.widget-picker-tray__card-title {
	display: flex;
	align-items: center;
	gap: 6px;
	min-width: 0;
	font-size: 12px;
	font-weight: 700;
}

.widget-picker-tray__card-icon {
	flex: none;
	color: var(--color-primary-element);
}

.widget-picker-tray__card-name,
.widget-picker-tray__card-line {
	min-width: 0;
	overflow: hidden;
	white-space: nowrap;
	text-overflow: ellipsis;
}

.widget-picker-tray__card-line {
	display: -webkit-box;
	color: var(--color-text-maxcontrast);
	font-size: 11px;
	line-height: 1.3;
	white-space: normal;
	-webkit-line-clamp: 3;
	-webkit-box-orient: vertical;
}

.widget-picker-tray__card--slot {
	align-items: center;
	justify-content: center;
	padding: 8px;
	border: 2px dashed var(--color-primary-element);
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 12px;
	font-weight: 600;
	text-align: center;
}

.widget-picker-tray__actions {
	display: flex;
	flex: none;
	align-items: center;
	gap: 10px;
}

.widget-picker-tray__add-at-label {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	white-space: nowrap;
}

/* REQ-WDG-052, board LpDragWidget: the Add at… menu, a compact menu with
   the chosen spot ticked and the keyboard hint under the choices. */
.widget-picker__add-at-anchor {
	position: sticky;
	z-index: 3;
	inset-block-start: 0;
	height: 0;
}

.widget-picker__add-at {
	position: absolute;
	inset-block-start: 0;
	inset-inline-end: 0;
	box-sizing: border-box;
	display: flex;
	flex-direction: column;
	width: min(360px, 100%);
	margin: 0;
	padding: 6px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 10px);
	background: var(--color-main-background);
	box-shadow: 0 12px 32px rgba(0, 0, 0, 0.18);
}

.widget-picker__add-at-heading {
	margin: 0;
	padding: 8px 10px 6px;
	color: var(--color-text-maxcontrast);
	font-size: 12px;
	font-weight: 600;
}

.widget-picker__add-at-item {
	display: flex;
	align-items: center;
	gap: 10px;
	min-height: 38px;
	padding: 0 10px;
	border: 0;
	border-radius: var(--border-radius-element, 6px);
	background: none;
	color: var(--color-main-text);
	font-size: 14px;
	text-align: start;
	cursor: pointer;
}

.widget-picker__add-at-item:hover,
.widget-picker__add-at-item:focus-visible {
	background: var(--color-background-hover);
}

.widget-picker__add-at-item--current,
.widget-picker__add-at-item--current:hover,
.widget-picker__add-at-item--current:focus-visible {
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-weight: 600;
}

.widget-picker__add-at-check {
	flex: none;
}

.widget-picker__add-at-hint {
	margin: 4px 0 0;
	padding: 8px 10px 6px;
	border-top: 1px solid var(--color-border);
	color: var(--color-text-maxcontrast);
	font-size: 12px;
	line-height: 1.45;
}

/* REQ-WDG-040: the dialog is 1120 px wide (narrower on a small screen), room
   for the miniatures (REQ-WDG-048), and as tall as the viewport allows. Only
   the body scrolls: the search above it and the actions below stay in view. */
/* The shell's browse width is the board's 1120px; the frame stays inside the
   viewport, and its body is a column so the cards scroll inside the picker
   while the search, the kinds and the footer stay put. */
.widget-picker-modal :deep(.modal-container) {
	max-height: calc(100vh - 32px);
}


.widget-picker__assistant {
	flex-shrink: 0;
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 12px;
	border-radius: var(--border-radius-large);
	background: var(--color-primary-element-light);
}

.widget-picker__assistant-ask,
.widget-picker__assistant-proposal {
	display: flex;
	align-items: flex-end;
	gap: 8px;
}

.widget-picker__assistant-proposal {
	align-items: center;
	justify-content: space-between;
}

.widget-picker__assistant-text {
	margin: 0;
}

.widget-picker__widget-icon {
	width: 32px;
	height: 32px;
	flex-shrink: 0;
}

/* Board LpChooseWidget: the widget's icon at 18px in a tinted 32px square. */
.widget-picker__widget-icon--type {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	border-radius: 8px;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.widget-picker__tile-swatch {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	border-radius: var(--border-radius, 8px);
	background-color: var(--widget-picker-tile-colour);
	color: #fff;
}

.widget-picker__tile-swatch--own {
	border: 2px dashed var(--color-border-dark);
	background-color: transparent;
	color: var(--color-main-text);
}

.widget-picker__tile-image {
	width: 55%;
	height: 55%;
	object-fit: contain;
	filter: brightness(0) invert(1);
}

.widget-picker__tile-glyph {
	width: 55%;
	height: 55%;
	background-color: currentColor;
	mask: var(--widget-picker-tile-icon) center / contain no-repeat;
	-webkit-mask: var(--widget-picker-tile-icon) center / contain no-repeat;
}

.widget-picker__section--request {
	align-items: flex-start;
}

.widget-picker__request {
	display: flex;
	flex-direction: column;
	gap: 8px;
	width: 100%;
}

.widget-picker__request-title {
	margin: 0;
	font-weight: 600;
}

.widget-picker__request-actions {
	display: flex;
	gap: 8px;
}

.widget-picker__request-message {
	margin: 0;
	color: var(--color-success-text);
}

.widget-picker__request-message--error {
	color: var(--color-error-text);
}

.widget-picker__crumbs {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	margin: 0 0 8px;
}

.widget-picker__crumbs-line {
	color: var(--color-text-maxcontrast);
}

.widget-picker__tile-form :deep(.tile-editor) {
	padding: 0;
}
</style>
