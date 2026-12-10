<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- The frame of the tile form inside Add widget: the form, then the
	     footer row the dialog shell draws when the form runs on its own,
	     so both frames take the same two slots (REVIEW-LAUNCHPAD 37). With
	     `actionsTo` the footer row goes into the host window's footer, so
	     Cancel and Save stay in view while the form scrolls (#3497). -->
	<div>
		<slot />
		<Teleport defer :to="actionsTo || 'body'" :disabled="!actionsTo">
			<slot name="actions" />
		</Teleport>
	</div>
</template>

<script>
/**
 * The plain block TileEditor draws in place of the dialog shell when it
 * is embedded in Add widget.
 *
 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
 */
export default {
	name: 'TileEditorBlock',

	props: {
		/** A selector of the host window's footer to draw Cancel and Save in; empty draws them under the form. */
		actionsTo: { type: String, default: '' },
	},
}
</script>
