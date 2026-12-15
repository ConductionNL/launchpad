<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<!--
	TemplateEditorModal — admin create/edit form for a dashboard template
	(admin-templates spec).

	Extracted from `TemplatesPage.vue`, where the same markup was written
	inline. The modal owns the whole editing transaction: it seeds its own
	working copy from the `template` prop each time it opens, validates and
	persists it, and reports back with `saved` so the list can reload. The
	parent keeps nothing but the open/close state, so the form can never be
	left half-edited in the page's own data.
-->

<template>
	<!--
		In the dialog shell (CnDialog): the title is the dialog's accessible
		name with the close button in line, the fields are the body and the
		footer reads Cancel, then Save (REVIEW-LAUNCHPAD 37, dialog-shell 3.3).
		`data-testid` falls through to the dialog element, so it holds the
		title and the footer as well as the fields.
	-->
	<CnDialog
		v-if="open"
		:name="title"
		size="large"
		data-testid="admin-template-editor"
		@closing="$emit('close')"
		@update:open="onOpenChange">
		<div class="launchpad-admin__modal">
			<!--
				The visible text moves from a bare `<label>` onto
				NcTextField's own `label` prop.

				A `<label>` with no `for` (and not wrapping the field) is
				not associated with anything — it renders as text, and a
				screen reader announces the field with no name at all.
				NcTextField renders the label against the `<input>` it
				owns, which is the association the markup was reaching
				for. The placeholder stays as the example value it always
				was; it is not a substitute for a name, because it
				disappears as soon as the field has content.
			-->
			<div class="launchpad-admin__field">
				<NcTextField
					v-model="form.name"
					:label="t('launchpad', 'Template name')"
					:placeholder="t('launchpad', 'My template')" />
			</div>

			<div class="launchpad-admin__field">
				<NcTextField
					v-model="form.description"
					:label="t('launchpad', 'Description')"
					:placeholder="t('launchpad', 'Optional description')" />
			</div>

			<div class="launchpad-admin__field">
				<NcSelect
					v-model="form.targetGroups"
					class="launchpad-admin__target-groups"
					:options="availableGroups"
					:multiple="true"
					:inputLabel="t('launchpad', 'Target groups')"
					:placeholder="
						t('launchpad', 'Select groups (leave empty for all users)')
					" />
			</div>

			<div class="launchpad-admin__field">
				<NcSelect
					v-model="form.permissionLevel"
					:inputLabel="t('launchpad', 'Permission level')"
					:options="permissionOptions"
					label="label"
					trackBy="id"
					:clearable="false" />
			</div>

			<NcCheckboxRadioSwitch v-model="form.isDefault">
				{{ t('launchpad', 'Set as default template') }}
			</NcCheckboxRadioSwitch>
		</div>
		<template #actions>
			<NcButton
				variant="secondary"
				data-cn-dialog-cancel
				@click="$emit('close')">
				{{ t('launchpad', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" @click="saveTemplate">
				{{ t('launchpad', 'Save') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import {
	CnDialog,
	NcButton,
	NcCheckboxRadioSwitch,
	NcSelect,
	NcTextField,
} from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import { FLAG_PROP, NULLABLE_OBJECT_PROP } from '../constants/propDefinitions.js'
import { api } from '../services/api.js'
import { logger } from '../utils/logger.js'

/**
 * A blank template form — the shape the create path starts from.
 *
 * @return {object} An empty working copy; `permissionLevel` is filled in by
 *   the caller because it is one of the localised option objects.
 */
function blankForm() {
	return {
		id: null,
		name: '',
		description: '',
		targetGroups: [],
		permissionLevel: null,
		isDefault: false,
	}
}

export default {
	name: 'TemplateEditorModal',

	components: {
		NcButton,
		NcSelect,
		NcTextField,
		NcCheckboxRadioSwitch,
		CnDialog,
	},

	props: {
		/** Visibility toggle owned by the parent page. */
		open: FLAG_PROP,

		/**
		 * The template to edit, or `null` to open a blank create form.
		 */
		template: NULLABLE_OBJECT_PROP,
	},

	emits: ['close', 'saved'],

	data() {
		return {
			form: blankForm(),
			availableGroups: [],
			permissionOptions: [
				{ id: 'view_only', label: t('launchpad', 'View only') },
				{ id: 'add_only', label: t('launchpad', 'Add only') },
				{ id: 'full', label: t('launchpad', 'Full customization') },
			],
		}
	},

	computed: {
		/**
		 * The dialog title: Edit for a stored template, Create for a new one.
		 *
		 * @return {string}
		 * @spec openspec/specs/admin-templates/spec.md
		 */
		title() {
			return this.isEdit
				? t('launchpad', 'Edit template')
				: t('launchpad', 'Create template')
		},

		/**
		 * Whether the modal is editing an existing template rather than
		 * creating one.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/admin-templates/spec.md
		 */
		isEdit() {
			return Boolean(this.form.id)
		},
	},

	watch: {
		open: {
			immediate: true,
			/**
			 * Re-seed the working copy every time the modal opens, so a
			 * cancelled edit never leaks into the next one.
			 *
			 * @param {boolean} isOpen Whether the modal is now open.
			 * @spec openspec/specs/admin-templates/spec.md
			 */
			handler(isOpen) {
				if (isOpen) {
					this.seedForm()
					this.loadGroups()
				}
			},
		},

		/** @spec openspec/specs/admin-templates/spec.md */
		template() {
			if (this.open) {
				this.seedForm()
			}
		},
	},

	methods: {
		/**
		 * Close when the dialog shell reports it closed (Escape, backdrop or
		 * its close button).
		 *
		 * @param {boolean} open Whether the shell wants to be open.
		 * @return {void}
		 * @spec openspec/specs/admin-templates/spec.md
		 */
		onOpenChange(open) {
			if (!open) {
				this.$emit('close')
			}
		},

		t,

		/**
		 * Load the Nextcloud group ids the target groups field offers, once.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-templates/spec.md
		 */
		async loadGroups() {
			if (this.availableGroups.length > 0) {
				return
			}
			try {
				const { data } = await api.getAdminGroups()
				this.availableGroups = [
					...(data?.active || []),
					...(data?.inactive || []),
				]
			} catch (error) {
				logger.error('Failed to load groups:', error)
			}
		},

		/**
		 * Build the working copy from the `template` prop.
		 *
		 * @spec openspec/specs/admin-templates/spec.md
		 */
		seedForm() {
			const defaultPermission = this.permissionOptions[1]

			if (this.template === null) {
				this.form = { ...blankForm(), permissionLevel: defaultPermission }
				return
			}

			this.form = {
				...this.template,
				permissionLevel:
					this.permissionOptions.find(
						(p) => p.id === this.template.permissionLevel,
					) || defaultPermission,
			}
		},

		/**
		 * Persist the working copy — update when it carries an id, create
		 * otherwise — and tell the parent to reload its list.
		 *
		 * @spec openspec/specs/admin-templates/spec.md
		 */
		async saveTemplate() {
			try {
				const data = {
					name: this.form.name,
					description: this.form.description,
					targetGroups: this.form.targetGroups,
					permissionLevel: this.form.permissionLevel?.id,
					isDefault: this.form.isDefault,
				}

				if (this.form.id) {
					await api.updateAdminTemplate(this.form.id, data)
				} else {
					await api.createAdminTemplate(data)
				}

				this.$emit('saved')
			} catch (error) {
				logger.error('Failed to save template:', error)
			}
		},
	},
}
</script>

<style scoped>
.launchpad-admin__field {
	margin-bottom: 16px;
}

.launchpad-admin__field label {
	display: block;
	margin-bottom: 4px;
	font-weight: 500;
}

.launchpad-admin__target-groups {
	width: 100%;
}
</style>
