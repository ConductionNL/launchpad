<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="link-button-host">
		<!-- Rendering (single button + list modes) is delegated to the shared
		     @conduction/nextcloud-vue CnLinkButtonWidget. The two app-specific
		     action paths it can't own are handled here: `internal` actions go
		     through launchpad's useInternalActions registry, and `createFile`
		     opens the document-creation modal below. -->
		<CnLinkButtonWidget
			:content="content"
			:placement="placement"
			:isAdmin="isAdmin"
			:canEdit="canEdit"
			@internalAction="onInternalAction"
			@createFile="onCreateFile" />

		<!--
			The create-file dialog runs in the nc-vue dialog shell (CnDialog over
			NcDialog), so it has the shell's focus trap, Escape and backdrop
			close, its title as the accessible name and the shell's footer
			(REVIEW-LAUNCHPAD 37: no inline role="dialog" overlays). The
			`link-button-host__modal-*` classes stay as hooks for the e2e specs.
		-->
		<CnDialog
			v-if="modalOpen"
			:name="t('launchpad', 'Create Document')"
			:open="modalOpen"
			:noClose="isExecuting"
			data-testid="link-button-host-create-dialog"
			@update:open="onOpenChange"
			@closing="closeModal">
			<div class="link-button-host__modal">
				<label class="link-button-host__modal-label">
					{{ t('launchpad', 'File Name') }}
					<input
						ref="filenameInput"
						v-model="filenameDraft"
						type="text"
						class="link-button-host__modal-input"
						:placeholder="t('launchpad', 'Enter filename')"
						@keyup.enter="onCreateConfirm" />
				</label>
				<p class="link-button-host__modal-extension">
					.{{ pendingExtension }}
				</p>
				<p
					v-if="existingFileWarning"
					class="link-button-host__modal-warning"
					role="alert">
					{{
						t(
							'launchpad',
							'A file named {name} already exists. Choose Replace to overwrite it with an empty file, or change the name.',
							{ name: existingFileWarning },
						)
					}}
				</p>
			</div>
			<template #actions>
				<NcButton
					class="link-button-host__modal-cancel"
					variant="tertiary"
					:disabled="isExecuting"
					@click="closeModal">
					{{ t('launchpad', 'Cancel') }}
				</NcButton>
				<NcButton
					class="link-button-host__modal-create"
					variant="primary"
					:disabled="!canCreate || isExecuting"
					@click="onCreateConfirm">
					{{ createButtonLabel }}
				</NcButton>
			</template>
		</CnDialog>
	</div>
</template>

<script>
import { CnDialog, CnLinkButtonWidget, NcButton } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { useInternalActions } from '../../../composables/useInternalActions.js'
import { FLAG_PROP, OBJECT_PROP } from '../../../constants/propDefinitions.js'

// `@nextcloud/axios` / `@nextcloud/router` / `@nextcloud/dialogs` are loaded
// lazily inside `onCreateConfirm()` so the registry import graph doesn't drag
// in chunks vitest's css-no-op plugin can't transitively intercept.

/**
 * LinkButtonHost — the `link` widget renderer. Delegates all rendering to the
 * shared `CnLinkButtonWidget` and supplies launchpad's host-side behaviour for
 * the two action types the shared widget intentionally defers to the consumer:
 * `internal` (dispatched through the `useInternalActions` registry) and
 * `createFile` (a document-creation modal that POSTs to launchpad's endpoint).
 */
