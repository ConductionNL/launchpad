/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "Office networks" card of the Security tab: it shows the stored
 * ranges one per line, saves the edited list on its own, shows the server's
 * refusal of a malformed range, and says whether the administrator's own
 * address is inside.
 *
 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md#requirement-administrators-declare-the-office-networks-req-tia-001
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-security-tab-clusters-what-reaches-outside-req-adm-039
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import OfficeNetworksSettings from '../OfficeNetworksSettings.vue'
import { api } from '../../../services/api.js'

vi.mock('@nextcloud/router', async (importOriginal) => ({
	...(await importOriginal()),
	generateUrl: (path) => `/index.php${path}`,
}))
vi.mock('../../../services/api.js', () => ({
	api: {
		getAdminSettings: vi.fn(),
		updateAdminSettings: vi.fn(),
	},
}))
vi.mock('../../../utils/logger.js', () => ({
	logger: { error: vi.fn(), warn: vi.fn() },
}))

function t(_app, text, vars = {}) {
	return text.replace(/\{(\w+)\}/g, (_, key) => vars[key] ?? `{${key}}`)
}

const SectionStub = {
	name: 'CnSettingsSection',
	props: ['name'],
	render() {
		return h('div', { 'data-section': this.name }, this.$slots.default?.())
	},
}

/**
 * Mount the Office networks card with the settings answer given.
 *
 * @param {object} settings What GET admin settings answers.
 * @return {Promise<import('@vue/test-utils').VueWrapper>}
 */
async function mountCard(settings) {
	api.getAdminSettings.mockResolvedValue({ data: settings })
	const wrapper = mount(OfficeNetworksSettings, {
		global: { mocks: { t }, stubs: { CnSettingsSection: SectionStub } },
	})
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	vi.clearAllMocks()
	api.updateAdminSettings.mockResolvedValue({})
})

describe('OfficeNetworksSettings', () => {
	it('shows the stored ranges one per line and whether the current address is inside', async () => {
		const wrapper = await mountCard({
			officeNetworks: ['10.20.0.0/16', '2001:db8::/32'],
			currentAddress: '10.20.4.7',
			currentAddressInOfficeNetworks: true,
		})

		expect(
			wrapper.find('[data-testid="admin-office-networks-input"]').element
				.value,
		).toBe('10.20.0.0/16\n2001:db8::/32')
		expect(
			wrapper.find('[data-testid="admin-office-networks-current"]').text(),
		).toBe(
			'Your current address is 10.20.4.7, which is inside the office networks.',
		)
	})

	it('says when the current address is outside', async () => {
		const wrapper = await mountCard({
			officeNetworks: [],
			currentAddress: '84.1.2.3',
			currentAddressInOfficeNetworks: false,
		})
		expect(
			wrapper.find('[data-testid="admin-office-networks-current"]').text(),
		).toBe(
			'Your current address is 84.1.2.3, which is outside the office networks.',
		)
	})

	it('saves the edited list on its own, trimmed and without blank lines, then reloads', async () => {
		const wrapper = await mountCard({
			officeNetworks: [],
			currentAddress: '10.20.4.7',
			currentAddressInOfficeNetworks: false,
		})

		await wrapper
			.find('[data-testid="admin-office-networks-input"]')
			.setValue(' 10.20.0.0/16 \n\n2001:db8::/32')
		await wrapper
			.find('[data-testid="admin-office-networks-save"]')
			.trigger('click')
		await flushPromises()

		expect(api.updateAdminSettings).toHaveBeenCalledTimes(1)
		expect(api.updateAdminSettings).toHaveBeenCalledWith({
			officeNetworks: ['10.20.0.0/16', '2001:db8::/32'],
		})
		expect(api.getAdminSettings).toHaveBeenCalledTimes(2)
		expect(
			wrapper.find('[data-testid="admin-office-networks-error"]').exists(),
		).toBe(false)
	})

	it('shows the refusal of a malformed range and does not reload', async () => {
		const wrapper = await mountCard({
			officeNetworks: ['10.20.0.0/16'],
			currentAddress: '',
			currentAddressInOfficeNetworks: false,
		})
		api.updateAdminSettings.mockRejectedValue({
			response: {
				status: 400,
				data: { error: 'This is not a valid network range: 10.20.0.0/40' },
			},
		})

		await wrapper
			.find('[data-testid="admin-office-networks-input"]')
			.setValue('10.20.0.0/40')
		await wrapper
			.find('[data-testid="admin-office-networks-save"]')
			.trigger('click')
		await flushPromises()

		expect(
			wrapper.find('[data-testid="admin-office-networks-error"]').text(),
		).toBe('This is not a valid network range: 10.20.0.0/40')
		expect(api.getAdminSettings).toHaveBeenCalledTimes(1)
	})
})

describe('OfficeNetworksSettings while the stored ranges load', () => {
	it('does not take typing until they are in, so the load cannot overwrite it', async () => {
		let answer
		api.getAdminSettings.mockReturnValue(
			new Promise((resolve) => {
				answer = resolve
			}),
		)
		const wrapper = mount(OfficeNetworksSettings, {
			global: { mocks: { t }, stubs: { CnSettingsSection: SectionStub } },
		})
		const field = wrapper.find('[data-testid="admin-office-networks-input"]')
		expect(field.attributes('disabled')).toBeDefined()

		answer({ data: { officeNetworks: ['10.20.0.0/16'] } })
		await flushPromises()

		expect(field.attributes('disabled')).toBeUndefined()
		expect(field.element.value).toBe('10.20.0.0/16')
	})
})
