<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="languages-tab" data-testid="languages-tab">
		<p class="languages-tab__intro">
			{{
				t(
					'launchpad',
					'Readers see the dashboard in the language of their Nextcloud. When a text is not in that language, they see the primary language. Widget texts are translated in the window of each widget.',
				)
			}}
		</p>
		<p
			v-if="error"
			class="languages-tab__error"
			role="alert"
			data-testid="languages-error">
			{{ error }}
		</p>

		<ul class="languages-tab__list">
			<li
				v-for="variant in variants"
				:key="variant.languageCode"
				class="languages-tab__language"
				data-testid="language-row">
				<div class="languages-tab__head">
					<strong class="languages-tab__name">{{
						languageName(variant.languageCode)
					}}</strong>
					<span v-if="isPrimary(variant)" class="languages-tab__badge">{{
						t('launchpad', 'Primary language')
					}}</span>
					<span
						class="languages-tab__completeness"
						data-testid="language-completeness">
						<span
							v-if="!isPrimary(variant)"
							class="languages-tab__bar"
							aria-hidden="true">
							<span
								class="languages-tab__bar-fill"
								:style="{ width: completePercent(variant) + '%' }" />
						</span>
						{{ completeness(variant) }}
					</span>
				</div>
				<div class="languages-tab__fields">
					<NcTextField
						:modelValue="drafts[variant.languageCode]?.name ?? ''"
						:label="t('launchpad', 'Name')"
						:placeholder="
							isPrimary(variant) ? '' : primaryVariant?.name || ''
						"
						@update:modelValue="
							setDraft(variant.languageCode, 'name', $event)
						"
						@blur="save(variant)" />
					<NcTextField
						:modelValue="drafts[variant.languageCode]?.description ?? ''"
						:label="t('launchpad', 'Description')"
						:placeholder="
							isPrimary(variant)
								? ''
								: primaryVariant?.description || ''
						"
						@update:modelValue="
							setDraft(variant.languageCode, 'description', $event)
						"
						@blur="save(variant)" />
				</div>
				<div v-if="!isPrimary(variant)" class="languages-tab__actions">
					<NcButton
						variant="secondary"
						data-testid="language-make-primary"
						@click="makePrimary(variant)">
						{{ t('launchpad', 'Make primary language') }}
					</NcButton>
					<NcButton
						variant="tertiary"
						data-testid="language-delete"
						@click="removing = variant">
						{{ t('launchpad', 'Remove language') }}
					</NcButton>
				</div>
				<p v-if="!isPrimary(variant)" class="languages-tab__hint">
					{{
						t(
							'launchpad',
							'Removing also removes the {language} widget texts, after a confirmation.',
							{ language: languageName(variant.languageCode) },
						)
					}}
				</p>
			</li>
		</ul>

		<fieldset class="languages-tab__add">
			<legend>{{ t('launchpad', 'Add language') }}</legend>
			<div class="languages-tab__add-row">
				<NcSelect
					v-model="newLanguage"
					:inputLabel="t('launchpad', 'Language')"
					:options="languageOptions"
					label="name"
					trackBy="code" />
				<NcButton
					variant="primary"
					:disabled="!newLanguage"
					data-testid="language-add"
					@click="add">
					{{ t('launchpad', 'Add') }}
				</NcButton>
			</div>
			<p class="languages-tab__hint">
				{{
					t(
						'launchpad',
						'A new language starts empty: readers in that language see the primary language until you fill in the texts.',
					)
				}}
			</p>
		</fieldset>

		<CnConfirmDialog
			v-if="removing"
			:dialogTitle="
				t('launchpad', 'Remove {language}?', {
					language: languageName(removing.languageCode),
				})
			"
			:message="
				t(
					'launchpad',
					'The name, the description and every {language} widget text of this dashboard are removed. Readers in {language} then see the primary language.',
					{ language: languageName(removing.languageCode) },
				)
			"
			:confirmLabel="t('launchpad', 'Remove language')"
			variant="error"
			data-testid="language-remove-confirm"
			@confirm="remove(removing)"
			@close="removing = null" />
	</div>
</template>

<script>
import {
	CnConfirmDialog,
	NcButton,
	NcSelect,
	NcTextField,
} from '@conduction/nextcloud-vue'
import { getLanguage, t } from '@nextcloud/l10n'
import { LANGUAGE_CODES } from '../../../constants/languageCodes.js'
import { REQUIRED_TEXT_PROP } from '../../../constants/propDefinitions.js'
import { api } from '../../../services/api.js'

