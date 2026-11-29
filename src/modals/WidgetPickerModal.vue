<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- widget-picker-board-sync REQ-WDG-040: one 1120 px dialog (REQ-WDG-048), titled with
	     the dashboard over "Add widget": the search, the kinds and, to their
	     right, the cards in two columns under three headings; Cancel and
	     Add widget at the foot. A card is chosen by a click and placed with
	     Add widget. -->
	<NcModal
		v-if="open"
		class="launchpad-modal widget-picker-modal"
		size="large"
		:name="t('launchpad', 'Add widget')"
		@close="$emit('close')">
		<div class="widget-picker">
			<div class="widget-picker__heading">
				<p v-if="dashboardName" class="widget-picker__dashboard">
					{{ dashboardName }}
				</p>
				<h2 class="widget-picker__title">
					{{ t('launchpad', 'Add widget') }}
				</h2>
			</div>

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

			<div class="widget-picker__search">
				<!-- Board LpWidgetKiezen: a plain outlined field with the
				     magnifier, the label outside it for screen readers. -->
				<label for="widget-picker-search" class="hidden-visually">{{ t('launchpad', 'Search widgets') }}</label>
				<NcTextField
					id="widget-picker-search"
					v-model="searchQuery"
					:label="t('launchpad', 'Search widgets')"
					labelOutside
					:placeholder="t('launchpad', 'Search for a widget')"
					:showTrailingButton="searchQuery !== ''"
					trailingButtonIcon="close"
					@trailingButtonClick="searchQuery = ''">
					<template #icon>
						<Magnify :size="20" />
					</template>
				</NcTextField>
			</div>

			<div class="widget-picker__body">
				<!-- REQ-WDG-041: the kinds, each with its count. -->
				<nav class="widget-picker__kinds" :aria-label="t('launchpad', 'Kinds of widget')">
					<button
						v-for="kind in kinds"
						:key="kind"
						type="button"
						class="widget-picker__kind"
						:class="{ 'widget-picker__kind--chosen': chosenKind === kind }"
						:aria-pressed="chosenKind === kind ? 'true' : 'false'"
						:data-testid="`widget-picker-kind-${kind}`"
						@click="chosenKind = kind">
						<span class="widget-picker__kind-label">{{ kindLabel(kind) }}</span>&#32;<span class="widget-picker__kind-count">{{ counts[kind] }}</span>
					</button>
				</nav>

				<div class="widget-picker__list">
					<!-- REQ-WDG-040 (board LpTegelToevoegen): the App or link tile's
					     form opens here, under a way back to Tiles and links. -->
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
					<template v-else>
					<section
						v-for="section in visibleSections"
						:key="section.id"
						class="widget-picker__section"
						:data-testid="`widget-picker-section-${section.id}`">
						<div class="widget-picker__section-head">
							<h3 class="widget-picker__section-title">
								{{ section.label }}
							</h3>
							<p v-if="section.hint" class="widget-picker__section-hint">
								{{ section.hint }}
							</p>
						</div>
						<div class="widget-picker__grid">
							<button
								v-for="card in section.cards"
								:key="card.key"
								type="button"
								class="widget-picker__widget"
								:class="{
									'widget-picker__widget--chosen': chosenKey === card.key,
									'widget-picker__widget--disabled': card.disabled,
								}"
								:aria-pressed="chosenKey === card.key ? 'true' : 'false'"
								:aria-disabled="card.disabled ? 'true' : 'false'"
								:data-testid="card.testid"
								:title="cardTooltip(card)"
								@click="choose(card)"
								@dblclick="place(card)">
								<!-- REQ-WDG-048: the widget itself, scaled down, above its icon, name and line. -->
								<WidgetMiniature
									class="widget-picker__miniature"
									:type="card.miniature && card.miniature.type || ''"
									:entry="card.miniature && card.miniature.type ? entryOf(card.miniature.type) : null"
									:content="card.miniature && card.miniature.content || null"
									:ncWidget="card.miniature && card.miniature.ncWidget || null">
									<template #icon>
										<component :is="typeIcon(card)" :size="32" />
									</template>
								</WidgetMiniature>
								<!-- Review item 33: the description is clamped on the card;
								     hovering or focusing it shows it in full, over the miniature. -->
								<!-- The text is drawn from data-full by CSS, so it adds no second
								     copy of the description to the card's text or its name. -->
								<span
									v-if="card.line"
									class="widget-picker__widget-full"
									aria-hidden="true"
									:data-full="card.line"
									data-testid="widget-picker-card-full" />
								<span class="widget-picker__widget-row">
								<span
									v-if="card.icon.kind === 'tile' || card.icon.kind === 'own'"
									class="widget-picker__widget-icon widget-picker__tile-swatch"
									:class="{ 'widget-picker__tile-swatch--own': card.icon.kind === 'own' }"
									:style="card.icon.kind === 'tile' ? { '--widget-picker-tile-colour': tileColour(card.icon.appId) } : {}"
									aria-hidden="true">
									<Plus v-if="card.icon.kind === 'own'" :size="18" />
									<img
										v-else-if="card.icon.url"
										:src="card.icon.url"
										alt=""
										class="widget-picker__tile-image">
									<span
										v-else-if="card.icon.className"
										:class="card.icon.className"
										class="widget-picker__tile-image" />
									<span
										v-else-if="card.icon.mask"
										class="widget-picker__tile-glyph"
										:style="{ '--widget-picker-tile-icon': `url(&quot;${card.icon.mask}&quot;)` }" />
								</span>
								<img
									v-else-if="card.icon.url"
									:src="card.icon.url"
									alt=""
									class="widget-picker__widget-icon">
								<span
									v-else-if="card.icon.className"
									:class="card.icon.className"
									class="widget-picker__widget-icon"
									aria-hidden="true" />
								<component
									:is="typeIcon(card)"
									v-else
									:size="18"
									class="widget-picker__widget-icon widget-picker__widget-icon--type" />
								<span class="widget-picker__widget-info">
									<span class="widget-picker__widget-title">{{ card.title }}</span>
									<span class="widget-picker__widget-line">{{ card.line }}</span>
									<span v-if="card.disabled" class="widget-picker__widget-badge widget-picker__widget-badge--refused">
										{{ t('launchpad', 'Not allowed for your role') }}
									</span>
									<span v-else-if="card.legacy" class="widget-picker__widget-badge">
										{{ t('launchpad', 'Older widget type') }}
									</span>
									<span v-if="card.badge" class="widget-picker__widget-badge">
										{{ card.badge }}
									</span>
								</span>
								</span>
								<Check
									v-if="chosenKey === card.key"
									:size="20"
									class="widget-picker__widget-action widget-picker__widget-action--check" />
							</button>
						</div>
					</section>

					<NcEmptyContent
						v-if="visibleSections.length === 0"
						:description="t('launchpad', 'No widgets found')">
						<template #icon>
							<Magnify :size="48" />
						</template>
					</NcEmptyContent>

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
				</div>
			</div>

			<div v-if="!tileForm" class="widget-picker__actions">
				<NcButton data-testid="widget-picker-cancel" @click="$emit('close')">
					{{ t('launchpad', 'Cancel') }}
				</NcButton>
				<NcButton
					variant="primary"
					data-testid="widget-picker-add"
					:disabled="!chosenCard"
					@click="place(chosenCard)">
					{{ t('launchpad', 'Add widget') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { appTileColourValue } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import { NcButton, NcEmptyContent, NcModal, NcTextField } from '@nextcloud/vue'
import { defineAsyncComponent } from 'vue'
import Check from 'vue-material-design-icons/Check.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import ViewDashboardOutline from 'vue-material-design-icons/ViewDashboardOutline.vue'
import WidgetMiniature from '../components/WidgetMiniature.vue'
import { FLAG_PROP, LIST_PROP, TEXT_PROP } from '../constants/propDefinitions.js'
import { getWidgetTypeEntry } from '../constants/widgetRegistry.js'
import { assistantAvailable, proposeWidget } from '../services/widgetAssistant.js'
import { assistantOnlyCards, countByKind, filterCards, kindLabel, KINDS, pickerCards, sectionHint, sectionLabel, SECTIONS } from '../utils/widgetPickerCards.js'
import { pickerIconFor } from './widgetPickerIcons.js'

/**
 * WidgetPickerModal — "Add widget" as board LpWidgetKiezen draws it
 * (widget-picker-board-sync): the search, the kinds with their counts, the
 * cards in two columns under "Widgets from Launchpad", "App tiles" and
 * "From other Nextcloud apps", a grey card for what the role may not add and
 * Cancel and Add widget at the foot. Each card still places through the
 * event it always did (`add`, `addCustom`, `addApp`, `addCatalogueApp`,
 * `addOfficePack`), now when Add widget is pressed.
 *
 * @spec openspec/specs/widgets/spec.md
 * @spec openspec/specs/widgets/spec.md#requirement-widget-picker-req-wdg-010
 */
export default {
	name: 'WidgetPickerModal',

	components: {
		NcButton,
		NcModal,
		NcTextField,
		NcEmptyContent,
		Magnify,
		Plus,
		Check,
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
	},

	emits: ['close', 'add', 'addApp', 'addCatalogueApp', 'addCustom', 'addOfficePack', 'tileForm', 'tileSave', 'addApps', 'importBookmarks'],

	data() {
		return {
			searchQuery: '',
			chosenKind: 'all',
			chosenKey: '',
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
		}
	},

	computed: {
		/**
		 * The kinds in the column.
		 *
		 * @return {Array<string>}
		 * @spec openspec/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
		 */
		kinds() {
			return KINDS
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
				officePack: true,
				catalogueApps: this.catalogueApps,
				discoveredApps: this.discoveredApps,
				widgets: this.widgets,
				allowedWidgets: this.allowedWidgets,
				placedWidgetIds: this.placedWidgetIds,
				placedAppIds: this.placedAppIds,
			}, t)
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
		 * The number of cards per kind.
		 *
		 * @return {Record<string, number>}
		 * @spec openspec/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
		 */
		counts() {
			return countByKind(this.cards)
		},

		/**
		 * The cards of the chosen kind that match the search.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
		 */
		filteredCards() {
			return filterCards(this.cards, this.chosenKind, this.searchQuery)
		},

		/**
		 * The sections that have a card to show, in board order.
		 *
		 * @return {Array<{id: string, label: string, cards: Array<object>}>}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
		 */
		visibleSections() {
			return SECTIONS
				.map((id) => ({ id, label: sectionLabel(id, t), hint: sectionHint(id, t), cards: this.filteredCards.filter((card) => card.section === id) }))
				.filter((section) => section.cards.length > 0)
		},

		/**
		 * The chosen card, while it is still shown and allowed.
		 *
		 * @return {object|null}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
		 */
		chosenCard() {
			return this.filteredCards.find((card) => card.key === this.chosenKey && !card.disabled) ?? null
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
				this.chosenKind = 'all'
				this.chosenKey = ''
				this.tileForm = false
				this.closeRequestForm()
				this.clearAssistant()
			},
		},
	},

	methods: {
		/**
		 * The card's tooltip: its name and its full description (review item 33).
		 *
		 * @param {object} card The card.
		 * @return {string} The tooltip.
		 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-a-widgets-miniature-is-the-widget-itself-scaled-down-req-wdg-048
		 */
		cardTooltip(card) {
			return card.line ? `${card.title}: ${card.line}` : card.title
		},

		/**
		 * The icon a widget card draws: the widget type's own icon from the
		 * registry (board LpWidgetKiezen), else the generic widget icon.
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
		 * The column's label of a kind.
		 *
		 * @param {string} kind The kind.
		 * @return {string}
		 * @spec openspec/specs/widgets/spec.md#requirement-kinds-with-counts-req-wdg-041
		 */
		kindLabel(kind) {
			return kindLabel(kind, t)
		},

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
		 * Choose a card; a card the role may not add cannot be chosen.
		 *
		 * @param {object} card The card.
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md#requirement-widgets-the-role-may-not-add-req-wdg-043
		 */
		choose(card) {
			if (card.disabled) {
				return
			}
			this.chosenKey = card.key
		},

		/**
		 * Place a card through its own event. The picker closes after a
		 * Nextcloud widget or an app tile; for a Launchpad type or the office
		 * pack the host opens the form or closes it itself.
		 *
		 * @param {object|null} card The card.
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
		 * @spec openspec/specs/app-tile-widget/spec.md#requirement-the-tile-form-starts-with-app-or-link-req-apptile-004
		 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
		 */
		place(card) {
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
			this.chosenKey = ''
			if (event === 'add' || event === 'addApp' || event === 'addCatalogueApp') {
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
/* REQ-WDG-040: the dialog is 1120 px wide (narrower on a small screen), room
   for the miniatures (REQ-WDG-048). */
.widget-picker-modal :deep(.modal-container) {
	width: 1120px;
	max-width: calc(100vw - 32px);
	/* Review item 32: as tall as the window allows; the picker inside fits
	   it exactly, so the container itself never scrolls. */
	max-height: calc(100vh - 32px);
}

.widget-picker {
	padding: 24px;
	display: flex;
	flex-direction: column;
	gap: 16px;
	/* Review item 32: as tall as the window allows (the container's height). */
	max-height: calc(100vh - 32px);
	box-sizing: border-box;
}

.widget-picker__heading {
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.widget-picker__dashboard {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.widget-picker__title {
	margin: 0;
	font-size: 20px;
	font-weight: 600;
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

.widget-picker__search {
	flex-shrink: 0;
}

/* Board LpWidgetKiezen: an outlined 40px field, 8px corners. */
.widget-picker__search :deep(.input-field__input) {
	height: 40px;
	border: 1px solid var(--color-border-maxcontrast) !important;
	border-radius: var(--border-radius-element, 8px) !important;
	box-shadow: none !important;
}

.widget-picker__body {
	flex: 1;
	min-height: 0;
	/* Review item 32: ONE scroll for the kinds and the cards together, not
	   two scroll boxes; the heading, search and footer stay in view. */
	overflow-x: hidden;
	overflow-y: auto;
	display: flex;
	gap: 16px;
}

.widget-picker__kinds {
	flex: 0 0 168px;
	position: sticky;
	top: 0;
	align-self: flex-start;
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.widget-picker__kind {
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: 8px;
	min-height: 36px;
	padding: 0 10px;
	border: none;
	border-radius: var(--border-radius-large);
	font-size: 14px;
	background: transparent;
	color: var(--color-main-text);
	text-align: start;
	cursor: pointer;
}

.widget-picker__kind:hover,
.widget-picker__kind:focus-visible {
	background: var(--color-background-hover);
}

.widget-picker__kind--chosen {
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-weight: 600;
}

/* Board LpWidgetKiezen: each count in a grey pill. */
.widget-picker__kind-count {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	box-sizing: border-box;
	min-width: 22px;
	height: 22px;
	padding: 0 6px;
	border-radius: 11px;
	background: var(--color-background-dark);
	color: var(--color-main-text);
	font-size: 12px;
	font-weight: 700;
	font-variant-numeric: tabular-nums;
}

.widget-picker__list {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.widget-picker__section {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.widget-picker__section-title {
	margin: 0;
	font-size: 16px;
	font-weight: 600;
}

.widget-picker__section-hint {
	margin: 2px 0 0;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.widget-picker__grid {
	display: grid;
	/* Board LpWidgetKiezen: four cards a row in the 1120 px dialog, fewer in
	   a narrower one; every card the same width and height (review item 31). */
	grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
	grid-auto-rows: 1fr;
	gap: 8px;
}

@media (max-width: 600px) {
	.widget-picker__body {
		flex-direction: column;
	}

	.widget-picker__kinds {
		position: static;
		flex: 0 0 auto;
		flex-direction: row;
		flex-wrap: wrap;
	}

	.widget-picker__grid {
		grid-template-columns: minmax(0, 1fr);
	}
}

.widget-picker__widget {
	position: relative;
	display: flex;
	flex-direction: column;
	align-items: stretch;
	gap: 10px;
	overflow: hidden;
	padding: 0;
	border: 2px solid var(--color-border);
	background: var(--color-main-background);
	border-radius: var(--border-radius-large);
	cursor: pointer;
	transition: background var(--animation-quick) ease, border-color var(--animation-quick) ease;
	text-align: start;
	width: 100%;
	height: 100%;
	min-width: 0;
}

/* Review item 33: the full description over the miniature on hover/focus. */
.widget-picker__widget-full {
	position: absolute;
	inset: 0 0 auto;
	z-index: 1;
	display: flex;
	flex-direction: column;
	gap: 4px;
	box-sizing: border-box;
	aspect-ratio: 200 / 112;
	overflow: hidden;
	padding: 10px 12px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 13px;
	line-height: 1.4;
	opacity: 0;
	visibility: hidden;
	transition: opacity var(--animation-quick) ease;
}

.widget-picker__widget-full::before {
	content: attr(data-full);
}

.widget-picker__widget:hover .widget-picker__widget-full,
.widget-picker__widget:focus-visible .widget-picker__widget-full {
	opacity: 1;
	visibility: visible;
}

.widget-picker__widget:hover,
.widget-picker__widget:focus-visible {
	background: var(--color-background-hover);
}

.widget-picker__widget--chosen {
	border-color: var(--color-primary-element);
}

/* REQ-WDG-043: what the role may not add is a grey card. */
.widget-picker__widget--disabled {
	cursor: not-allowed;
	opacity: 0.55;
	filter: grayscale(1);
}

.widget-picker__widget--disabled:hover {
	background: var(--color-main-background);
}

.widget-picker__widget-icon {
	width: 32px;
	height: 32px;
	flex-shrink: 0;
}

/* Board LpWidgetKiezen: the widget's icon at 18px in a tinted 32px square. */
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

.widget-picker__widget-info {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.widget-picker__widget-title {
	overflow: hidden;
	font-weight: 600;
	color: var(--color-main-text);
	text-overflow: ellipsis;
	white-space: nowrap;
}

.widget-picker__widget-line,
.widget-picker__widget-badge {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

/* Review item 31: the description stays on its two lines, with an ellipsis. */
.widget-picker__widget-line {
	display: -webkit-box;
	overflow: hidden;
	min-height: calc(2 * 1.4em);
	line-height: 1.4;
	-webkit-box-orient: vertical;
	-webkit-line-clamp: 2;
	line-clamp: 2;
}

.widget-picker__widget-badge--refused {
	font-weight: 600;
}

.widget-picker__widget-action {
	flex-shrink: 0;
}

.widget-picker__widget-action--check {
	color: var(--color-primary-element);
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

.widget-picker__actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	flex-shrink: 0;
}

/* WCAG 2.2 AA SC 2.3.3 (Animation from Interactions). Honour the OS-level
   "reduce motion" setting by making the hover transition instantaneous
   instead of removing the state change — the colour still updates, so the
   affordance is intact; only the interpolation between the two colours is
   dropped. `0.01ms` rather than `0` keeps `transitionend` firing for any
   listener that depends on it. */
@media (prefers-reduced-motion: reduce) {
	.widget-picker__widget,
	.widget-picker__widget-full {
		transition-duration: 0.01ms;
	}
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

.widget-picker__widget-row {
	display: flex;
	align-items: flex-start;
	gap: 12px;
	min-width: 0;
	padding: 0 12px 12px;
}

.widget-picker__widget-action--check {
	position: absolute;
	top: 8px;
	inset-inline-end: 8px;
}
</style>
