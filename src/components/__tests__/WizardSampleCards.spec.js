/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WizardSampleCards: step 3 of the setup wizard (REQ-WIZ-005, board
 * LpSetup). Cards render from the list endpoint's wizard samples,
 * Load installs at once and shows Loaded, a failure stays on its card.
 *
 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/setup-wizard/spec.md
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import WizardSampleCards from '../WizardSampleCards.vue'
import { api } from '../../services/api.js'

vi.mock('../../services/api.js', () => ({
	api: {
		listDemoShowcases: vi.fn(),
		installDemoShowcase: vi.fn(),
	},
}))

const ncButtonStub = {
	name: 'NcButton',
	props: ['disabled'],
	emits: ['click'],
	template:
		'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
}

function rows() {
	return [
		{
			id: 'zuiddrecht-intranet',
			name: 'Municipal intranet',
			description: 'News',
			wizardSample: true,
			dashboardCount: 1,
			widgetCount: 6,
			isInstalled: true,
		},
		{
			id: 'zuiddrecht-kcc',
			name: 'KCC',
			description: 'The queue',
			wizardSample: true,
			dashboardCount: 4,
			widgetCount: 31,
			isInstalled: false,
		},
		{
			id: 'zuiddrecht-management',
			name: 'Management',
			description: 'Figures',
			wizardSample: true,
			dashboardCount: 1,
			widgetCount: 11,
			isInstalled: false,
		},
		{
			id: 'de-bron',
			name: 'De Bron',
			description: '',
			wizardSample: false,
			dashboardCount: 1,
			widgetCount: 4,
			isInstalled: false,
		},
	]
}

async function flush() {
	await new Promise((resolve) => setTimeout(resolve, 0))
	await new Promise((resolve) => setTimeout(resolve, 0))
}

function mountCards() {
	return mount(WizardSampleCards, {
		global: { stubs: { NcButton: ncButtonStub } },
	})
}

beforeEach(() => {
	api.listDemoShowcases.mockReset().mockResolvedValue({ data: rows() })
	api.installDemoShowcase
		.mockReset()
		.mockResolvedValue({ data: { installedDashboardUuid: 'u-1' } })
})