export { LANGUAGE_CODES }

/**
 * LanguagesTab: the dashboard's languages in the settings dialog, as board
 * LpDashboardSettings draws them. Each language has its name and
 * description and says how many widget texts it has; the primary is marked.
 * A new language starts empty; removing one also removes its widget texts,
 * after a confirmation. The widget texts themselves are edited in the widget
 * window, not here (REQ-WTL-006, REQ-LANGUI-001).
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-languages-tab-shows-how-complete-each-language-is-req-wtl-006
 */
export default {
	name: 'LanguagesTab',

	components: {
		CnConfirmDialog,
		NcButton,
		NcSelect,
		NcTextField,
	},

	props: {
		dashboardUuid: REQUIRED_TEXT_PROP,
	},

	/** @spec openspec/specs/dashboard-language-content/spec.md */
	data() {
		return {
			variants: [],
			drafts: {},
			newLanguage: null,
			removing: null,
			error: '',
		}
	},

	computed: {
		/**
		 * @return {Array<{code: string, name: string}>} Languages not yet used.
		 * @spec openspec/specs/dashboard-language-content/spec.md
		 */
		languageOptions() {
			const used = new Set(this.variants.map((v) => v.languageCode))
			return LANGUAGE_CODES.filter((code) => !used.has(code)).map((code) => ({
				code,
				name: this.languageName(code),
			}))
		},

		/**
		 * @return {object|null} The primary language's row.
		 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-languages-tab-shows-how-complete-each-language-is-req-wtl-006
		 */
		primaryVariant() {
			return this.variants.find((variant) => this.isPrimary(variant)) || null
		},
	},

	watch: {
		dashboardUuid: {
			immediate: true,
			/**
			 * Load the versions of the dashboard being edited.
			 *
			 * @spec openspec/specs/dashboard-language-content/spec.md
			 */
			handler() {
				this.load()
			},
		},
	},

	methods: {
		t,

		/**
		 * @param {string} code Language code.
		 * @return {string} The language's name in the viewer's language.
		 * @spec openspec/specs/dashboard-language-content/spec.md
		 */
		languageName(code) {
			try {
				return (
					new Intl.DisplayNames([getLanguage() || 'en'], {
						type: 'language',
					}).of(code) || code
				)
			} catch {
				return code
			}
		},

		/**
		 * How complete a language is: the primary has every text, another
		 * language "9 of 14 widget texts, 5 fall back to Dutch".
		 *
		 * @param {object} variant A language row with `textsFilled` and `textsTotal`.
		 * @return {string}
		 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-languages-tab-shows-how-complete-each-language-is-req-wtl-006
		 */
		completeness(variant) {
			const total = Number(variant.textsTotal) || 0
			const filled = Math.min(Number(variant.textsFilled) || 0, total)
			if (this.isPrimary(variant)) {
				return t('launchpad', 'All {total} widget texts filled', { total })
			}
			return t(
				'launchpad',
				'{filled} of {total} widget texts, {missing} fall back to {primary}',
				{
					filled,
					total,
					missing: total - filled,
					primary: this.languageName(
						this.primaryVariant?.languageCode || '',
					),
				},
			)
		},

		/**
		 * @param {object} variant A language row.
		 * @return {number} The share of its widget texts that is filled, 0 to 100.
		 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-languages-tab-shows-how-complete-each-language-is-req-wtl-006
		 */
		completePercent(variant) {
			const total = Number(variant.textsTotal) || 0
			return total === 0
				? 0
				: Math.round(
						(Math.min(Number(variant.textsFilled) || 0, total) / total)
							* 100,
					)
		},

		/**
		 * @param {object} variant A version.
		 * @return {boolean} Whether it is the primary one.
		 * @spec openspec/specs/dashboard-language-content/spec.md
		 */
		isPrimary(variant) {
			return Number(variant.isPrimary) === 1 || variant.isPrimary === true
		},

		/**
		 * Read the versions.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-language-content/spec.md
		 */
		async load() {
			this.error = ''
			try {
				const { data } = await api.listTranslations(this.dashboardUuid)
				this.variants = Array.isArray(data?.translations)
					? data.translations
					: []
				const drafts = {}
				for (const v of this.variants) {
					drafts[v.languageCode] = {
						name: v.name ?? '',
						description: v.description ?? '',
					}
				}
				this.drafts = drafts
			} catch {
				this.error = t(
					'launchpad',
					'The language versions could not be loaded.',
				)
			}
		},

		/**
		 * @param {string} code Language code.
		 * @param {string} key `name` or `description`.
		 * @param {string} value New text.
		 * @spec openspec/specs/dashboard-language-content/spec.md
		 */
		setDraft(code, key, value) {
			this.drafts = {
				...this.drafts,
				[code]: { ...this.drafts[code], [key]: value },
			}
		},

		/**
		 * Explain a refusal from the translation endpoints.
		 *
		 * @param {Error} e The failed request.
		 * @return {string} A translated message.
		 * @spec openspec/specs/dashboard-language-content/spec.md
		 */
		refusal(e) {
			switch (e?.response?.data?.error) {
				case 'language_exists':
					return t(
						'launchpad',
						'This dashboard already has that language.',
					)
				case 'last_variant':
					return t('launchpad', 'A dashboard keeps at least one language.')
				case 'primary_variant':
					return t(
						'launchpad',
						'Make another language primary before you delete this one.',
					)
				default:
					return t('launchpad', 'The change could not be saved.')
			}
		},

		/**
		 * Add the chosen language, blank or copied.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-language-content/spec.md
		 */
		async add() {
			if (!this.newLanguage) {
				return
			}
			const body = { languageCode: this.newLanguage.code }
			try {
				await api.createTranslation(this.dashboardUuid, body)
				this.newLanguage = null
				await this.load()
			} catch (e) {
				this.error = this.refusal(e)
			}
		},

		/**
		 * Save a version's name and description.
		 *
		 * @param {object} variant The version.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-language-content/spec.md
		 */
		async save(variant) {
			const draft = this.drafts[variant.languageCode]
			if (
				!draft
				|| (draft.name === (variant.name ?? '')
					&& draft.description === (variant.description ?? ''))
			) {
				return
			}
			try {
				await api.updateTranslation(
					this.dashboardUuid,
					variant.languageCode,
					this.drafts[variant.languageCode],
				)
				await this.load()
			} catch (e) {
				this.error = this.refusal(e)
			}
		},

		/**
		 * Make a version the primary one.
		 *
		 * @param {object} variant The version.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-language-content/spec.md
		 */
		async makePrimary(variant) {
			try {
				await api.setPrimaryTranslation(
					this.dashboardUuid,
					variant.languageCode,
				)
				await this.load()
			} catch (e) {
				this.error = this.refusal(e)
			}
		},

		/**
		 * Delete a version.
		 *
		 * @param {object} variant The version.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-language-content/spec.md
		 */
		async remove(variant) {
			this.removing = null
			try {
				await api.deleteTranslation(this.dashboardUuid, variant.languageCode)
				await this.load()
			} catch (e) {
				this.error = this.refusal(e)
			}
		},
	},
}
</script>

