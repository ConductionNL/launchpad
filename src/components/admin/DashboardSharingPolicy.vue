<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnSettingsSection
		:name="t('launchpad', 'Who may share, and with whom')"
		:description="
			t(
				'launchpad',
				'Set the default permission level applied to new shares and the groups every dashboard is automatically shared with.',
			)
		"
		class="sharing-policy"
		data-test="dashboard-sharing-policy">
		<div class="sharing-policy__field">
			<NcSelect
				v-model="defaultPermission"
				:inputLabel="t('launchpad', 'Default share permission level')"
				:options="permissionOptions"
				label="label"
				trackBy="id"
				:clearable="false"
				data-test="sharing-policy-permission" />
		</div>

		<div class="sharing-policy__field">
			<label class="sharing-policy__label">
				{{ t('launchpad', 'Forced share groups') }}
			</label>
			<NcSelectTags
				v-model="forcedGroups"
				:options="groups"
				:multiple="true"
				:aria-label-combobox="t('launchpad', 'Forced share groups')"
				:placeholder="t('launchpad', 'Select groups (leave empty for none)')"
				data-test="sharing-policy-forced-groups" />
			<p class="sharing-policy__hint">
				{{
					t(
						'launchpad',
						'Members of these groups always receive every newly created dashboard.',
					)
				}}
			</p>
		</div>

		<!-- REQ-SHARE-015 (board LpAdminSharing): Everyone, Only these groups or Nobody. -->
		<fieldset
			class="sharing-policy__field sharing-policy__choices"
			data-test="sharing-policy-allowed">
			<legend class="sharing-policy__label">
				{{ t('launchpad', 'Sharing allowed for') }}
			</legend>
			<NcCheckboxRadioSwitch
				v-for="choice in allowedChoices"
				:key="choice.id"
				:modelValue="sharingAllowed"
				:value="choice.id"
				type="radio"
				name="launchpad-sharing-allowed"
				:data-test="`sharing-policy-allowed-choice-${choice.id}`"
				@update:modelValue="sharingAllowed = $event">
				{{ choice.label }}
			</NcCheckboxRadioSwitch>
		</fieldset>

		<div v-if="sharingAllowed === 'groups'" class="sharing-policy__field">
			<label class="sharing-policy__label">
				{{ t('launchpad', 'Groups that may share') }}
			</label>
			<NcSelectTags
				v-model="allowedGroups"
				:options="groups"
				:multiple="true"
				:aria-label-combobox="t('launchpad', 'Groups that may share')"
				:placeholder="t('launchpad', 'Select groups')"
				data-test="sharing-policy-allowed-groups" />
			<p class="sharing-policy__hint">
				{{
					t(
						'launchpad',
						'Only members of these groups can share their dashboards. Leave empty to let everyone share.',
					)
				}}
			</p>
		</div>

		<p
			v-if="sharingAllowed === 'none'"
			class="sharing-policy__hint"
			data-test="sharing-policy-nobody-hint">
			{{
				t(
					'launchpad',
					'Only administrators can share. Existing shares stay.',
				)
			}}
		</p>

		<!-- Board LpAdminSharing: "Share with" as two radios. -->
		<fieldset
			class="sharing-policy__field sharing-policy__choices"
			data-test="sharing-policy-recipient-scope">
			<legend class="sharing-policy__label">
				{{ t('launchpad', 'Share with') }}
			</legend>
			<NcCheckboxRadioSwitch
				v-for="choice in scopeOptions"
				:key="choice.id"
				:modelValue="recipientScope"
				:value="choice.id"
				type="radio"
				name="launchpad-sharing-recipient-scope"
				:data-test="`sharing-policy-recipient-scope-${choice.id}`"
				@update:modelValue="recipientScope = $event">
				{{ choice.label }}
			</NcCheckboxRadioSwitch>
		</fieldset>

		<div class="sharing-policy__field">
			<NcCheckboxRadioSwitch
				:modelValue="publicLinksAllowed"
				type="switch"
				data-test="sharing-policy-public-links"
				@update:modelValue="publicLinksAllowed = $event === true">
				{{ t('launchpad', 'Allow public links') }}
			</NcCheckboxRadioSwitch>
			<p class="sharing-policy__hint">
				{{
					t(
						'launchpad',
						'Only for people who may share dashboards. A link always has an expiry date.',
					)
				}}
			</p>
		</div>
		<!-- REQ-ADM-037 / REQ-ASET-008: the card stores on its Save only. -->
		<AdminCardSave
			testid="sharing-policy-save"
			:disabled="!loaded || saving"
			@save="save" />
	</CnSettingsSection>
</template>

<script>
import {
	CnSettingsSection,
	NcCheckboxRadioSwitch,
	NcSelect,
	NcSelectTags,
} from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import AdminCardSave from './AdminCardSave.vue'
import { api } from '../../services/api.js'
import { logger } from '../../utils/logger.js'
import { saveWithNotice } from '../../utils/saveWithNotice.js'

