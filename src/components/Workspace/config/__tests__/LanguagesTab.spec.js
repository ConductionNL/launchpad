/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LanguagesTab as board LpDashboardSettings draws it (REQ-WTL-006,
 * REQ-LANGUI-001): completeness per language, a new language starts empty,
 * removing a language asks first, name and description save when the field
 * is left, and the refusals of DashboardTranslationApiController.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import LanguagesTab from '../LanguagesTab.vue'
import { api } from '../../../../services/api.js'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) => vars[k] ?? `{${k}}`),
	getLanguage: () => 'en',
}))
vi.mock('../../../../services/api.js', () => ({
	api: {
		listTranslations: vi.fn(),
		createTranslation: vi.fn(),
		updateTranslation: vi.fn(),
		deleteTranslation: vi.fn(),
		setPrimaryTranslation: vi.fn(),
	},
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label', 'placeholder'],
		emits: ['update:modelValue', 'blur'],
		template:
			'<input :value="modelValue" :placeholder="placeholder" @input="$emit(\'update:modelValue\', $event.target.value)" @blur="$emit(\'blur\')">',
	},
	NcSelect: {
		name: 'NcSelect',
		props: ['modelValue', 'options', 'inputLabel'],
		emits: ['update:modelValue'],
		template:
			'<select :aria-label="inputLabel" @change="$emit(\'update:modelValue\', options[$event.target.selectedIndex])"><option v-for="o in options" :key="o.code">{{ o.name }}</option></select>',
	},
	CnConfirmDialog: {
		name: 'CnConfirmDialog',
		props: ['dialogTitle', 'message', 'confirmLabel', 'variant'],
		emits: ['confirm', 'close'],
		template:
			'<div class="confirm"><p>{{ message }}</p><button class="confirm-yes" @click="$emit(\'confirm\')">{{ confirmLabel }}</button></div>',
	},
}))

const nl = {
	id: 1,
	dashboardUuid: 'intra',
	languageCode: 'nl',
	name: 'Intranet',
	description: 'Nieuws',
	isPrimary: 1,
	textsFilled: 14,
	textsTotal: 14,
}
const en = {
	id: 2,
	dashboardUuid: 'intra',
	languageCode: 'en',
	name: '',
	description: '',
	isPrimary: 0,
	textsFilled: 9,
	textsTotal: 14,
}

/**
 * A refused request carrying an error code.
 *
 * @param {string} error The error code.
 * @return {Error} The rejection.
 */
function refused(error) {
	return Object.assign(new Error('x'), { response: { data: { error } } })
}

/**
 * Mount the tab and let it load.
 *
 * @return {Promise<object>} The wrapper.
 */
async function loaded() {
	const wrapper = mount(LanguagesTab, { props: { dashboardUuid: 'intra' } })
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	vi.clearAllMocks()
	api.listTranslations.mockResolvedValue({ data: { translations: [nl, en] } })
})

describe('LanguagesTab', () => {
	it('REQ-WTL-006: says how complete each language is', async () => {
		const wrapper = await loaded()
		const lines = wrapper
			.findAll('[data-testid="language-completeness"]')
			.map((line) => line.text())

		expect(lines[0]).toBe('All 14 widget texts filled')
		expect(lines[1]).toBe('9 of 14 widget texts, 5 fall back to Dutch')
	})

	it('shows the primary name and description as placeholder of an empty language', async () => {
		const wrapper = await loaded()
		const [, , enName, enDescription] = wrapper.findAll('input')

		expect(enName.attributes('placeholder')).toBe('Intranet')
		expect(enDescription.attributes('placeholder')).toBe('Nieuws')
	})

	it('REQ-WTL-006: adds a language that starts empty', async () => {
		api.createTranslation.mockResolvedValue({ data: {} })
		const wrapper = await loaded()
		wrapper.vm.newLanguage = { code: 'de', name: 'German' }
		await wrapper.vm.$nextTick()
		await wrapper.find('[data-testid="language-add"]').trigger('click')
		await flushPromises()

		expect(api.createTranslation).toHaveBeenCalledWith('intra', {
			languageCode: 'de',
		})
	})

	it('saves a name when the field is left, and only when it changed', async () => {
		api.updateTranslation.mockResolvedValue({ data: {} })
		const wrapper = await loaded()
		const [, , enName] = wrapper.findAll('input')

		await enName.trigger('blur')
		expect(api.updateTranslation).not.toHaveBeenCalled()

		await enName.setValue('Intranet EN')
		await enName.trigger('blur')
		await flushPromises()
		expect(api.updateTranslation).toHaveBeenCalledWith('intra', 'en', {
			name: 'Intranet EN',
			description: '',
		})
	})

	it('REQ-WTL-006: removes a language only after the confirmation', async () => {
		api.deleteTranslation.mockResolvedValue({ data: {} })
		const wrapper = await loaded()

		expect(wrapper.findAll('[data-testid="language-delete"]')).toHaveLength(1)
		await wrapper.find('[data-testid="language-delete"]').trigger('click')
		expect(api.deleteTranslation).not.toHaveBeenCalled()
		expect(wrapper.find('.confirm').text()).toContain(
			'every English widget text',
		)

		await wrapper.find('.confirm-yes').trigger('click')
		await flushPromises()
		expect(api.deleteTranslation).toHaveBeenCalledWith('intra', 'en')
	})

	it('makes another language primary', async () => {
		api.setPrimaryTranslation.mockResolvedValue({ data: {} })
		const wrapper = await loaded()
		await wrapper.find('[data-testid="language-make-primary"]').trigger('click')
		await flushPromises()

		expect(api.setPrimaryTranslation).toHaveBeenCalledWith('intra', 'en')
	})

	it('says when the languages could not be loaded', async () => {
		api.listTranslations.mockRejectedValue(new Error('down'))
		const wrapper = await loaded()

		expect(wrapper.find('[data-testid="languages-error"]').text()).toBe(
			'The language versions could not be loaded.',
		)
		expect(wrapper.findAll('[data-testid="language-row"]')).toHaveLength(0)
	})

	it('explains a refusal', async () => {
		api.createTranslation.mockRejectedValue(refused('language_exists'))
		const wrapper = await loaded()
		wrapper.vm.newLanguage = { code: 'en', name: 'English' }
		await wrapper.vm.$nextTick()
		await wrapper.find('[data-testid="language-add"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('[data-testid="languages-error"]').text()).toBe(
			'This dashboard already has that language.',
		)
	})
})