<style scoped>
.languages-tab {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.languages-tab__intro {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.languages-tab__list {
	display: flex;
	flex-direction: column;
	gap: 12px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.languages-tab__language {
	display: flex;
	flex-direction: column;
	gap: 14px;
	padding: 14px 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
}

.languages-tab__head {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 16px;
	align-items: center;
}

.languages-tab__name {
	font-size: 15px;
}

.languages-tab__badge {
	padding: 0 8px;
	border-radius: var(--border-radius-pill);
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 12px;
	font-weight: 600;
}

.languages-tab__completeness {
	display: flex;
	gap: 10px;
	align-items: center;
	margin-inline-start: auto;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.languages-tab__bar {
	display: inline-block;
	overflow: hidden;
	width: 120px;
	height: 8px;
	border-radius: 4px;
	background: var(--color-background-dark);
}

.languages-tab__bar-fill {
	display: block;
	height: 100%;
	background: var(--color-primary-element);
}

.languages-tab__fields {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
	gap: 14px 18px;
	align-items: start;
}

.languages-tab__actions,
.languages-tab__add-row {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: flex-end;
}

.languages-tab__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.languages-tab__add {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin: 0;
	padding: 0;
	border: none;
}

.languages-tab__error {
	color: var(--color-error-text);
}
</style>
