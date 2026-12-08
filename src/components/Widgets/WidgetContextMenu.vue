<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="widget-context-menu"
		role="menu"
		data-testid="widget-context-menu"
		:style="positionStyle"
		@click.stop
		@keydown="onKeydown">
		<!-- #3858: the same actions, order and names as the ⋮ Widget menu
		     (utils/widgetMenuActions.js); Cancel closes the popover. -->
		<button
			v-for="action in actions"
			:key="action"
			type="button"
			class="widget-context-menu__item"
			:class="{ 'widget-context-menu__item--danger': action === 'remove' }"
			role="menuitem"
			:disabled="action === 'embed' && embedDisabled"
			:aria-disabled="action === 'embed' && embedDisabled ? 'true' : null"
			:data-testid="testId(action)"
			@click="onAction(action)">
			{{ label(action) }}
		</button>
		<button
			type="button"
			class="widget-context-menu__item"
			role="menuitem"
			data-testid="ctx-cancel"
			@click="onCancel">
			{{ t('launchpad', 'Cancel') }}
		</button>
	</div>
</template>

<script>
import { t } from '@nextcloud/l10n'
import { widgetMenuActions, widgetMenuLabel } from '../../utils/widgetMenuActions.js'

/** Test ids of the items, kept from the hand-written menu. */
const TEST_IDS = Object.freeze({
	edit: 'ctx-edit',
	move: 'ctx-move',
	whoSees: 'ctx-visibility-rules',
	readConfirmation: 'ctx-read-confirmation',
	duplicate: 'ctx-duplicate',
	embed: 'ctx-embed',
	remove: 'ctx-remove',
})

/** The event each action emits (the host's names). */
const EVENTS = Object.freeze({
	edit: 'edit',
	move: 'move',
	whoSees: 'visibilityRules',
	readConfirmation: 'readConfirmation',
	duplicate: 'duplicate',
	embed: 'embed',
	remove: 'remove',
})

/**
 * WidgetContextMenu — the right-click popover of a widget in edit mode
 * (REQ-WDG-015..017). It offers the same actions, in the same order and
 * under the same names, as the ⋮ Widget menu (utils/widgetMenuActions.js,
 * #3858), plus Cancel. The component is controlled: the parent owns `top` /
 * `left` (computed from cursor + viewport-clamping in the composable) and
 * toggles visibility via `v-if`. Each click emits the matching event AND
 * `close`, so the popover is always single-instance.
 *
 * Styling: fixed positioning, `min-width: 150px`, `z-index: 10000`
 * (REQ-WDG-017 — sits above the grid and shares the modal layer; clicking
 * a popover item closes the popover before any subsequent modal opens).
 *
 * Emits `edit`, `move` (the keyboard-operable WidgetMovePanel, WCAG 2.1.1),
 * `visibilityRules`, `readConfirmation`, `duplicate`, `embed`, `remove`
 * (the placement-delete path of REQ-WDG-005) and `close` (Cancel).
 */
