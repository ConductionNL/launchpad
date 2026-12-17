<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- adopt-shared-widget-gallery REQ-WDG-071: Add widget is nextcloud-vue's
	     CnWidgetPicker, fed with launchpad's cards. This component is the
	     adapter: it maps the picker's add, drag-start, drag-end and card-form
	     onto the events the workspace handled from the old window, and puts
	     launchpad's own parts in the picker's slots (REQ-WDG-072). -->
	<CnWidgetPicker
		ref="picker"
		:open="open"
		:kicker="dashboardName"
		:catalogue="sharedCards"
		:kinds="shownKinds"
		:sections="shownSections"
		:placements="placements"
		:columns="columns"
		:titleOf="titleOf"
		:resume="resume"
		@add="onAdd"
		@dragStart="onDragStart"
		@dragEnd="onDragEnd"
		@cardForm="onCardForm"
		@search="searchQuery = $event"
		@close="$emit('close')">
		<!-- REQ-WDG-045: the assistant line, only when the server has a
		     text-to-text assistant; its proposal is one of the cards. -->
		<template #before-search>
			<form
				v-if="assistantReady"
				class="add-widget-picker__assistant"
				data-testid="widget-picker-assistant"
				:aria-label="t('launchpad', 'Describe what you need')"
				@submit.prevent="askAssistant">
				<div class="add-widget-picker__assistant-ask">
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
					class="add-widget-picker__assistant-proposal"
					data-testid="widget-picker-assistant-proposal"
					role="status">
					<p class="add-widget-picker__assistant-text">
						<strong>{{ assistantProposal.card.title }}</strong>
						<span v-if="assistantProposal.reason"
							>&#32;{{ assistantProposal.reason }}</span
						>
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
					class="add-widget-picker__assistant-text"
					data-testid="widget-picker-assistant-message"
					role="status">
					{{ assistantMessage }}
				</p>
			</form>
		</template>

		<!-- REQ-WDG-040 (board LpAddTile): the App or link tile's form, under a
		     way back to Tiles and links. -->
		<template #card-form="{ back }">
			<div
				class="add-widget-picker__tile-form"
				data-testid="widget-picker-tile-form">
				<p class="add-widget-picker__crumbs">
					<NcButton
						variant="tertiary"
						data-testid="widget-picker-tile-back"
						@click="back">
						{{ t('launchpad', 'Tiles and links') }}
					</NcButton>
					<span aria-hidden="true">/</span>
					<strong>{{ t('launchpad', 'App or link tile') }}</strong>
					<span class="add-widget-picker__crumbs-line">{{
						t(
							'launchpad',
							'One tile of one cell, moved on its own and grouped in a Container or Tabs.',
						)
					}}</span>
				</p>
				<TileEditor
					embedded
					:actionsTo="`#${tileActionsId}`"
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
					@close="back"
					@save="$emit('tileSave', $event)"
					@addApps="$emit('addApps', $event)"
					@importBookmarks="$emit('importBookmarks', $event)" />
			</div>
		</template>

		<!-- #3497: the tile form's Cancel and Save sit in the window's footer,
		     where every Set up widget form has them, not under the scrolling form. -->
		<template #card-form-actions>
			<div
				:id="tileActionsId"
				class="add-widget-picker__tile-actions"
				data-testid="widget-picker-tile-actions" />
		</template>

		<!-- REQ-WDG-048: each card's miniature is the shared CnWidgetMiniature
		     with launchpad's sample content and sample props. -->
		<template #miniature="{ card }">
			<CnWidgetMiniature v-bind="miniaturePropsOf(card)" />
		</template>

		<!-- REQ-ACAT-003: "Can't find your app?" below the last section. -->
		<template #after-sections>
			<section
				v-if="requestAppFn"
				class="add-widget-picker__request-section"
				data-testid="widget-picker-request">
				<NcButton
					v-if="!requestFormOpen"
					variant="tertiary"
					@click="openRequestForm">
					{{ t('launchpad', "Can't find your app?") }}
				</NcButton>
				<form
					v-else
					class="add-widget-picker__request"
					:aria-label="t('launchpad', 'Ask IT for an app')"
					@submit.prevent="submitRequest">
					<h4 class="add-widget-picker__request-title">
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
						class="add-widget-picker__request-message"
						:class="{
							'add-widget-picker__request-message--error':
								requestFailed,
						}"
						role="status">
						{{ requestMessage }}
					</p>
					<div class="add-widget-picker__request-actions">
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
	</CnWidgetPicker>
