/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * KioskTab: the screen link switch and the screen link rows
 * (dashboard-show-on-a-screen REQ-KIOSK-007, REQ-KIOSK-008).
 *
 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-8
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import KioskTab from '../KioskTab.vue'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn(), showError: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) => vars[k] ?? `{${k}}`),
	n: (_app, one, many, count) =>
		(count === 1 ? one : many).replace('%n', String(count)),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnSettingsSection: {
		name: 'CnSettingsSection',
		props: ['name', 'description'],
		template: '<section :data-name="name"><slot /></section>',
	},
	NcButton: {
		name: 'NcButton',
		emits: ['click'],
		template: '<button @click="$emit(\'click\')"><slot /></button>',
	},
	NcCheckboxRadioSwitch: {
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue', 'disabled'],
		emits: ['update:modelValue'],
		template:
			'<label><input type="checkbox" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)"><slot /></label>',
	},
	CnConfirmDialog: { name: 'CnConfirmDialog', template: '<div />' },
	CnDialog: { name: 'CnDialog', template: '<div />' },
	NcDialog: { name: 'NcDialog', template: '<div />' },
	NcSelect: { name: 'NcSelect', template: '<div />' },
	NcTextField: { name: 'NcTextField', template: '<div />' },
}))

const lobby = {
	id: 1,
	name: 'Lobby',
	token: 'abc123',
	entries: [{ dashboardUuid: 'n', dwellSeconds: 30 }],
	createdBy: 'admin',
	screenDashboardUuid: null,
}

const kantine = {
	id: 2,
	name: 'Kantine',
	token: 'kan123',
	entries: [{ dashboardUuid: 'dash-kantine', dwellSeconds: 10, title: 'Kantine' }],
	createdBy: 'pieter',
	createdByName: 'Pieter Jansen',
	createdAt: '2026-10-12 09:30:00',
	screenDashboardUuid: 'dash-kantine',
}

let settings

function mountTab() {
	return mount(KioskTab, {
		global: {
			stubs: {
				KioskPlaylistDialog: {
					name: 'KioskPlaylistDialog',
					template: '<div />',
				},
			},
		},
	})
}

beforeEach(() => {
	setActivePinia(createPinia())
	vi.clearAllMocks()
	settings = {}
	axios.get.mockImplementation((url) => {
		if (url.includes('/api/kiosk/playlists')) {
			return Promise.resolve({ data: [kantine, lobby] })
		}
		if (url.includes('/api/admin/settings')) {
			return Promise.resolve({ data: settings })
		}
		return Promise.resolve({ data: [{ uuid: 'dash-kantine', name: 'Kantine' }] })
	})
	axios.put.mockResolvedValue({ data: { status: 'ok' } })
})

describe('KioskTab screen links (REQ-KIOSK-007, REQ-KIOSK-008)', () => {
	it('lists the screen link in its own table with dashboard, maker and date, and without Edit', async () => {
		const wrapper = mountTab()
		await flushPromises()

		const playlists = wrapper.findAll(
			'[data-testid="kiosk-playlists-table"] tbody tr',
		)
		const screenLinks = wrapper.findAll(
			'[data-testid="kiosk-screen-links-table"] tbody tr',
		)
		expect(playlists).toHaveLength(1)
		expect(playlists[0].text()).toContain('Lobby')
		expect(screenLinks).toHaveLength(1)
		expect(screenLinks[0].attributes('data-testid')).toBe(
			'kiosk-screen-link-row',
		)
		expect(screenLinks[0].text()).toContain('Kantine')
		expect(
			screenLinks[0].find('[data-testid="kiosk-screen-link-maker"]').text(),
		).toBe('Pieter Jansen')
		expect(screenLinks[0].text()).not.toContain('dash-kantine')
		expect(screenLinks[0].find('[data-testid="kiosk-edit"]').exists()).toBe(
			false,
		)
		expect(screenLinks[0].find('[data-testid="kiosk-revoke"]').exists()).toBe(
			true,
		)
		expect(screenLinks[0].find('[data-testid="kiosk-copy"]').exists()).toBe(true)
		expect(playlists[0].find('[data-testid="kiosk-edit"]').exists()).toBe(true)
	})

	it('names the maker by user id when the payload has no name', async () => {
		axios.get.mockImplementation((url) => {
			if (url.includes('/api/kiosk/playlists')) {
				return Promise.resolve({
					data: [{ ...kantine, createdByName: undefined }],
				})
			}
			return Promise.resolve({ data: [] })
		})
		const wrapper = mountTab()
		await flushPromises()

		expect(wrapper.find('[data-testid="kiosk-screen-link-maker"]').text()).toBe(
			'pieter',
		)
	})

	it('shows the date a screen link was made, not an ISO string', async () => {
		const wrapper = mountTab()
		await flushPromises()

		expect(wrapper.vm.sinceLabel('2020-10-12 09:30:00')).toBe(
			new Date('2020-10-12T09:30:00').toLocaleDateString(undefined, {
				day: 'numeric',
				month: 'long',
				year: 'numeric',
			}),
		)
		expect(wrapper.vm.sinceLabel(null)).toBe('')
		expect(wrapper.vm.sinceLabel('not a date')).toBe('')
	})

	it('reads the switch as on when the setting was never stored', async () => {
		const wrapper = mountTab()
		await flushPromises()

		expect(wrapper.vm.screenLinksAllowed).toBe(true)
	})

	it('reads a stored off', async () => {
		settings = { screenLinksAllowed: false }
		const wrapper = mountTab()
		await flushPromises()

		expect(wrapper.vm.screenLinksAllowed).toBe(false)
	})

	it("holds the switch until the card's Save, then stores it", async () => {
		const wrapper = mountTab()
		await flushPromises()

		await wrapper
			.find('[data-testid="kiosk-screen-links-allowed"] input')
			.setValue(false)
		await flushPromises()
		expect(axios.put).not.toHaveBeenCalled()

		await wrapper
			.find('[data-testid="kiosk-screen-display-save"]')
			.trigger('click')
		await flushPromises()

		expect(axios.put).toHaveBeenCalledWith(
			expect.stringContaining('/api/admin/sharing-policy'),
			expect.objectContaining({ screenLinksAllowed: false }),
		)
		expect(wrapper.vm.screenLinksAllowed).toBe(false)
	})

	it('says so when saving the switch fails', async () => {
		axios.put.mockRejectedValueOnce(new Error('500'))
		const wrapper = mountTab()
		await flushPromises()

		wrapper.vm.screenLinksAllowed = false
		await wrapper.vm.saveScreenLinksAllowed()
		await flushPromises()

		expect(wrapper.text()).toContain('The setting could not be saved.')
		expect(wrapper.vm.savingSwitch).toBe(false)
	})
})