describe('WizardSampleCards', () => {
	it('renders one card per wizard sample, in the list order, with the count line', async () => {
		const wrapper = mountCards()
		await flush()

		const cards = wrapper.findAll('li')
		expect(cards.map((card) => card.attributes('data-test'))).toEqual([
			'wizard-sample-zuiddrecht-intranet',
			'wizard-sample-zuiddrecht-kcc',
			'wizard-sample-zuiddrecht-management',
		])
		expect(cards[1].text()).toContain('KCC')
		expect(cards[1].text()).toContain('The queue')
		expect(cards[1].find('[data-test="wizard-sample-count"]').text()).toBe(
			'4 dashboards · 31 widgets',
		)
		expect(cards[0].find('[data-test="wizard-sample-count"]').text()).toBe(
			'1 dashboard · 6 widgets',
		)
		expect(wrapper.find('input[type="checkbox"]').exists()).toBe(false)
	})

	it('shows Loaded for an installed sample and Load for the others', async () => {
		const wrapper = mountCards()
		await flush()

		const [intranet, kcc] = wrapper.findAll('li')
		expect(intranet.classes()).toContain('wizard-samples__card--loaded')
		expect(intranet.find('[data-test="wizard-sample-loaded"]').exists()).toBe(
			true,
		)
		expect(intranet.find('[data-test="wizard-sample-load"]').exists()).toBe(
			false,
		)
		expect(kcc.find('[data-test="wizard-sample-load"]').exists()).toBe(true)
	})

	it('puts the action last in each card, centred at the bottom, loaded or not', async () => {
		const wrapper = mountCards()
		await flush()

		for (const card of wrapper.findAll('li')) {
			const last = card.element.lastElementChild
			expect(last.classList.contains('wizard-samples__action')).toBe(true)
		}
	})

	it("keeps a failed load's error above the action, so the action stays last", async () => {
		const wrapper = mountCards()
		await flush()
		const kcc = wrapper.findAll('li')[1]
		api.installDemoShowcase.mockRejectedValueOnce(new Error('boom'))
		await kcc.find('[data-test="wizard-sample-load"]').trigger('click')
		await flush()

		const error = kcc.find('[data-test="wizard-sample-error"]').element
		const last = kcc.element.lastElementChild
		expect(last.classList.contains('wizard-samples__action')).toBe(true)
		expect(
			error.compareDocumentPosition(last) & Node.DOCUMENT_POSITION_FOLLOWING,
		).toBeTruthy()
	})

	it('Load installs the sample at once and turns the card Loaded', async () => {
		const wrapper = mountCards()
		await flush()

		await wrapper
			.find(
				'[data-test="wizard-sample-zuiddrecht-kcc"] [data-test="wizard-sample-load"]',
			)
			.trigger('click')
		await flush()

		expect(api.installDemoShowcase).toHaveBeenCalledOnce()
		expect(api.installDemoShowcase).toHaveBeenCalledWith('zuiddrecht-kcc')
		const kcc = wrapper.find('[data-test="wizard-sample-zuiddrecht-kcc"]')
		expect(kcc.classes()).toContain('wizard-samples__card--loaded')
		expect(kcc.find('[data-test="wizard-sample-loaded"]').exists()).toBe(true)
	})

	it('refuses a second press while the sample installs', async () => {
		let resolve
		api.installDemoShowcase.mockReturnValue(
			new Promise((done) => {
				resolve = done
			}),
		)
		const wrapper = mountCards()
		await flush()

		const button = wrapper.find(
			'[data-test="wizard-sample-zuiddrecht-kcc"] [data-test="wizard-sample-load"]',
		)
		await button.trigger('click')
		await flush()
		expect(button.attributes('disabled')).toBeDefined()
		await wrapper.vm.load(wrapper.vm.samples[1])
		expect(api.installDemoShowcase).toHaveBeenCalledOnce()

		resolve({ data: {} })
		await flush()
		expect(
			wrapper
				.find(
					'[data-test="wizard-sample-zuiddrecht-kcc"] [data-test="wizard-sample-loaded"]',
				)
				.exists(),
		).toBe(true)
	})

	it('a failed load keeps Load and shows the error on its own card only', async () => {
		api.installDemoShowcase.mockRejectedValue(new Error('boom'))
		const wrapper = mountCards()
		await flush()

		await wrapper
			.find(
				'[data-test="wizard-sample-zuiddrecht-kcc"] [data-test="wizard-sample-load"]',
			)
			.trigger('click')
		await flush()

		const kcc = wrapper.find('[data-test="wizard-sample-zuiddrecht-kcc"]')
		expect(kcc.find('[data-test="wizard-sample-load"]').exists()).toBe(true)
		expect(kcc.find('[data-test="wizard-sample-error"]').exists()).toBe(true)
		const management = wrapper.find(
			'[data-test="wizard-sample-zuiddrecht-management"]',
		)
		expect(management.find('[data-test="wizard-sample-error"]').exists()).toBe(
			false,
		)
		expect(management.find('[data-test="wizard-sample-load"]').exists()).toBe(
			true,
		)
	})

	it('says so when the list cannot be loaded', async () => {
		api.listDemoShowcases.mockRejectedValue(new Error('down'))
		const wrapper = mountCards()
		await flush()

		expect(
			wrapper.find('[data-test="wizard-samples-load-error"]').exists(),
		).toBe(true)
		expect(wrapper.findAll('li')).toHaveLength(0)
	})

	it('#3459: shows a loading line while the list is read, and names each Load button', async () => {
		let resolve
		api.listDemoShowcases.mockReturnValueOnce(
			new Promise((r) => {
				resolve = r
			}),
		)
		const wrapper = mountCards()
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-test="wizard-samples-loading"]').exists()).toBe(
			true,
		)

		resolve({ data: rows() })
		await flush()
		expect(wrapper.find('[data-test="wizard-samples-loading"]').exists()).toBe(
			false,
		)
		const load = wrapper.find(
			'[data-test="wizard-sample-zuiddrecht-kcc"] [data-test="wizard-sample-load"]',
		)
		// The test's t() leaves {name} as is; the label is set per card.
		expect(load.attributes('aria-label')).toMatch(/^Load (KCC|\{name\})$/)
	})

	it('#3460: tells the wizard which sample was installed', async () => {
		const wrapper = mountCards()
		await flush()
		await wrapper
			.find(
				'[data-test="wizard-sample-zuiddrecht-kcc"] [data-test="wizard-sample-load"]',
			)
			.trigger('click')
		await flush()
		expect(wrapper.emitted('installed')).toEqual([['zuiddrecht-kcc']])
	})
})