</template>

<script>
import { CnWidgetMiniature, CnWidgetPicker } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import { NcButton, NcTextField } from '@nextcloud/vue'
import { defineAsyncComponent } from 'vue'
import { FLAG_PROP, LIST_PROP, TEXT_PROP } from '../constants/propDefinitions.js'
import { getWidgetTypeEntry } from '../constants/widgetRegistry.js'
import { assistantAvailable, proposeWidget } from '../services/widgetAssistant.js'
import { sharedPickerCard, toPickerEvents } from '../utils/addWidgetPickerAdapter.js'
import { isLegacyWidgetBridgeOn } from '../utils/loadInitialState.js'
import { miniatureProps } from '../utils/widgetMiniatureProps.js'
import {
	assistantOnlyCards,
	kindLabel,
	KINDS,
	pickerCards,
	sectionHint,
	sectionLabel,
	SECTIONS,
} from '../utils/widgetPickerCards.js'
import { resolveWidgetTitle } from '../utils/widgetTitle.js'

let tileActionsUid = 0

/**
 * Launchpad's Add widget window on nextcloud-vue's shared `CnWidgetPicker`
 * (adopt-shared-widget-gallery, REQ-WDG-071..073). It takes the props the old
 * window took and emits the same events, so the workspace keeps its add
 * paths: `add` (a Nextcloud widget), `addCustom` (a Launchpad type), `addApp`,
 * `addCatalogueApp`, `spot` (where the next widget goes), `dragCard`,
 * `chooseSpot` and `dragEnd` (the drop outline), `tileForm`, `tileSave`,
 * `addApps`, `importBookmarks` and `close`.
 *
 * The workspace calls `placeAt(card, spot, true)` after its drop outline's
 * drop and `endDrag()` after its cancel.
 *
 * @spec openspec/specs/widgets/spec.md#requirement-add-widget-is-the-shared-widget-picker-req-wdg-071
 */
