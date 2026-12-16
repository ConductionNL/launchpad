/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `AcknowledgementPrompt.vue` — the forced-delivery
 * read-gate (dashboard-acknowledgements REQ-ACK-002 / REQ-ACK-003):
 *  - renders the author-supplied prompt text and a single sign-off affordance
 *  - exposes NO dismiss / close / snooze affordance that bypasses acknowledging
 *  - signing off records the receipt (via the store) and emits `acknowledged`
 */

import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AcknowledgementPrompt from '../AcknowledgementPrompt.vue'
import { api } from '../../services/api.js'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))

vi.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
}))

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	getLanguage: () => 'en',
}))

vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

vi.mock('../../services/api.js', () => ({
	api: {
		acknowledge: vi.fn().mockResolvedValue({ data: {} }),
		getPendingAcknowledgements: vi.fn(),
	},
}))

/** NcButton as a plain button that renders its label and icon slots. */
const BUTTON = {
	name: 'NcButton',
	inheritAttrs: true,
	emits: ['click'],
	template:
		'<button @click="$emit(\'click\')"><slot name="icon" /><slot /></button>',
}

const placement = {
	id: 7,
	widgetId: 'header',
	requiresAcknowledgement: 1,
	announcementKey: 'ak-1',
	acknowledgementPrompt: 'I have read the 2026 integriteitscode',
	acknowledgementContentVersion: 1,
	acknowledgementDeadline: null,
}

beforeEach(() => {
	globalThis.t = (_app, key) => key
	globalThis.n = (_app, sing, plur, count) => (count === 1 ? sing : plur)
	setActivePinia(createPinia())
	vi.clearAllMocks()
})

describe('AcknowledgementPrompt', () => {
	it('REQ-ACK-002: renders the prompt text and one sign-off affordance', () => {
		const wrapper = mount(AcknowledgementPrompt, {
			pinia: createPinia(),
			propsData: { placement },
			global: { stubs: { NcButton: BUTTON } },
		})

		expect(wrapper.find('[data-testid="acknowledgement-prompt"]').exists()).toBe(
			true,
		)
		expect(
			wrapper.find('[data-testid="acknowledgement-prompt-text"]').text(),
		).toContain('I have read the 2026 integriteitscode')
		expect(
			wrapper.findAll('[data-testid="acknowledgement-signoff"]'),
		).toHaveLength(1)
	})

	it("REQ-WTL-003: a prompt per language shows the reader's language", () => {
		const wrapper = mount(AcknowledgementPrompt, {
			pinia: createPinia(),
			global: { stubs: { NcButton: BUTTON } },
			propsData: {
				placement: {
					...placement,
					acknowledgementPrompt: {
						nl: 'Ik heb het gelezen',
						en: 'I have read it',
					},
				},
			},
		})

		const text = wrapper
			.find('[data-testid="acknowledgement-prompt-text"]')
			.text()
		expect(text).toContain('I have read it')
		expect(text).not.toContain('{')
	})

	it('REQ-ACK-002: the cross is a second sign-off, there is no dismiss or snooze', async () => {
		const pinia = createPinia()
		setActivePinia(pinia)
		const wrapper = mount(AcknowledgementPrompt, {
			pinia,
			propsData: { placement },
			global: { stubs: { NcButton: BUTTON } },
		})
		const html = wrapper.html().toLowerCase()

		expect(wrapper.findAll('button')).toHaveLength(2)
		expect(wrapper.find('[data-testid*="dismiss"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid*="snooze"]').exists()).toBe(false)
		expect(html).not.toContain('snooze')
		expect(html).not.toContain('dismiss')

		await wrapper
			.find('[data-testid="acknowledgement-mark-read"]')
			.trigger('click')
		await Promise.resolve()

		expect(api.acknowledge).toHaveBeenCalledWith('ak-1', 1)
	})

	it('REQ-ACK-003: signing off records the receipt and emits acknowledged', async () => {
		const pinia = createPinia()
		setActivePinia(pinia)
		const wrapper = mount(AcknowledgementPrompt, {
			pinia,
			propsData: { placement },
			global: { stubs: { NcButton: BUTTON } },
		})

		await wrapper.vm.signOff()

		expect(api.acknowledge).toHaveBeenCalledWith('ak-1', 1)
		expect(wrapper.emitted('acknowledged')).toBeTruthy()
	})

	it('a failed sign-off surfaces an error and does NOT emit acknowledged', async () => {
		api.acknowledge.mockRejectedValueOnce(new Error('network'))
		const pinia = createPinia()
		setActivePinia(pinia)
		const wrapper = mount(AcknowledgementPrompt, {
			pinia,
			propsData: { placement },
			global: { stubs: { NcButton: BUTTON } },
		})

		await wrapper.vm.signOff()

		expect(wrapper.emitted('acknowledged')).toBeFalsy()
		expect(wrapper.vm.error).not.toBe('')
	})
})
