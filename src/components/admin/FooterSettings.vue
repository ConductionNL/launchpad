<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<section class="footer-settings" data-testid="admin-footer-settings">
		<h3>{{ t('launchpad', 'Footer') }}</h3>
		<p class="footer-settings__hint">
			{{ t('launchpad', 'Shown under every dashboard.') }}
		</p>
		<div class="footer-settings__row">
			<NcTextField
				:modelValue="form.contact"
				:label="t('launchpad', 'Contact')"
				:disabled="loading || saving"
				data-testid="admin-footer-contact"
				@update:modelValue="form.contact = $event" />
			<NcTextField
				:modelValue="form.email"
				:label="t('launchpad', 'E-mail')"
				:disabled="loading || saving"
				data-testid="admin-footer-email"
				@update:modelValue="form.email = $event" />
		</div>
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
		<NcTextField
			:modelValue="form.disclaimer"
			:label="t('launchpad', 'Disclaimer (optional)')"
			:disabled="loading || saving"
			data-testid="admin-footer-disclaimer"
			@update:modelValue="form.disclaimer = $event" />
		<p v-if="preview !== ''" class="footer-settings__preview" data-testid="admin-footer-preview">
			{{ t('launchpad', 'Preview: {footer}.', { footer: preview }) }}
		</p>
		<p v-if="htmlFooter" class="footer-settings__hint" data-testid="admin-footer-html-note">
			{{ t('launchpad', 'An HTML footer is set and is shown instead of these fields.') }}
		</p>
		<div class="footer-settings__actions">
			<NcButton
				variant="primary"
				data-testid="admin-footer-save"
				:disabled="loading || saving"
				@click="save">
				{{ t('launchpad', 'Save') }}
			</NcButton>
		</div>
	</section>
</template>

<script>
import { NcButton, NcTextField } from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { api } from '../../services/api.js'
import { footerConfigFromForm, footerFormFromConfig, footerHasContent, footerPreview } from '../../utils/footerForm.js'
import { logger } from '../../utils/logger.js'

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

	components: { NcButton, NcTextField },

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
			const settings = data?.data ?? data ?? {}
			this.stored = settings.footerConfig && typeof settings.footerConfig === 'object' ? settings.footerConfig : null
			this.form = footerFormFromConfig(this.stored)
			this.htmlFooter = typeof settings.footerHtml === 'string' ? settings.footerHtml.trim() !== '' : Boolean(settings.footerHtml && Object.keys(settings.footerHtml).length)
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
			try {
				await api.updateFooterSettings({ footerConfig, footerEnabled: footerHasContent(footerConfig) })
				this.stored = footerConfig
				this.form = footerFormFromConfig(footerConfig)
				showSuccess(t('launchpad', 'Settings saved'))
			} catch (error) {
				logger.error('Failed to save the footer settings', error)
				showError(t('launchpad', 'The settings could not be saved'))
			} finally {
				this.saving = false
			}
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

.footer-settings__label {
	font-weight: 600;
}

.footer-settings__links {
	width: 100%;
	box-sizing: border-box;
	font-family: inherit;
}

.footer-settings__actions {
	display: flex;
	justify-content: flex-end;
	gap: 10px;
}
</style>
