<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		ref="window"
		class="title-configure-window"
		role="dialog"
		aria-modal="false"
		:aria-labelledby="headingId"
		:style="position"
		data-testid="title-configure-window"
		@keydown.esc.stop.prevent="$emit('cancel')">
		<strong :id="headingId" class="title-configure-window__heading">
			{{ t('launchpad', 'Configure title') }}
		</strong>
		<TitleWidgetForm
			:editingWidget="placement"
			@update:content="content = $event" />
		<div class="title-configure-window__actions">
			<NcButton
				variant="secondary"
				data-testid="title-configure-cancel"
				@click="$emit('cancel')">
				{{ t('launchpad', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				data-testid="title-configure-apply"
				@click="$emit('apply', content)">
				{{ t('launchpad', 'Apply') }}
			</NcButton>
		</div>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import TitleWidgetForm from './Renderers/TitleWidgetForm.vue'
import { titleContent } from '../../utils/titleWidget.js'

/** The window's width, as board LpTitleWidget draws it. */
export const TITLE_WINDOW_WIDTH = 360

/** The space kept free between the window and the viewport's edge. */
const EDGE = 16

/**
 * Where the window stands: under the title widget, its right edge on the
 * grid's right edge (board LpTitleWidget: columns 9 to 12, from row 3), kept
 * inside the viewport. Without an anchor it stands at the top right.
 *
 * @param {{top: number, bottom: number, left: number, right: number}|null} anchor The title widget's box.
 * @param {{left: number, right: number}|null} grid The grid's box.
 * @param {number} viewportWidth The viewport's width.
 * @return {{top: number, left: number}} The window's top-left corner, in viewport pixels.
 * @spec openspec/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
 */
export function titleWindowPosition(anchor, grid, viewportWidth) {
	const right = grid ? grid.right : anchor ? anchor.right : viewportWidth - EDGE
	const maxLeft = Math.max(EDGE, viewportWidth - TITLE_WINDOW_WIDTH - EDGE)
	const left = Math.min(Math.max(EDGE, right - TITLE_WINDOW_WIDTH), maxLeft)
	const top = anchor ? Math.max(EDGE, anchor.bottom - 6) : EDGE + 50
	return { top: Math.round(top), left: Math.round(left) }
}

let windowCount = 0

/**
 * TitleConfigureWindow: the title widget's "Configure title" window as board
 * LpTitleWidget draws it, a 360 px window anchored under the title instead of
 * the shared widget settings modal, holding the subline choice and Cancel /
 * Apply. Apply hands the title's content to the dashboard; Cancel and Escape
 * leave it as it was.
 *
 * @spec openspec/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
 */
export default {
	name: 'TitleConfigureWindow',

	components: { NcButton, TitleWidgetForm },

	props: {
		/** The title placement being configured. */
		placement: {
			type: Object,
			required: true,
		},

		/** The title widget's box on screen, or null. */
		anchor: {
			type: Object,
			default: null,
		},

		/** The grid's box on screen, or null. */
		grid: {
			type: Object,
			default: null,
		},
	},

	emits: ['apply', 'cancel'],

	data() {
		windowCount += 1
		return {
			content: titleContent(this.placement?.content),
			headingId: `title-configure-window-${windowCount}`,
		}
	},

	computed: {
		/**
		 * @return {object} The window's fixed position.
		 * @spec openspec/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		position() {
			const width = typeof window === 'undefined' ? 1440 : window.innerWidth
			const { top, left } = titleWindowPosition(this.anchor, this.grid, width)
			return {
				top: `${top}px`,
				left: `${left}px`,
				width: `${TITLE_WINDOW_WIDTH}px`,
			}
		},
	},

	/**
	 * @spec openspec/specs/dashboard-title-widget/spec.md
	 */
	mounted() {
		// Keyboard users land in the window, on the chosen subline.
		this.$nextTick(() => {
			const first = this.$refs.window?.querySelector(
				'input:checked, input, button',
			)
			first?.focus?.()
		})
	},

	methods: { t },
}
</script>

<style scoped>
.title-configure-window {
	position: fixed;
	z-index: 10010;
	box-sizing: border-box;
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding: 16px 18px;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 10px);
	box-shadow: 0 12px 32px rgba(27, 28, 29, 0.18);
	color: var(--color-main-text);
}

.title-configure-window__heading {
	font-size: 16px;
	font-weight: 700;
}

.title-configure-window__actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	margin-top: 4px;
}
</style>
