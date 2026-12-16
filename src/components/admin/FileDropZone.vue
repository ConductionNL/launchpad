<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="file-drop-zone"
		:class="{ 'file-drop-zone--dragging': dragging }"
		data-test="file-drop-zone"
		@dragover.prevent="dragging = true"
		@dragleave="dragging = false"
		@drop.prevent="onDrop">
		<div class="file-drop-zone__target">
			<Upload :size="48" class="file-drop-zone__icon" aria-hidden="true" />
			<p :id="textId" class="file-drop-zone__text">
				{{ text }}
			</p>
			<p
				v-if="file"
				class="file-drop-zone__name"
				data-test="file-drop-zone-name">
				{{ file.name }}
			</p>
		</div>
		<input
			:id="inputId"
			ref="input"
			type="file"
			class="file-drop-zone__input"
			tabindex="-1"
			aria-hidden="true"
			:accept="accept"
			:data-test="inputTest"
			@change="onChange" />
		<div class="file-drop-zone__actions">
			<NcButton
				variant="secondary"
				:aria-describedby="textId"
				data-test="file-drop-zone-choose"
				@click="$refs.input.click()">
				{{ t('launchpad', 'Choose file') }}
			</NcButton>
			<slot name="actions" />
		</div>
	</div>
</template>

<script>
import { t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import Upload from 'vue-material-design-icons/Upload.vue'

let uid = 0

/**
 * The import drop zone of board LpAdminMaintenance: an upload icon, the line
 * that says what to drop, and Choose file. Dropping or choosing a file emits
 * the File as `select` (REQ-ASET-027).
 */
export default {
	name: 'FileDropZone',

	components: {
		NcButton,
		Upload,
	},

	props: {
		text: {
			type: String,
			required: true,
		},

		accept: {
			type: String,
			default: '',
		},

		// Id and data-test of the native input, for a label or a test to find it.
		inputId: {
			type: String,
			default: null,
		},

		inputTest: {
			type: String,
			default: null,
		},
	},

	emits: ['select'],

	data() {
		uid += 1
		return {
			dragging: false,
			file: null,
			textId: `file-drop-zone-text-${uid}`,
		}
	},

	methods: {
		t,

		/**
		 * Take the first chosen file.
		 *
		 * @param {Event} event The change event of the native input.
		 * @spec openspec/changes/archive/2026-11-29-admin-board-differences/specs/admin-settings/spec.md
		 */
		onChange(event) {
			this.take(event.target?.files?.[0] ?? null)
		},

		/**
		 * Take the first dropped file.
		 *
		 * @param {DragEvent} event The drop event.
		 * @spec openspec/changes/archive/2026-11-29-admin-board-differences/specs/admin-settings/spec.md
		 */
		onDrop(event) {
			this.dragging = false
			this.take(event.dataTransfer?.files?.[0] ?? null)
		},

		/**
		 * Remember a file and hand it to the parent.
		 *
		 * @param {File|null} file The file, or null when none was chosen.
		 */
		take(file) {
			this.file = file
			this.$emit('select', file)
		},
	},
}
</script>

<style scoped>
/* #3471: the zone spans its card whatever the parent row aligns to, so
   both drop zones on Controls centre the same way. */
.file-drop-zone {
	display: flex;
	flex-direction: column;
	align-self: stretch;
	width: 100%;
	box-sizing: border-box;
	gap: 10px;
	border-radius: var(--border-radius-large, 8px);
}

.file-drop-zone--dragging {
	outline: 2px dashed var(--color-primary-element);
	outline-offset: 4px;
}

.file-drop-zone__target {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 8px;
	padding: 12px 0;
}

.file-drop-zone__icon {
	color: var(--color-text-maxcontrast);
}

/* #3471: the instruction is body text under the section title, not larger. */
.file-drop-zone__text {
	margin: 0;
	max-width: 60ch;
	font-size: var(--default-font-size, 15px);
	font-weight: normal;
	text-align: center;
}

.file-drop-zone__name {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.file-drop-zone__input {
	display: none;
}

.file-drop-zone__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
}
</style>
