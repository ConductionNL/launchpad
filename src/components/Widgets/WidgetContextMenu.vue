<template>
	<!-- #3857: the kit's CnContextMenu (NcActions) draws the menu, so
	     arrows, Home/End, Enter and Escape come from Nextcloud's own
	     action menu. #3858: the same actions, order and names as the
	     ⋮ Widget menu (utils/widgetMenuActions.js); Cancel closes it. -->
	<CnContextMenu
		ref="menu"
		v-model:open="isOpen"
		class="widget-context-menu"
		@close="onDismiss">
		<NcActionButton
			v-for="action in actions"
			:key="action"
			:class="{ 'cn-row-action--destructive': action === 'remove' }"
			:disabled="action === 'embed' && embedDisabled"
			:data-testid="testId(action)"
			closeAfterClick
			@click="onAction(action)">
			{{ label(action) }}
		</NcActionButton>
		<NcActionButton data-testid="ctx-cancel" closeAfterClick @click="onCancel">
			{{ t('launchpad', 'Cancel') }}
		</NcActionButton>
	</CnContextMenu>
</template>

<script>
import {
	CnContextMenu,
	CTX_MENU_CSS_VAR_X,
	CTX_MENU_CSS_VAR_Y,
	CTX_MENU_DATA_ATTR,
} from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import { NcActionButton } from '@nextcloud/vue'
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
 * WidgetContextMenu — the right-click menu of a widget in edit mode
 * (REQ-WDG-015..017), drawn by the kit's `CnContextMenu` (#3857). It offers
 * the same actions, in the same order and under the same names, as the ⋮
 * Widget menu (utils/widgetMenuActions.js, #3858), plus Cancel. This file only
 * maps those actions onto `CnContextMenu`; the menu itself, its keyboard use
 * (arrows, Home/End, Enter, Escape) and its colours are Nextcloud's NcActions.
 *
 * The parent owns `top` / `left` (the cursor, clamped to the viewport by
 * useGridManager) and toggles it with `v-if`. The position is handed to
 * `CnContextMenu` through the kit's cursor variables. Each item emits its
 * event AND `close`; a dismissal (Escape, Cancel, a press outside) emits
 * `close` and gives the focus back to where it was (the widget).
 *
 * Emits `edit`, `move` (the keyboard-operable WidgetMovePanel, WCAG 2.1.1),
 * `visibilityRules`, `readConfirmation`, `duplicate`, `embed`, `remove`
 * (the placement-delete path of REQ-WDG-005) and `close`.
 */
export default {
	name: 'WidgetContextMenu',

	components: {
		CnContextMenu,
		NcActionButton,
	},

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

		/** Label of the delete item, as the widget's ⋮ menu names it; '' keeps "Remove widget". */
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
			/** Whether the CnContextMenu is open. */
			isOpen: false,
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
	},

	watch: {
		/**
		 * Follow the parent when it moves the menu.
		 *
		 * @spec openspec/specs/widgets/spec.md
		 */
		top() {
			this.place()
			this.fitToViewport()
		},

		/**
		 * Follow the parent when it moves the menu.
		 *
		 * @spec openspec/specs/widgets/spec.md
		 */
		left() {
			this.place()
			this.fitToViewport()
		},
	},

	/** @spec openspec/specs/widgets/spec.md */
	mounted() {
		// #323: the focus goes back here when the menu is dismissed.
		this.returnFocus =
			typeof document === 'undefined' ? null : document.activeElement
		this.acted = false
		this.place()
		// Opened after mount, so CnContextMenu tags its popper for the cursor CSS.
		this.$nextTick(() => {
			this.isOpen = true
			// Tagged once fitted, so whoever waits for the menu finds it in place.
			this.$nextTick(async () => {
				await this.fitToViewport()
				this.tagPopper()
			})
		})
	},

	/** @spec openspec/specs/widgets/spec.md */
	beforeUnmount() {
		// Unmounted by the parent while open: the "a context menu is open" marker goes too.
		if (typeof document !== 'undefined') {
			document.documentElement.removeAttribute(CTX_MENU_DATA_ATTR)
		}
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
			this.acted = true
			this.$emit(EVENTS[action])
			this.$emit('close')
		},

		/**
		 * Put the menu at `top` / `left` through the kit's cursor variables
		 * (what useContextMenu().open() writes for a mouse event).
		 *
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md
		 */
		place() {
			if (typeof document === 'undefined') {
				return
			}
			const root = document.documentElement
			root.style.setProperty(CTX_MENU_CSS_VAR_X, `${this.left}px`)
			root.style.setProperty(CTX_MENU_CSS_VAR_Y, `${this.top}px`)
			root.setAttribute(CTX_MENU_DATA_ATTR, '')
		},

		/**
		 * Give the menu's popper the test id the e2e suite reads.
		 *
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md
		 */
		tagPopper() {
			const popper = this.popper()
			if (!popper) {
				return
			}
			popper.setAttribute('data-testid', 'widget-context-menu')
			// REQ-WDG-017: above the grid, on the modal layer, at least 150px wide.
			popper.style.zIndex = '10000'
			popper.style.minWidth = '150px'
		},

		/**
		 * @return {HTMLElement|null} The menu's popper (teleported to body).
		 * @spec openspec/specs/widgets/spec.md
		 */
		popper() {
			return (
				this.$refs.menu?.$refs?.actions?.$refs?.popover?.getPopoverContentElement?.()
				?? null
			)
		},

		/**
		 * Measure the shown menu and shift it so it ends inside the viewport at
		 * `top` / `left` or as close as fits (REQ-WDG-017). The real box is used:
		 * the item count changes (Remove can be absent) and the kit's popper
		 * offset depends on where floating-vue placed it.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/widgets/spec.md
		 */
		async fitToViewport() {
			const frame = () =>
				new Promise((resolve) =>
					typeof requestAnimationFrame === 'function'
						? requestAnimationFrame(resolve)
						: setTimeout(resolve, 0),
				)
			// The popper gets its box a frame or two after it opens.
			let box = null
			for (let tries = 0; tries < 20; tries++) {
				await frame()
				box = this.popper()?.getBoundingClientRect?.()
				if (box?.height) {
					break
				}
			}
			if (!box?.height || typeof window === 'undefined') {
				return
			}
			const top = Math.max(
				0,
				Math.min(this.top, window.innerHeight - box.height),
			)
			const left = Math.max(
				0,
				Math.min(this.left, window.innerWidth - box.width),
			)
			if (Math.abs(top - box.top) < 0.5 && Math.abs(left - box.left) < 0.5) {
				return
			}
			const root = document.documentElement
			const x =
				parseFloat(root.style.getPropertyValue(CTX_MENU_CSS_VAR_X)) || 0
			const y =
				parseFloat(root.style.getPropertyValue(CTX_MENU_CSS_VAR_Y)) || 0
			root.style.setProperty(CTX_MENU_CSS_VAR_X, `${x + left - box.left}px`)
			root.style.setProperty(CTX_MENU_CSS_VAR_Y, `${y + top - box.top}px`)
			await frame()
		},

		/** @spec openspec/specs/widgets/spec.md */
		onCancel() {
			this.onDismiss()
			this.acted = true
		},

		/**
		 * The menu closed. Unless an action was chosen, it was dismissed
		 * (Escape, Cancel, a press outside): tell the parent and give the
		 * focus back to the widget, as NcActions would to its own trigger.
		 *
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md
		 */
		onDismiss() {
			if (this.acted) {
				return
			}
			this.$emit('close')
			const back = this.returnFocus
			if (back && back !== document.body && typeof back.focus === 'function') {
				setTimeout(() => back.isConnected && back.focus(), 0)
			}
		},
	},
}
</script>
