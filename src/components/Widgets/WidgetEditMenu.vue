<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<!--
	WidgetEditMenu — the three-dot menu a widget shows in edit mode (board
	LpEdit): Edit widget, Move, "Who sees this widget?", Read confirmation…,
	Duplicate, Create embed token and Remove widget, from the one action list
	the right-click menu uses too (utils/widgetMenuActions.js, #3858). Tiles use it too, with their own labels. Create embed token
	is an edit-mode action only (REQ-WDG-050, review 27 Nov item 21).
	The same look and test ids as nc-vue's CnWidgetEditCog, which offers no
	room for a third item; "Who sees this widget?" is here so the rules
	dialog is reachable by keyboard and not only by right-click
	(conditional-visibility-editor REQ-CVUI-007).
-->

<template>
	<NcActions
		:aria-label="menuLabel"
		:forceMenu="true"
		placement="bottom-end"
		variant="tertiary"
		class="widget-edit-menu"
		data-testid="cn-widget-edit-cog"
		@click.stop>
		<template #icon>
			<DotsVertical :size="20" />
		</template>
		<NcActionButton
			v-if="!hideEdit"
			:closeAfterClick="true"
			data-testid="cn-widget-edit-cog-edit"
			@click="$emit('edit')">
			<template #icon>
				<Pencil :size="20" />
			</template>
			{{ editLabel || widgetMenuLabel('edit') }}
		</NcActionButton>
		<!-- #3858: Move (the keyboard alternative to dragging) is in both
		     menus, not only behind a right-click. -->
		<NcActionButton
			v-if="showMove"
			:closeAfterClick="true"
			data-testid="widget-move"
			@click="$emit('move')">
			<template #icon>
				<CursorMove :size="20" />
			</template>
			{{ widgetMenuLabel('move') }}
		</NcActionButton>
		<NcActionButton
			v-if="showWhoSees"
			:closeAfterClick="true"
			data-testid="widget-who-sees"
			@click="$emit('whoSees')">
			<template #icon>
				<AccountEye :size="20" />
			</template>
			{{ widgetMenuLabel('whoSees') }}
		</NcActionButton>
		<NcActionButton
			v-if="showReadConfirmation"
			:closeAfterClick="true"
			data-testid="widget-read-confirmation"
			@click="$emit('readConfirmation')">
			<template #icon>
				<CheckDecagramOutline :size="20" />
			</template>
			{{ widgetMenuLabel('readConfirmation') }}
		</NcActionButton>
		<!-- REQ-WDG-050: Duplicate places a copy below the other widgets. -->
		<NcActionButton
			v-if="!hideDuplicate"
			:closeAfterClick="true"
			data-testid="widget-duplicate"
			@click="$emit('duplicate')">
			<template #icon>
				<ContentCopy :size="20" />
			</template>
			{{ widgetMenuLabel('duplicate') }}
		</NcActionButton>
		<!-- REQ-WDG-050: only for people who may create embed tokens (the host
		     passes a link), disabled for a widget that is not saved yet. With
		     unsaved changes it is a button: the host asks to save first. -->
		<NcActionButton
			v-if="embedHref !== '' && !embedDisabled && embedAsksFirst"
			:closeAfterClick="true"
			data-testid="widget-create-embed-token"
			@click="$emit('embed', embedHref)">
			<template #icon>
				<CodeTags :size="20" />
			</template>
			{{ widgetMenuLabel('embed') }}
		</NcActionButton>
		<NcActionLink
			v-else-if="embedHref !== '' && !embedDisabled"
			:href="embedHref"
			data-testid="widget-create-embed-token">
			<template #icon>
				<CodeTags :size="20" />
			</template>
			{{ widgetMenuLabel('embed') }}
		</NcActionLink>
		<NcActionButton
			v-else-if="embedHref !== ''"
			:disabled="true"
			data-testid="widget-create-embed-token">
			<template #icon>
				<CodeTags :size="20" />
			</template>
			{{ widgetMenuLabel('embed') }}
		</NcActionButton>
		<NcActionSeparator v-if="!removeLocked" />
		<NcActionButton
			v-if="!removeLocked"
			:closeAfterClick="true"
			class="widget-edit-menu__remove"
			data-testid="cn-widget-edit-cog-delete"
			@click="$emit('remove')">
			<template #icon>
				<Delete :size="20" />
			</template>
			{{ deleteLabel || widgetMenuLabel('remove') }}
		</NcActionButton>
		<NcActionText v-if="note !== ''" data-testid="widget-menu-note">
			<template #icon>
				<LockOutline :size="20" />
			</template>
			{{ note }}
		</NcActionText>
	</NcActions>
</template>

<script>
import { NcActionButton, NcActions } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import { NcActionLink, NcActionSeparator, NcActionText } from '@nextcloud/vue'
import AccountEye from 'vue-material-design-icons/AccountEye.vue'
import CheckDecagramOutline from 'vue-material-design-icons/CheckDecagramOutline.vue'
import CodeTags from 'vue-material-design-icons/CodeTags.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import CursorMove from 'vue-material-design-icons/CursorMove.vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import DotsVertical from 'vue-material-design-icons/DotsVertical.vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import { widgetMenuLabel } from '../../utils/widgetMenuActions.js'

export default {
	name: 'WidgetEditMenu',

	components: {
		AccountEye,
		CheckDecagramOutline,
		CodeTags,
		ContentCopy,
		CursorMove,
		Delete,
		DotsVertical,
		LockOutline,
		NcActionButton,
		NcActionLink,
		NcActionSeparator,
		NcActionText,
		NcActions,
		Pencil,
	},

	props: {
		/** Accessible name of the menu. */
		menuLabel: {
			type: String,
			default: 'Widget menu',
		},

		/** Leaves Delete out, for a widget the user may not remove. */
		removeLocked: {
			type: Boolean,
			default: false,
		},

		/** Leaves the edit item out, for a widget with no form here. */
		hideEdit: {
			type: Boolean,
			default: false,
		},

		/** Label of the edit item; '' keeps "Edit widget". */
		editLabel: {
			type: String,
			default: '',
		},

		/** Label of the delete item; '' keeps "Remove widget". */
		deleteLabel: {
			type: String,
			default: '',
		},

		/** Leaves Duplicate out, for a widget a dashboard has only once. */
		hideDuplicate: {
			type: Boolean,
			default: false,
		},

		/** A line under the items saying why some are missing; '' for none. */
		note: {
			type: String,
			default: '',
		},

		/** Offers Move, the keyboard move panel (#3858; host must handle `move`). */
		showMove: {
			type: Boolean,
			default: false,
		},

		/** Offers "Read confirmation…" (#3858; host must handle `readConfirmation`). */
		showReadConfirmation: {
			type: Boolean,
			default: false,
		},

		/** Offers "Who sees this widget?" (REQ-CVUI-007). */
		showWhoSees: {
			type: Boolean,
			default: true,
		},

		/**
		 * The admin link that creates an embed token for this widget
		 * (REQ-WDG-050); '' when the person may not create one.
		 */
		embedHref: {
			type: String,
			default: '',
		},

		/** Shows Create embed token disabled, for a widget not saved yet. */
		embedDisabled: {
			type: Boolean,
			default: false,
		},

		/**
		 * The draft has unsaved changes: Create embed token emits `embed`
		 * with its link, so the host asks to save first (REQ-EDIT-003).
		 */
		embedAsksFirst: {
			type: Boolean,
			default: false,
		},
	},

	emits: [
		'edit',
		'move',
		'whoSees',
		'readConfirmation',
		'duplicate',
		'embed',
		'remove',
	],

	methods: {
		t,
		widgetMenuLabel,
	},
}
</script>

<style scoped>
/* The white rounded button of the widget chrome, as CnWidgetEditCog draws it,
   so the menu reads on any widget background. */
.widget-edit-menu :deep(.action-item__menutoggle),
.widget-edit-menu :deep(.button-vue) {
	background-color: var(--color-main-background) !important;
	border: 1px solid var(--color-border) !important;
	border-radius: var(--border-radius, 8px) !important;
	box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08);
	color: var(--color-main-text) !important;
}

.widget-edit-menu :deep(.action-item__menutoggle:hover),
.widget-edit-menu :deep(.button-vue:hover) {
	background-color: var(--color-background-hover) !important;
}
</style>

<style>
/* Board LpEdit: Remove sits apart, below a line, in the error colour. The menu
   is teleported out of this component, so this block is not scoped. */
.widget-edit-menu__remove .action-button,
.widget-edit-menu__remove .action-button__text {
	color: var(--color-error-text, var(--color-error)) !important;
}
</style>
