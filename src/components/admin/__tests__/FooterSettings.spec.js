/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `FooterSettings.vue`, the Footer card of board
 * LpBeheerNavigatie (REQ-FTR-001, REQ-FTR-003).
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import FooterSettings from '../FooterSettings.vue'
import { api } from '../../../services/api.js'
import { logger } from '../../../utils/logger.js'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, key) => vars[key] ?? `{${key}}`),
}))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn(), showError: vi.fn() }))
vi.mock('../../../utils/logger.js', () => ({ logger: { error: vi.fn() } }))
vi.mock('../../../services/api.js', () => ({
	api: { getFooterSettings: vi.fn(), updateFooterSettings: vi.fn() },
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	NcButton: {
		name: 'NcButton',
		emits: ['click'],
		template: '<button @click="$emit(\'click\')"><slot /></button>',
	},
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		template:
			'<input :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">',
	},
}))

const STORED = {
	organisation: 'Servicedesk 0180 123 456',
	address: 'servicedesk@x.nl',
	links: [{ label: 'Privacy', url: 'https://x.nl/p' }],
	legal: '',
	layoutMode: 'columns',
	copyrightYear: 2026,
}

async function mountCard() {
	const wrapper = mount(FooterSettings)
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	vi.clearAllMocks()
	api.getFooterSettings.mockResolvedValue({
		data: { footerEnabled: true, footerHtml: '', footerConfig: STORED },
	})
	api.updateFooterSettings.mockResolvedValue({ data: { status: 'ok' } })
})

describe('FooterSettings', () => {
	it('fills the fields from the stored config and previews the line', async () => {
		const wrapper = await mountCard()
		expect(wrapper.find('input[aria-label="Contact"]').element.value).toBe(
			'Servicedesk 0180 123 456',
		)
		expect(wrapper.find('textarea').element.value).toBe(
			'Privacy | https://x.nl/p',
		)
		expect(wrapper.find('[data-testid="admin-footer-preview"]').text()).toBe(
			'Preview: Servicedesk 0180 123 456 · Privacy.',
		)
		expect(wrapper.find('[data-testid="admin-footer-html-note"]').exists()).toBe(
			false,
		)
	})

	it('stores the form as an inline config and switches the footer on', async () => {
		const wrapper = await mountCard()
		await wrapper
			.find('input[aria-label="Disclaimer (optional)"]')
			.setValue('Internal use')
		await wrapper.find('[data-testid="admin-footer-save"]').trigger('click')
		await flushPromises()

		expect(api.updateFooterSettings).toHaveBeenCalledWith({
			footerConfig: { ...STORED, legal: 'Internal use', layoutMode: 'inline' },
			footerEnabled: true,
		})
		expect(showSuccess).toHaveBeenCalled()
	})

	it('switches the footer off when the form is emptied', async () => {
		const wrapper = await mountCard()
		wrapper.vm.form = { contact: '', email: '', links: '', disclaimer: '' }
		await wrapper.vm.save()
		expect(api.updateFooterSettings.mock.calls[0][0].footerEnabled).toBe(false)
	})

	it('notes an HTML footer, which keeps precedence', async () => {
		api.getFooterSettings.mockResolvedValue({
			data: { data: { footerHtml: '<p>Hi</p>', footerConfig: null } },
		})
		const wrapper = await mountCard()
		expect(wrapper.find('[data-testid="admin-footer-html-note"]').exists()).toBe(
			true,
		)
		api.getFooterSettings.mockResolvedValue({
			data: { footerHtml: { nl: '<p>Hoi</p>' }, footerConfig: null },
		})
		expect((await mountCard()).vm.htmlFooter).toBe(true)
	})

	it('logs a failed load and says so when saving fails', async () => {
		api.getFooterSettings.mockRejectedValue(new Error('x'))
		api.updateFooterSettings.mockRejectedValue(new Error('y'))
		const wrapper = await mountCard()
		expect(logger.error).toHaveBeenCalledWith(
			'Failed to load the footer settings',
			expect.any(Error),
		)
		await wrapper.vm.save()
		expect(showError).toHaveBeenCalled()
		expect(wrapper.vm.saving).toBe(false)
	})

	it('puts every label above its field and leaves the title to the card (#3469)', async () => {
		const wrapper = await mountCard()
		expect(wrapper.find('h3').exists()).toBe(false)
		const labels = wrapper
			.findAll('label.footer-settings__label')
			.map((l) => [l.attributes('for'), l.text()])
		expect(labels).toEqual([
			['launchpad-admin-footer-contact', 'Contact'],
			['launchpad-admin-footer-email', 'E-mail'],
			['launchpad-admin-footer-links', 'Links in the footer'],
			['launchpad-admin-footer-disclaimer', 'Disclaimer (optional)'],
		])
		expect(wrapper.findComponent({ name: 'NcTextField' }).attributes('id')).toBe(
			'launchpad-admin-footer-contact',
		)
	})
})