const SCOPE_OPTIONS = [
	{ id: 'everyone', label: 'Everyone in the organisation' },
	{ id: 'shared-groups', label: 'Only their own groups' },
]

const ALLOWED_CHOICES = [
	{ id: 'everyone', label: 'Everyone' },
	{ id: 'groups', label: 'Only these groups' },
	{ id: 'none', label: 'Nobody' },
]

const PERMISSION_OPTIONS = [
	{ id: 'view_only', label: 'View only' },
	{ id: 'add_only', label: 'Add only' },
	{ id: 'full', label: 'Full customization' },
]

/**
 * DashboardSharingPolicy — org-wide sharing defaults for the admin
 * Beheer ▸ Sharing tab (dashboard-sharing spec). Reads / writes
 * `defaultSharePermissionLevel` and `forcedShareGroups` via the admin
 * settings API, and who may share and with whom: `sharingAllowedGroups`
 * (empty = everyone) and `sharingRecipientScope` (REQ-SHARE-014).
 */
export default {
	name: 'DashboardSharingPolicy',

	components: {
		AdminCardSave,
		CnSettingsSection,
		NcCheckboxRadioSwitch,
		NcSelect,
		NcSelectTags,
	},

	props: {
		/** Group ids offered in the forced-share-group picker. */
		groups: {
			type: Array,
			default: () => [],
		},
	},

	data() {
		return {
			permissionOptions: PERMISSION_OPTIONS.map((o) => ({
				id: o.id,
				label: t('launchpad', o.label),
			})),

			scopeOptions: SCOPE_OPTIONS.map((o) => ({
				id: o.id,
				label: t('launchpad', o.label),
			})),

			allowedChoices: ALLOWED_CHOICES.map((o) => ({
				id: o.id,
				label: t('launchpad', o.label),
			})),

			defaultPermission: null,
			forcedGroups: [],
			allowedGroups: [],
			recipientScope: null,
			sharingAllowed: 'everyone',
			publicLinksAllowed: true,
			loaded: false,
			saving: false,
		}
	},

	/** @spec openspec/specs/dashboard-sharing/spec.md */
	created() {
		this.defaultPermission = this.permissionOptions[1]
		this.recipientScope = 'everyone'
		this.load()
	},

	methods: {
		t,

		/** @spec openspec/specs/dashboard-sharing/spec.md */
		async load() {
			try {
				const { data } = await api.getAdminSettings()
				const settings = data?.data ?? data ?? {}
				const level = settings.defaultSharePermissionLevel
				this.defaultPermission =
					this.permissionOptions.find((o) => o.id === level)
					|| this.permissionOptions[1]
				this.forcedGroups = Array.isArray(settings.forcedShareGroups)
					? settings.forcedShareGroups
					: []
				this.allowedGroups = Array.isArray(settings.sharingAllowedGroups)
					? settings.sharingAllowedGroups
					: []
				this.recipientScope = SCOPE_OPTIONS.some(
					(o) => o.id === settings.sharingRecipientScope,
				)
					? settings.sharingRecipientScope
					: 'everyone'
				this.sharingAllowed = ALLOWED_CHOICES.some(
					(o) => o.id === settings.sharingAllowed,
				)
					? settings.sharingAllowed
					: this.allowedGroups.length > 0
						? 'groups'
						: 'everyone'
				this.publicLinksAllowed = settings.publicLinksAllowed !== false
			} catch (error) {
				logger.error('Failed to load sharing policy:', error)
			} finally {
				this.loaded = true
			}
		},

		/**
		 * Store the whole card on its Save (REQ-ADM-037): the share defaults
		 * and limits, who may share and the public link switch. Choosing
		 * Everyone clears the groups that may share.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		async save() {
			this.saving = true
			if (this.sharingAllowed === 'everyone') {
				this.allowedGroups = []
			}
			await saveWithNotice(async () => {
				await api.updateAdminSettings({
					defaultSharePermissionLevel: this.defaultPermission?.id,
					forcedShareGroups: this.forcedGroups,
					sharingAllowedGroups: this.allowedGroups,
					sharingRecipientScope: this.recipientScope,
				})
				await api.updateSharingPolicy({
					sharingAllowed: this.sharingAllowed,
					publicLinksAllowed: this.publicLinksAllowed === true,
				})
			}, 'Failed to save the sharing policy:')
			this.saving = false
		},
	},
}
</script>

<style scoped>
.sharing-policy__hint {
	color: var(--color-text-maxcontrast);
	margin-bottom: 16px;
}

.sharing-policy__field {
	margin-bottom: 16px;
}

.sharing-policy__choices {
	border: none;
	padding: 0;
}

.sharing-policy__label {
	display: block;
	margin-bottom: 4px;
	font-weight: 500;
}
</style>
