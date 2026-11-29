<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- REQ-WDG-051, board LpWidgetSlepen: while a card from Add widget is
	     dragged (or placed by keyboard, REQ-WDG-052), a dashed outline marks
	     the cells it would take, with what goes there and whether anything
	     moves. The layer covers the page so a drop anywhere is seen; a drop
	     outside the grid adds nothing. -->
	<div
		v-if="active"
		class="lp-drop-outline-layer"
		:class="{ 'lp-drop-outline-layer--keyboard': keyboard }"
		data-testid="drop-outline-layer"
		@dragenter.prevent
		@dragover.prevent="onDragOver"
		@dragleave="onDragLeave"
		@drop.prevent="onDrop">
		<div
			v-if="spot && box"
			class="lp-drop-outline"
			:style="outlineStyle"
			data-testid="drop-outline">
			<div class="lp-drop-outline__label">
				<strong class="lp-drop-outline__title">{{ t('launchpad', '{widget} goes here', { widget: title }) }}</strong>
				<span class="lp-drop-outline__line" data-testid="drop-outline-line">{{ line }}</span>
			</div>
		</div>
		<p v-if="keyboard" class="lp-drop-outline__hint" role="status">
			{{ t('launchpad', 'Arrow keys choose, Enter places, Esc goes back to the card.') }}
		</p>
	</div>
</template>

<script>
import { t } from '@nextcloud/l10n'
import { cellAt, isTaken, ROW_HEIGHT } from '../../utils/dropSpot.js'

/** The inset of a card inside its cells (CnDashboardGrid :margin="8"). */
const INSET = 8

/**
 * The line under the outline (board LpWidgetSlepen): where, how large, and
 * whether the widgets below move down.
 *
 * @param {{x: number, y: number, w: number, h: number}} spot The spot, 0-based.
 * @param {boolean} taken Whether other widgets hold some of its cells.
 * @return {string}
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 */
export function outlineLine(spot, taken) {
	const where = t('launchpad', 'Column {column}, row {row} · {width} wide, {height} high', {
		column: spot.x + 1,
		row: spot.y + 1,
		width: spot.w,
		height: spot.h,
	})
	return where + ' · ' + (taken ? t('launchpad', 'widgets below move down') : t('launchpad', 'nothing shifts'))
}

/**
 * DropOutline: the drop target and outline for a widget dragged out of Add
 * widget onto the dashboard grid, and the keyboard outline of Add at… >
 * Choose column and row. It reads the grid's box live, so a scrolled page
 * still drops on the cell under the pointer.
 *
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
 */
