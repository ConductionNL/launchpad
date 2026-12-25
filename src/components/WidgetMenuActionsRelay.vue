<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<!--
	WidgetMenuActionsRelay — hands the actions a widget offers for the card's
	⋯ menu (nc-vue `cnWidgetMenuActions`, such as an object list's Add with
	`content.addPlacement: "menu"`) up to Launchpad's reader menu, which sits
	outside CnWidgetWrapper's own (hidden) menu.
-->

<template>
	<slot />
</template>

<script>
/**
 * Relays `cnWidgetMenuActions` from the widget inside to the host as a
 * `change` event carrying `[{ key, label, icon?, run }]`.
 *
 * @spec openspec/changes/widget-menu-board-order/specs/widgets/spec.md
 */
export default {
	name: 'WidgetMenuActionsRelay',

	/**
	 * Provides `cnWidgetMenuActions` to the widget inside.
	 *
	 * @return {object}
	 * @spec openspec/changes/widget-menu-board-order/specs/widgets/spec.md
	 */
	provide() {
		return {
			cnWidgetMenuActions: (list) => {
				this.$emit('change', Array.isArray(list) ? list : [])
			},
		}
	},

	emits: ['change'],
}
</script>