export default {
	name: 'AddWidgetPicker',

	components: {
		CnWidgetMiniature,
		CnWidgetPicker,
		NcButton,
		NcTextField,
		TileEditor: defineAsyncComponent(() => import('./TileEditor.vue')),
	},

	props: {
		/** Whether the window is open. */
		open: FLAG_PROP,
		/** The Nextcloud widgets. */
		widgets: { type: Array, required: true },
		/** The Nextcloud widgets on the dashboard. */
		placedWidgetIds: LIST_PROP,
		/** The apps this server runs for the reader. */
		discoveredApps: LIST_PROP,
		/** The discovered apps on the dashboard. */
		placedAppIds: LIST_PROP,
		/** `{type, title, icon}` per Launchpad type. */
		customTypes: LIST_PROP,
		/** The reader's tile catalogue. */
		catalogueApps: LIST_PROP,
		/** Services found for the tile form. */
		foundServices: LIST_PROP,
		/** Office tiles for the tile form. */
		officeTiles: LIST_PROP,
		/** The dashboard's placements. */
		placements: LIST_PROP,
		/** The dashboard's name, the kicker over "Add widget". */
		dashboardName: TEXT_PROP,
		/** The role's allow-list; null is no restriction. */
		allowedWidgets: { type: Array, default: null },
		/** Sends "Can't find your app?"; null hides it. */
		requestAppFn: { type: Function, default: null },
		/** The grid's column count. */
		columns: { type: Number, default: 12 },
		/** Open where it was left (kind, search, chosen card), as after Cancel in a set-up form (#3500). */
		resume: FLAG_PROP,
	},

	emits: [
		'close',
		'add',
		'addApp',
		'addCatalogueApp',
		'addCustom',
		'tileForm',
		'tileSave',
		'addApps',
		'importBookmarks',
		'spot',
		'dragCard',
		'dragEnd',
		'chooseSpot',
		'trayOpen',
	],

	data() {
		tileActionsUid++
		return {
			// The footer the tile form's buttons are drawn into (#3497).
			tileActionsId: `add-widget-picker-tile-actions-${tileActionsUid}`,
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
			// REQ-WDG-045: the catalogue app the assistant proposed, ticked in the tile form.
			tileFormApp: null,
			// Whether the current drag is a keyboard placement (Choose column and row).
			keyboardDrag: false,
		}
	},

	computed: {
		cards() {
			return pickerCards(
				{
					customTypes: this.customTypes,
					catalogueApps: this.catalogueApps,
					discoveredApps: this.discoveredApps,
					widgets: this.widgets,
					allowedWidgets: this.allowedWidgets,
					placedWidgetIds: this.placedWidgetIds,
					placedAppIds: this.placedAppIds,
					columns: this.columns,
					legacyBridge: isLegacyWidgetBridgeOn(),
				},
				t,
			)
		},

		sharedCards() {
			return this.cards.map(sharedPickerCard)
		},

		assistantCards() {
			return [
				...this.cards,
				...assistantOnlyCards(
					{
						catalogueApps: this.catalogueApps,
						allowedWidgets: this.allowedWidgets,
						columns: this.columns,
					},
					t,
				),
			]
		},

		shownKinds() {
			return KINDS.filter((kind) => kind !== 'all').map((id) => ({
				id,
				label: kindLabel(id, t),
			}))
		},

		shownSections() {
			return SECTIONS.map((id) => ({
				id,
				label: sectionLabel(id, t),
				hint: sectionHint(id, t),
			}))
		},
	},

	watch: {
		open: {
			immediate: true,
			/**
			 * React to the picker opening or closing.
			 *
			 * @param {boolean} isOpen Whether the picker is open.
			 * @spec openspec/specs/widgets/spec.md
			 */
			handler(isOpen) {
				if (isOpen) {
					// The shared picker kept its search: mirror it for the request form (#3500).
					if (
						this.resume
						&& this.$refs.picker
						&& typeof this.$refs.picker.query === 'string'
					) {
						this.searchQuery = this.$refs.picker.query
					}
					this.checkAssistant()
					return
				}
				this.searchQuery = ''
				this.tileFormApp = null
				this.keyboardDrag = false
				this.closeRequestForm()
				this.clearAssistant()
			},
		},
	},

	methods: {
		t,

		entryOf(type) {
			return getWidgetTypeEntry(type)
		},

		miniaturePropsOf(card) {
			return miniatureProps(card, this.entryOf)
		},

		titleOf(placement) {
			return resolveWidgetTitle(placement, this.widgets)
		},

		emitAll(events) {
			for (const [name, ...args] of events) {
				this.$emit(name, ...args)
			}
		},

		/**
		 * The picker places a card (Add widget, a double click or an Add at…
		 * choice): the spot first, then the card's own add path.
		 *
		 * @param {{card: object, spot: object}} payload The card and its spot.
		 */
		onAdd({ card, spot }) {
			this.placeAt(card, spot, false)
		},

		/**
		 * Place a card at a spot, as the old window's `placeAt` did. The
		 * workspace calls it after a drop on its outline (`keepOpen`).
		 *
		 * @param {object} card A launchpad or shared card.
		 * @param {object} spot The spot.
		 * @param {boolean} keepOpen Keep the window open after a closing add path.
		 * @public
		 */
		placeAt(card, spot, keepOpen = false) {
			this.emitAll(toPickerEvents({ type: 'add', card, spot, keepOpen }))
			if (keepOpen) {
				this.endDrag()
			}
		},

		onDragStart({ card, size, keyboard, start }) {
			this.keyboardDrag = keyboard === true
			this.emitAll(
				toPickerEvents({ type: 'drag-start', card, size, keyboard, start }),
			)
		},

		onDragEnd() {
			const wasKeyboard = this.keyboardDrag
			this.keyboardDrag = false
			this.emitAll(toPickerEvents({ type: 'drag-end', keyboard: wasKeyboard }))
		},

		onCardForm({ card }) {
			const events = toPickerEvents({ type: 'card-form', card })
			this.tileFormApp =
				card?.action?.event === 'tileForm' ? card.action.arg : null
			this.emitAll(events)
		},

		/**
		 * End a drag or keyboard placement: the window comes back.
		 *
		 * @public
		 */
		endDrag() {
			this.$refs.picker?.endDrag?.()
		},

		async checkAssistant() {
			this.assistantReady = await assistantAvailable()
		},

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
				this.assistantProposal = {
					card: outcome.card,
					reason: outcome.reason,
				}
				return
			}
			this.assistantMessage =
				outcome.status === 'none'
					? t('launchpad', 'No widget fits; choose one below')
					: t(
							'launchpad',
							'The assistant could not answer; choose a widget below',
						)
		},

		/**
		 * Place the proposed card as Add widget does; a tile card opens the
		 * tile form with its app ticked.
		 *
		 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
		 */
		placeProposal() {
			const card = this.assistantProposal?.card ?? null
			this.assistantProposal = null
			if (!card || card.disabled) {
				return
			}
			const shared = sharedPickerCard(card)
			if (shared.opensForm) {
				// The picker shows the form and answers with card-form.
				this.$refs.picker?.choose?.(shared)
				return
			}
			this.placeAt(card, null, false)
		},

		openRequestForm() {
			this.requestFormOpen = true
			this.requestAppName = this.searchQuery.trim()
			this.requestPurpose = ''
			this.requestMessage = ''
			this.requestFailed = false
		},

		closeRequestForm() {
			this.requestFormOpen = false
			this.requestAppName = ''
			this.requestPurpose = ''
			this.requestMessage = ''
			this.requestFailed = false
		},

		/**
		 * Send the request and say how it went.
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
				await this.requestAppFn({
					appName,
					purpose: this.requestPurpose.trim(),
				})
				this.requestFailed = false
				this.requestMessage = t('launchpad', 'Your request was sent to IT')
				this.requestAppName = ''
				this.requestPurpose = ''
			} catch (error) {
				this.requestFailed = true
				this.requestMessage =
					error?.response?.data?.code === 'request_limit'
						? t(
								'launchpad',
								'You have 10 open requests. Wait for an answer first.',
							)
						: t(
								'launchpad',
								'Your request could not be sent. Try again later.',
							)
			} finally {
				this.requestBusy = false
			}
		},
	},
}
</script>

<style scoped>
/* #3497: the tile form's Cancel and Save fill the window's footer row. */
.add-widget-picker__tile-actions {
	display: flex;
	flex: 1 1 auto;
}

