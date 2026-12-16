<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- #3469: the card title comes from the CnSettingsSection around it;
	     labels sit above their fields as on the other General cards. -->
	<section class="footer-settings" data-testid="admin-footer-settings">
		<p class="footer-settings__hint">
			{{ t('launchpad', 'Shown under every dashboard.') }}
		</p>
		<div class="footer-settings__row">
			<div class="footer-settings__field">
				<label
					class="footer-settings__label"
					for="launchpad-admin-footer-contact">
					{{ t('launchpad', 'Contact') }}
				</label>
				<NcTextField
					id="launchpad-admin-footer-contact"
					:modelValue="form.contact"
					:label="t('launchpad', 'Contact')"
					:labelOutside="true"
					:disabled="loading || saving"
					data-testid="admin-footer-contact"
					@update:modelValue="form.contact = $event" />
			</div>
			<div class="footer-settings__field">
				<label
					class="footer-settings__label"
					for="launchpad-admin-footer-email">
					{{ t('launchpad', 'E-mail') }}
				</label>
				<NcTextField
					id="launchpad-admin-footer-email"
					:modelValue="form.email"
					:label="t('launchpad', 'E-mail')"
					:labelOutside="true"
					:disabled="loading || saving"
					data-testid="admin-footer-email"
					@update:modelValue="form.email = $event" />
			</div>
		</div>
		<div class="footer-settings__field">
			<label class="footer-settings__label" for="launchpad-admin-footer-links">
				{{ t('launchpad', 'Links in the footer') }}
			</label>
			<textarea
				id="launchpad-admin-footer-links"
				v-model="form.links"
				class="footer-settings__links"
				data-testid="admin-footer-links"
				rows="3"
				:placeholder="t('launchpad', 'One link per line: Label | https://…')"
				:disabled="loading || saving" />
		</div>
		<div class="footer-settings__field">
			<label
				class="footer-settings__label"
				for="launchpad-admin-footer-disclaimer">
				{{ t('launchpad', 'Disclaimer (optional)') }}
			</label>
			<NcTextField
				id="launchpad-admin-footer-disclaimer"
				:modelValue="form.disclaimer"
				:label="t('launchpad', 'Disclaimer (optional)')"
				:labelOutside="true"
				:disabled="loading || saving"
				data-testid="admin-footer-disclaimer"
				@update:modelValue="form.disclaimer = $event" />
		</div>
		<p
			v-if="preview !== ''"
			class="footer-settings__preview"
			data-testid="admin-footer-preview">
			{{ t('launchpad', 'Preview: {footer}.', { footer: preview }) }}
		</p>
		<p
			v-if="htmlFooter"
			class="footer-settings__hint"
			data-testid="admin-footer-html-note">
			{{
				t(
					'launchpad',
					'An HTML footer is set and is shown instead of these fields.',
				)
			}}
		</p>
		<AdminCardSave
			testid="admin-footer-save"
			:disabled="loading || saving"
			@save="save" />
	</section>
</template>

<script>
import { NcTextField } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import AdminCardSave from './AdminCardSave.vue'
import { api } from '../../services/api.js'
import {
	footerConfigFromForm,
	footerFormFromConfig,
	footerHasContent,
	footerPreview,
	footerSettingsState,
} from '../../utils/footerForm.js'
import { logger } from '../../utils/logger.js'
import { saveWithNotice } from '../../utils/saveWithNotice.js'

/**
 * FooterSettings — the Footer card of board LpBeheerNavigatie: the contact
 * line, an e-mail address, the footer links and a disclaimer, with the
 * board's one-line preview. Stored as the structured footer config
 * (REQ-FTR-003, inline layout); an empty form switches the footer off
 * (REQ-FTR-001). An HTML footer, when one is set, keeps precedence and is
 * not touched.
 *
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-003-structured-mode-form-based-configuration
 */
export default {
	name: 'FooterSettings',

	components: { AdminCardSave, NcTextField },

	data() {
		return {
			form: footerFormFromConfig(null),
			stored: null,
			htmlFooter: false,
			loading: true,
			saving: false,
		}
	},

	computed: {
		/**
		 * The board's preview line for what the form holds.
		 *
		 * @return {string} The preview.
		 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-004-footer-rendering--global-content
		 */
		preview() {
			return footerPreview(footerConfigFromForm(this.form, this.stored))
		},
	},

	/** @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-003-structured-mode-form-based-configuration */
	async mounted() {
		try {
			const { data } = await api.getFooterSettings()
			const state = footerSettingsState(data)
			this.stored = state.stored
			this.htmlFooter = state.htmlFooter
			this.form = footerFormFromConfig(this.stored)
		} catch (error) {
			logger.error('Failed to load the footer settings', error)
		} finally {
			this.loading = false
		}
	},

	methods: {
		t,

		/**
		 * Store the form as the footer config, and switch the footer on when
		 * it has content, off when it is empty.
		 *
		 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-003-structured-mode-form-based-configuration
		 */
		async save() {
			const footerConfig = footerConfigFromForm(this.form, this.stored)
			this.saving = true
			await saveWithNotice(async () => {
				await api.updateFooterSettings({
					footerConfig,
					footerEnabled: footerHasContent(footerConfig),
				})
				this.stored = footerConfig
				this.form = footerFormFromConfig(footerConfig)
			}, 'Failed to save the footer settings')
			this.saving = false
		},
	},
}
</script>

<style scoped>
.footer-settings {
	display: flex;
	flex-direction: column;
	gap: 10px;
}

.footer-settings__hint,
.footer-settings__preview {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.footer-settings__row {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
}

.footer-settings__row > * {
	flex: 1 1 220px;
	min-width: 0;
}

.footer-settings__field {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.footer-settings__label {
	display: block;
	font-weight: bold;
}

.footer-settings__links {
	width: 100%;
	box-sizing: border-box;
	font-family: inherit;
}
</style>