export default {
	name: 'WidgetContextMenu',

	props: {
		top: {
			type: Number,
			required: true,
		},

		left: {
			type: Number,
			required: true,
		},

		/** Leaves Remove out, for a widget the user may not remove. */
		removeLocked: {
			type: Boolean,
			default: false,
		},

		/** Leaves Duplicate out, for a widget a dashboard has only once. */
		hideDuplicate: {
			type: Boolean,
			default: false,
		},

		/** Leaves "Who sees this widget?" out (the title widget). */
		hideWhoSees: {
			type: Boolean,
			default: false,
		},

		/** Leaves "Read confirmation…" out (the title widget). */
		hideReadConfirmation: {
			type: Boolean,
			default: false,
		},

		/** Label of the edit item, as the widget's ⋮ menu names it; '' keeps "Edit widget". */
		editLabel: {
			type: String,
			default: '',
		},

		/** Label of the delete item, as the widget's ⋮ menu names it; '' keeps "Delete widget". */
		deleteLabel: {
			type: String,
			default: '',
		},

		/** Offers Create embed token, for people who may create one. */
		showEmbed: {
			type: Boolean,
			default: false,
		},

		/** Shows Create embed token disabled, for a widget not saved yet. */
		embedDisabled: {
			type: Boolean,
			default: false,
		},
	},

	emits: [
		'edit',
		'move',
		'remove',
		'visibilityRules',
		'readConfirmation',
		'duplicate',
		'embed',
		'close',
	],

	data() {
		return {
			/** The position after fitting the rendered box into the viewport. */
			fitted: null,
		}
	},

	computed: {
		/**
		 * The actions offered for this widget, in the shared order (#3858).
		 *
		 * @return {Array<string>}
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		actions() {
			return widgetMenuActions({
				showMove: true,
				showWhoSees: !this.hideWhoSees,
				showReadConfirmation: !this.hideReadConfirmation,
				hideDuplicate: this.hideDuplicate,
				showEmbed: this.showEmbed,
				removeLocked: this.removeLocked,
			})
		},

		/**
		 * Absolute positioning + the fixed look (z-index, min-width) lives
		 * here so the parent only has to pass coordinates. Position is
		 * `fixed` (not `absolute`) so viewport-relative clientX/clientY
		 * values from the right-click event map cleanly without having to
		 * account for scroll offsets. The parent clamps with an estimated
		 * size; once rendered, the popover pulls itself back inside the
		 * viewport with its real size (REQ-WDG-017).
		 *
		 * @return {object}
		 * @spec openspec/specs/widgets/spec.md
		 */
		positionStyle() {
			const at = this.fitted ?? { top: this.top, left: this.left }
			return {
				top: `${at.top}px`,
				left: `${at.left}px`,
			}
		},
	},

	watch: {
		/**
		 * Re-fit when the parent moves the popover.
		 *
		 * @spec openspec/specs/widgets/spec.md
		 */
		top() {
			this.fitToViewport()
		},

		/**
		 * Re-fit when the parent moves the popover.
		 *
		 * @spec openspec/specs/widgets/spec.md
		 */
		left() {
			this.fitToViewport()
		},
	},

	/** @spec openspec/specs/widgets/spec.md */
	mounted() {
		this.fitToViewport()
		// #323: the menu takes the focus on its first item, and gives it
		// back to where it was when Escape closes it.
		this.returnFocus = typeof document === 'undefined' ? null : document.activeElement
		this.focusAt(0)
	},

	methods: {
		t,

		/**
		 * @param {string} action The action id.
		 * @return {string} Its label.
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		label(action) {
			if (action === 'edit' && this.editLabel !== '') {
				return this.editLabel
			}
			if (action === 'remove' && this.deleteLabel !== '') {
				return this.deleteLabel
			}
			return widgetMenuLabel(action)
		},

		/**
		 * @param {string} action The action id.
		 * @return {string} Its item's test id.
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		testId(action) {
			return TEST_IDS[action]
		},

		/**
		 * Run an action: emit its event, then close the popover.
		 *
		 * @param {string} action The action id.
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		onAction(action) {
			if (action === 'embed' && this.embedDisabled) {
				return
			}
			this.$emit(EVENTS[action])
			this.$emit('close')
		},

		/**
		 * Measure the rendered popover and move it up or left so it ends
		 * inside the viewport (REQ-WDG-017). The item count changes over time
		 * (and Remove can be absent), so the real box is used, not a constant.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/widgets/spec.md
		 */
		async fitToViewport() {
			this.fitted = null
			await this.$nextTick()
			const box = this.$el?.getBoundingClientRect?.()
			if (!box || typeof window === 'undefined') {
				return
			}
			const top = Math.max(0, Math.min(this.top, window.innerHeight - box.height))
			const left = Math.max(0, Math.min(this.left, window.innerWidth - box.width))
			if (top !== this.top || left !== this.left) {
				this.fitted = { top, left }
			}
		},

		/** @spec openspec/specs/widgets/spec.md */
		onCancel() {
			this.$emit('close')
		},

		/**
		 * Keyboard use of the menu (#323): Arrow Down/Up move through the
		 * items and wrap, Home/End go to the first/last, Escape closes and
		 * returns the focus, Tab closes and lets the focus move on.
		 *
		 * @param {KeyboardEvent} event The key pressed in the menu.
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md
		 */
		onKeydown(event) {
			const handlers = {
				ArrowDown: () => this.moveFocus(1),
				ArrowUp: () => this.moveFocus(-1),
				Home: () => this.focusAt(0),
				End: () => this.focusAt(-1),
				Escape: () => this.closeAndReturnFocus(),
				Tab: () => this.$emit('close'),
			}
			const handle = handlers[event.key]
			if (!handle) {
				return
			}
			if (event.key !== 'Tab') {
				event.preventDefault()
			}
			handle()
		},

		/**
		 * @return {HTMLElement[]} The menu's items, in order.
		 * @spec openspec/specs/widgets/spec.md
		 */
		menuItems() {
			return [...(this.$el?.querySelectorAll?.('[role="menuitem"]') ?? [])]
		},

		/**
		 * Focus the item `step` places from the focused one, wrapping around.
		 *
		 * @param {number} step 1 for the next item, -1 for the previous.
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md
		 */
		moveFocus(step) {
			const items = this.menuItems()
			const current = items.indexOf(document.activeElement)
			if (current < 0) {
				this.focusAt(step > 0 ? 0 : -1)
				return
			}
			items[(current + step + items.length) % items.length].focus()
		},

		/**
		 * Focus the item at an index; a negative index counts from the end.
		 *
		 * @param {number} index The index.
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md
		 */
		focusAt(index) {
			this.menuItems().at(index)?.focus()
		},

		/**
		 * Close the menu and give the focus back to where it was.
		 *
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md
		 */
		closeAndReturnFocus() {
			this.$emit('close')
			this.returnFocus?.focus?.()
		},
	},
}
</script>

<style scoped>
.widget-context-menu {
	position: fixed;
	min-width: 150px;
	z-index: 10000;
	background: var(--color-main-background, #fff);
	color: var(--color-main-text, #222);
	border: 1px solid var(--color-border, #ddd);
	border-radius: var(--border-radius, 6px);
	box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
	padding: 4px 0;
	display: flex;
	flex-direction: column;
}

.widget-context-menu__item {
	background: transparent;
	border: 0;
	padding: 8px 16px;
	text-align: left;
	cursor: pointer;
	font: inherit;
	color: inherit;
}

.widget-context-menu__item:hover,
.widget-context-menu__item:focus {
	background: var(--color-background-hover, rgba(0, 0, 0, 0.05));
	outline: none;
}

.widget-context-menu__item--danger {
	color: var(--color-error, #d32f2f);
}
</style>
