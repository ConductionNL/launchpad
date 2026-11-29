<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- The frame of the tile form inside Add widget: the form, then the
	     footer row the dialog shell draws when the form runs on its own,
	     so both frames take the same two slots (REVIEW-LAUNCHPAD 37). -->
	<div>
		<slot />
		<slot name="actions" />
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
}
</script>
