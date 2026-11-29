/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * KioskTab: the screen link switch and the screen link rows
 * (dashboard-show-on-a-screen REQ-KIOSK-007, REQ-KIOSK-008).
 *
 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-8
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
	getCanonicalLocale: () => 'en-US',
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnSettingsSection: {
		name: 'CnSettingsSection',
		props: ['name', 'description'],
		template: '<section class="card" :data-card="name"><h2>{{ name }}</h2><p class="card-description">{{ description }}</p><slot /></section>',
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
		template: '<label><input type="checkbox" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)"><slot /></label>',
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
	entries: [
		{ dashboardUuid: 'n', dwellSeconds: 30, title: 'Nieuws' },
		{ dashboardUuid: 'k', dwellSeconds: 20, title: 'Kantine' },
		{ dashboardUuid: 'gone', dwellSeconds: 20, title: null },
	],
	refreshSeconds: 300,
	transition: 'build',
	createdBy: 'admin',
	screenDashboardUuid: null,
}

const kantine = {
	id: 2,
	name: 'Kantine',
	token: 'kan123',
	entries: [{ dashboardUuid: 'dash-kantine', dwellSeconds: 10 }],
	createdBy: 'pieter',
	createdAt: '2026-11-27 09:30:00',
	screenDashboardUuid: 'dash-kantine',
}

let settings

function mountTab() {
	return mount(KioskTab, {
		global: {
			stubs: { KioskPlaylistDialog: { name: 'KioskPlaylistDialog', template: '<div />' } },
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

describe('KioskTab cards (REQ-KIOSK-008, REQ-ADM-037, board LpBeheerKiosk)', () => {
	it('draws three cards: Screen display, Playlists and Screen links', async () => {
		const wrapper = mountTab()
		await flushPromises()

		expect(wrapper.findAll('section.card').map((c) => c.attributes('data-card'))).toEqual([
			'Screen display', 'Playlists', 'Screen links',
		])
		expect(wrapper.findAll('h2')).toHaveLength(3)
		expect(wrapper.find('h3').exists()).toBe(false)
	})

	it('lists a playlist with its dashboards by title, its transition, its refresh and Edit and Revoke', async () => {
		const wrapper = mountTab()
		await flushPromises()

		const playlists = wrapper.find('[data-testid="kiosk-card-playlists"]')
		const headers = playlists.findAll('th').map((th) => th.text())
		expect(headers).toEqual(['Name', 'Dashboards', 'Transition', 'Refresh', 'Link', 'Actions'])
		const rows = playlists.findAll('[data-testid="kiosk-row"]')
		expect(rows).toHaveLength(1)
		expect(rows[0].find('[data-testid="kiosk-row-dashboards"]').text()).toBe('Nieuws · Kantine · Deleted dashboard')
		expect(rows[0].find('[data-testid="kiosk-row-transition"]').text()).toBe('Build')
		expect(rows[0].find('[data-testid="kiosk-row-refresh"]').text()).toBe('Every 5 min')
		expect(rows[0].find('[data-testid="kiosk-edit"]').exists()).toBe(true)
		expect(rows[0].find('[data-testid="kiosk-revoke"]').exists()).toBe(true)
		expect(rows[0].text()).not.toMatch(/\bgone\b|\bdash-/)
		expect(playlists.find('[data-testid="kiosk-new"]').exists()).toBe(true)
	})

	it('lists every screen link with its dashboard, maker, date, link and Revoke, without Edit', async () => {
		const wrapper = mountTab()
		await flushPromises()

		const links = wrapper.find('[data-testid="kiosk-card-screen-links"]')
		expect(links.findAll('th').map((th) => th.text())).toEqual(['Dashboard', 'Made by', 'Since', 'Link', 'Actions'])
		const rows = links.findAll('[data-testid="kiosk-screen-link-row"]')
		expect(rows).toHaveLength(1)
		expect(rows[0].find('[data-testid="kiosk-screen-link-dashboard"]').text()).toBe('Kantine')
		expect(rows[0].text()).toContain('pieter')
		expect(rows[0].find('[data-testid="kiosk-screen-link-since"]').text()).toBe('Nov 27, 2026')
		expect(rows[0].find('[data-testid="kiosk-edit"]').exists()).toBe(false)
		expect(rows[0].find('[data-testid="kiosk-revoke"]').exists()).toBe(true)
		expect(rows[0].find('[data-testid="kiosk-copy"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="kiosk-card-playlists"]').text()).not.toContain('pieter')
	})

	it('says so when there are no playlists or no screen links', async () => {
		axios.get.mockImplementation((url) => Promise.resolve({ data: url.includes('/api/admin/settings') ? {} : [] }))
		const wrapper = mountTab()
		await flushPromises()

		expect(wrapper.find('[data-testid="kiosk-playlists-empty"]').text()).toBe('No playlists yet.')
		expect(wrapper.find('[data-testid="kiosk-screen-links-empty"]').text()).toBe('No screen links.')
	})
})

describe('KioskTab screen links (REQ-KIOSK-007, REQ-KIOSK-008)', () => {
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

	it('stores the switch with the card\'s Save, not at once', async () => {
		const wrapper = mountTab()
		await flushPromises()
		const save = wrapper.find('[data-testid="kiosk-screen-links-save"]')
		expect(save.attributes('disabled')).toBeDefined()

		await wrapper.find('[data-testid="kiosk-screen-links-allowed"] input').setValue(false)
		await flushPromises()
		expect(axios.put).not.toHaveBeenCalled()
		expect(save.attributes('disabled')).toBeUndefined()

		await save.trigger('click')
		await flushPromises()
		expect(axios.put).toHaveBeenCalledWith(
			expect.stringContaining('/api/admin/sharing-policy'),
			expect.objectContaining({ screenLinksAllowed: false }),
		)
		expect(wrapper.vm.savedScreenLinksAllowed).toBe(false)
		expect(save.attributes('disabled')).toBeDefined()
	})

	it('keeps the change on screen and says so when saving fails', async () => {
		axios.put.mockRejectedValueOnce(new Error('500'))
		const wrapper = mountTab()
		await flushPromises()

		await wrapper.find('[data-testid="kiosk-screen-links-allowed"] input').setValue(false)
		await wrapper.find('[data-testid="kiosk-screen-links-save"]').trigger('click')
		await flushPromises()

		expect(wrapper.vm.screenLinksAllowed).toBe(false)
		expect(wrapper.vm.savedScreenLinksAllowed).toBe(true)
		expect(wrapper.find('.kiosk-tab__error').text()).toBe('The setting could not be saved.')
		expect(wrapper.find('[data-testid="kiosk-screen-links-save"]').attributes('disabled')).toBeUndefined()
	})
})

describe('KioskTab labels', () => {
	it('names each transition and refresh interval', async () => {
		const wrapper = mountTab()
		await flushPromises()
		expect(['instant', 'fade', 'scroll', 'build', undefined, 'wipe'].map((v) => wrapper.vm.transitionLabel(v))).toEqual([
			'Instant', 'Fade', 'Scroll', 'Build', 'Fade', 'Fade',
		])
		expect([60, 300, 600, 1800, 3600, 90, undefined].map((v) => wrapper.vm.refreshShort(v))).toEqual([
			'Every minute', 'Every 5 min', 'Every 10 min', 'Every 30 min', 'Every hour', 'Every 90 s', 'Every 5 min',
		])
		expect(wrapper.vm.since(null)).toBe('')
		expect(wrapper.vm.since('not a date')).toBe('')
	})
})