export default {
	name: 'DropOutline',

	props: {
		/** Whether a card is being dragged or placed by keyboard. */
		active: { type: Boolean, default: false },
		/** The widget's name, for "<widget> goes here". */
		title: { type: String, default: '' },
		/** The widget's size in cells. */
		size: { type: Object, default: () => ({ w: 4, h: 3 }) },
		/** The grid's column count. */
		columns: { type: Number, default: 12 },
		/** The dashboard's placements, to tell free cells from taken ones. */
		placements: { type: Array, default: () => [] },
		/** Answers the grid element (its box is read at every move). */
		gridElement: { type: Function, default: () => null },
		/** Keyboard mode: arrows move the outline, Enter places, Escape goes back. */
		keyboard: { type: Boolean, default: false },
		/** Where the keyboard outline starts. */
		start: { type: Object, default: null },
	},

	emits: ['drop', 'cancel'],

	/** @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051 */
	data() {
		return { spot: null, box: null }
	},

	computed: {
		/**
		 * @return {boolean} Whether the outlined cells are taken.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		taken() {
			return this.spot !== null && isTaken(this.spot, this.placements)
		},

		/**
		 * @return {string} The line under the outline.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		line() {
			return this.spot === null ? '' : outlineLine(this.spot, this.taken)
		},

		/**
		 * @return {object} The outline's place on the page, inside its cells.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		outlineStyle() {
			const columnWidth = this.box.width / Math.max(1, this.columns)
			return {
				left: `${this.box.left + this.spot.x * columnWidth + INSET}px`,
				top: `${this.box.top + this.spot.y * ROW_HEIGHT + INSET}px`,
				width: `${this.spot.w * columnWidth - 2 * INSET}px`,
				height: `${this.spot.h * ROW_HEIGHT - 2 * INSET}px`,
			}
		},
	},

	watch: {
		/**
		 * Start or stop: the keyboard outline starts at its spot and listens
		 * to the keys; leaving clears the outline.
		 *
		 * @param {boolean} on Whether the layer is active.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
		 */
		active(on) {
			this.sync(on)
		},
	},

	/** @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051 */
	mounted() {
		this.sync(this.active)
	},

	/** @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051 */
	beforeUnmount() {
		window.removeEventListener('keydown', this.onKey, true)
	},

	methods: {
		t,

		/**
		 * Listen for Escape (and the arrows in keyboard mode) while active.
		 *
		 * @param {boolean} on Whether the layer is active.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
		 */
		sync(on) {
			window.removeEventListener('keydown', this.onKey, true)
			this.spot = null
			this.box = null
			if (!on) {
				return
			}
			window.addEventListener('keydown', this.onKey, true)
			if (this.keyboard && this.start) {
				this.readBox()
				this.spot = { x: this.start.x, y: this.start.y, w: this.size.w, h: this.size.h }
			}
		},

		/**
		 * Read the grid's box now.
		 *
		 * @return {DOMRect|null}
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		readBox() {
			const grid = this.gridElement()
			this.box = grid ? grid.getBoundingClientRect() : null
			return this.box
		},

		/**
		 * Whether the pointer is over the grid.
		 *
		 * @param {DragEvent} event The pointer event.
		 * @return {boolean}
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		overGrid(event) {
			const box = this.box
			// Just under the last row counts too: that is where "Bottom" goes.
			return box !== null && event.clientX >= box.left && event.clientX <= box.right
				&& event.clientY >= box.top && event.clientY <= box.bottom + ROW_HEIGHT * this.size.h
		},

		/**
		 * Follow the pointer: the outline goes to the cell under it.
		 *
		 * @param {DragEvent} event The drag event.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		onDragOver(event) {
			if (event.dataTransfer) {
				event.dataTransfer.dropEffect = 'copy'
			}
			if (this.readBox() === null || !this.overGrid(event)) {
				this.spot = null
				return
			}
			const cell = cellAt(event, this.box, this.columns, this.size)
			this.spot = { ...cell, w: Math.min(this.size.w, this.columns), h: this.size.h }
		},

		/**
		 * Leaving the page hides the outline.
		 *
		 * @param {DragEvent} event The drag event.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		onDragLeave(event) {
			if (event.relatedTarget === null) {
				this.spot = null
			}
		},

		/**
		 * Drop: on the grid the widget goes to the outlined cells; anywhere
		 * else nothing is added.
		 *
		 * @param {DragEvent} event The drop event.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		onDrop(event) {
			this.onDragOver(event)
			this.finish()
		},

		/**
		 * Place at the outline, or cancel without one.
		 *
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		finish() {
			if (this.spot === null) {
				this.$emit('cancel')
				return
			}
			this.$emit('drop', { ...this.spot, makeRoom: this.taken })
		},

		/**
		 * Escape cancels; in keyboard mode the arrows move the outline a cell
		 * and Enter places it.
		 *
		 * @param {KeyboardEvent} event The key.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
		 */
		onKey(event) {
			if (event.key === 'Escape') {
				event.preventDefault()
				event.stopPropagation()
				this.$emit('cancel')
				return
			}
			if (!this.keyboard || this.spot === null) {
				return
			}
			const step = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key]
			if (step) {
				event.preventDefault()
				event.stopPropagation()
				const maxX = Math.max(0, this.columns - this.spot.w)
				this.spot = {
					...this.spot,
					x: Math.min(Math.max(0, this.spot.x + step[0]), maxX),
					y: Math.max(0, this.spot.y + step[1]),
				}
				this.readBox()
				return
			}
			if (event.key === 'Enter') {
				event.preventDefault()
				event.stopPropagation()
				this.finish()
			}
		},
	},
}
</script>

<style scoped>
.lp-drop-outline-layer {
	position: fixed;
	inset: 0;
	z-index: 10001;
}

/* By keyboard nothing is dragged; the page stays usable under the outline. */
.lp-drop-outline-layer--keyboard {
	pointer-events: none;
}

.lp-drop-outline {
	position: fixed;
	box-sizing: border-box;
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	justify-content: flex-end;
	padding: 12px 14px;
	border: 2px dashed var(--color-primary-element);
	border-radius: 12px;
	background: color-mix(in srgb, var(--color-primary-element-light) 70%, transparent);
	pointer-events: none;
}

/* Board LpWidgetSlepen: what goes there and the line, bottom left in the outline. */
.lp-drop-outline__label {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 4px;
	text-align: start;
}

.lp-drop-outline__title {
	color: var(--color-primary-element-light-text);
	font-size: 14px;
}

.lp-drop-outline__line {
	color: var(--color-main-text);
	font-size: 12px;
}

.lp-drop-outline__hint {
	position: fixed;
	inset-block-start: calc(var(--header-height, 50px) + 12px);
	inset-inline-start: 50%;
	margin: 0;
	padding: 8px 16px;
	border-radius: var(--border-radius-pill);
	background: var(--color-main-text);
	color: var(--color-main-background);
	transform: translateX(-50%);
}
</style>