export default {
	name: 'LinkButtonHost',

	components: { CnDialog, CnLinkButtonWidget, NcButton },

	props: {
		/** The placement content blob (`{label, url, actionType, …}`). */
		content: OBJECT_PROP,

		/** The placement (carries `id`). */
		placement: OBJECT_PROP,

		/** Set with `canEdit` in edit mode, where the widget suppresses clicks. */
		isAdmin: FLAG_PROP,

		/** Set with `isAdmin` in edit mode, where the widget suppresses clicks. */
		canEdit: FLAG_PROP,
	},

	data() {
		return {
			modalOpen: false,
			filenameDraft: '',
			pendingExtension: '',
			isExecuting: false,
			// Full filename the server reported as existing; while it
			// matches the draft, Create becomes Replace (issue #712).
			existingFileWarning: '',
		}
	},

	computed: {
		/** Whether the Create button is enabled. */
		canCreate() {
			return this.filenameDraft.trim() !== ''
		},

		/**
		 * The filename that Create would write, extension included.
		 *
		 * @spec openspec/specs/link-button-widget/spec.md#requirement-req-lbn-003-createfile-flow
		 */
		pendingFilename() {
			const name = this.filenameDraft.trim()
			return this.pendingExtension === ''
				? name
				: `${name}.${this.pendingExtension}`
		},

		/**
		 * Whether the user has seen the warning for exactly this name.
		 *
		 * @spec openspec/specs/link-button-widget/spec.md#requirement-req-lbn-003-createfile-flow
		 */
		confirmsOverwrite() {
			return (
				this.existingFileWarning !== ''
				&& this.existingFileWarning === this.pendingFilename
			)
		},

		/**
		 * Create, Replace after the exists warning, or the busy label.
		 *
		 * @spec openspec/specs/link-button-widget/spec.md#requirement-req-lbn-003-createfile-flow
		 */
		createButtonLabel() {
			if (this.isExecuting) {
				return t('launchpad', 'Creating…')
			}
			return this.confirmsOverwrite
				? t('launchpad', 'Replace')
				: t('launchpad', 'Create')
		},
	},

	methods: {
		t,

		/**
		 * Dispatch an `internal` action through launchpad's registry.
		 *
		 * @param {string} actionId the registered action id.
		 * @return {void}
		 */
		onInternalAction(actionId) {
			const { invoke } = useInternalActions()
			invoke(actionId)
		},

		/**
		 * Open the create-file modal for the given extension token.
		 *
		 * @param {string} token the extension token (e.g. `docx`).
		 * @return {void}
		 * @spec openspec/specs/link-button-widget/spec.md#requirement-req-lbn-003-createfile-flow
		 */
		onCreateFile(token) {
			this.pendingExtension = String(token || '')
				.trim()
				.replace(/^\./, '')
				.toLowerCase()
			// REQ-LBN-003: prefill `document_<timestamp>` so an empty
			// submit never lands on a name the user did not choose.
			this.filenameDraft = `document_${Date.now()}`
			this.existingFileWarning = ''
			this.modalOpen = true
			this.$nextTick(() => {
				if (this.$refs.filenameInput) {
					this.$refs.filenameInput.focus()
				}
			})
		},

		/**
		 * Follow the dialog shell's open state: it reports `false` when the
		 * person closes it with Escape, the backdrop or its close button.
		 *
		 * @param {boolean} open Whether the shell wants to be open.
		 * @return {void}
		 * @spec openspec/specs/link-button-widget/spec.md#requirement-req-lbn-003-createfile-flow
		 */
		onOpenChange(open) {
			if (!open) {
				this.closeModal()
			}
		},

		/**
		 * Close the create-file dialog (no-op while a create is in flight).
		 *
		 * @return {void}
		 * @spec openspec/specs/link-button-widget/spec.md#requirement-req-lbn-003-createfile-flow
		 */
		closeModal() {
			if (this.isExecuting) {
				return
			}
			this.modalOpen = false
		},

		/**
		 * Create the document via launchpad's endpoint and open it.
		 *
		 * The first attempt sends `overwrite: false`. When the server answers
		 * 409 `file_exists`, the modal warns and Create becomes Replace; only
		 * that second, explicit click sends `overwrite: true` (issue #712,
		 * REQ-LBN-004 "UI must warn the user when overwriting").
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/link-button-widget/spec.md#requirement-req-lbn-004-server-side-file-creation-endpoint
		 */
		async onCreateConfirm() {
			if (!this.canCreate || this.isExecuting) {
				return
			}
			const filename = this.pendingFilename
			const overwrite = this.confirmsOverwrite

			this.isExecuting = true
			try {
				const [{ default: axios }, { generateUrl }, { showError }] =
					await Promise.all([
						import('@nextcloud/axios'),
						import('@nextcloud/router'),
						import('@nextcloud/dialogs'),
					])
				try {
					const response = await axios.post(
						generateUrl('/apps/launchpad/api/files/create'),
						{ filename, dir: '/', content: '', overwrite },
					)
					const data = response?.data
					if (
						data
						&& data.status === 'success'
						&& typeof data.url === 'string'
					) {
						window.open(data.url, '_blank')
						this.modalOpen = false
					} else {
						showError(t('launchpad', 'Failed to create document'))
					}
				} catch (error) {
					if (
						error?.response?.status === 409
						&& error.response.data?.error === 'file_exists'
					) {
						this.existingFileWarning = filename
						return
					}
					showError(t('launchpad', 'Failed to create document'))
				}
			} finally {
				this.isExecuting = false
			}
		},
	},
}
</script>

<style scoped>
.link-button-host {
	width: 100%;
	height: 100%;
}

.link-button-host__modal-warning {
	margin: 0 0 12px 0;
	color: var(--color-error-text, var(--color-error));
}

.link-button-host__modal-label {
	display: flex;
	flex-direction: column;
	gap: 6px;
	font-size: 13px;
}

.link-button-host__modal-input {
	padding: 6px 10px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	font-size: 14px;
	background: var(--color-main-background);
	color: var(--color-main-text);
}

.link-button-host__modal-extension {
	margin: 8px 0 12px 0;
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

</style>