.add-widget-picker__assistant {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin-bottom: 12px;
	padding: 12px;
	border-radius: var(--border-radius-large);
	background: var(--color-primary-element-light);
}

.add-widget-picker__assistant-ask,
.add-widget-picker__assistant-proposal {
	display: flex;
	align-items: flex-end;
	gap: 8px;
}

.add-widget-picker__assistant-proposal {
	align-items: center;
	justify-content: space-between;
}

.add-widget-picker__assistant-text {
	margin: 0;
}

.add-widget-picker__crumbs {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	margin: 0 0 8px;
}

.add-widget-picker__crumbs-line {
	color: var(--color-text-maxcontrast);
}

.add-widget-picker__tile-form :deep(.tile-editor) {
	padding: 0;
}

.add-widget-picker__request-section {
	margin-top: 16px;
}

.add-widget-picker__request {
	display: flex;
	flex-direction: column;
	gap: 8px;
	width: 100%;
}

.add-widget-picker__request-title {
	margin: 0;
	font-weight: 600;
}

.add-widget-picker__request-actions {
	display: flex;
	gap: 8px;
}

.add-widget-picker__request-message {
	margin: 0;
	color: var(--color-success-text);
}

.add-widget-picker__request-message--error {
	color: var(--color-error-text);
}
</style>
