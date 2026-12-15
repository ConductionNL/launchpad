/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * KioskTab: lists playlists with their public link, creates and revokes
 * through the playlist endpoints (dashboard-kiosk-mode REQ-KIOSKUI-001).
 * Responses are KioskController's: a playlist is KioskPlaylist::jsonSerialize.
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
	CnDialog: { name: 'CnDialog', template: '<div />' },
	NcDialog: { name: 'NcDialog', template: '<div />' },
	CnConfirmDialog: {
		name: 'CnConfirmDialog',
		props: ['dialogTitle', 'message', 'confirmLabel', 'variant'],
		emits: ['confirm', 'close'],
		template: '<div class="revoke-stub">{{ message }}</div>',
	},
	NcSelect: { name: 'NcSelect', template: '<div />' },
	NcTextField: { name: 'NcTextField', template: '<div />' },
	NcCheckboxRadioSwitch: {
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue'],
		template: '<div />',
	},
}))

const lobby = {
	id: 1,
	name: 'Lobby',
	token: 'abc123',
	url: null,
	entries: [{ dashboardUuid: 'n', dwellSeconds: 30 }],
	refreshSeconds: 300,
	createdBy: 'admin',
	createdAt: '2026-09-29 10:00:00',
	revokedAt: null,
}

function mountTab() {
	return mount(KioskTab, {
		global: {
			stubs: {
				KioskPlaylistDialog: {
					name: 'KioskPlaylistDialog',
					props: ['open', 'playlist', 'dashboards'],
					emits: ['save', 'update:open'],
					template: '<div class="form-stub" />',
				},
			},
		},
	})
}

beforeEach(() => {
	setActivePinia(createPinia())
	vi.clearAllMocks()
	axios.get.mockImplementation((url) =>
		Promise.resolve({
			data: url.includes('/api/kiosk/playlists')
				? [lobby]
				: [{ uuid: 'n', name: 'Nieuws' }],
		}),
	)
})

describe('KioskTab', () => {
	it('REQ-KIOSKUI-001: lists playlists with a copyable public link', async () => {
		const wrapper = mountTab()
		await flushPromises()
		const rows = wrapper.findAll('[data-testid="kiosk-row"]')
		expect(rows).toHaveLength(1)
		expect(rows[0].text()).toContain('Lobby')
		// Board LpAdminKiosk: a short label in the cell, the full link in its tooltip.
		const link = rows[0].find('.kiosk-tab__link')
		expect(link.text()).toBe('launchpad/kiosk/abc1…')
		expect(link.attributes('title')).toContain(
			'/index.php/apps/launchpad/kiosk/abc123',
		)
		expect(
			wrapper
				.findComponent({ name: 'KioskPlaylistDialog' })
				.props('dashboards'),
		).toEqual([{ uuid: 'n', name: 'Nieuws' }])
	})

	// @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
	it('REQ-KIOSK-008: link and actions stay in their own table cells, one row per playlist', async () => {
		const wrapper = mountTab()
		await flushPromises()
		const cells = wrapper.find('[data-testid="kiosk-row"]').findAll('td')
		expect(cells).toHaveLength(6)
		cells.forEach((cell) =>
			expect(cell.classes()).not.toContain('kiosk-tab__actions'),
		)
		expect(
			cells[4]
				.find('.kiosk-tab__link-cell [data-testid="kiosk-copy"]')
				.exists(),
		).toBe(true)
		expect(
			cells[5].find('.kiosk-tab__actions [data-testid="kiosk-edit"]').exists(),
		).toBe(true)
	})

	// @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
	it('REQ-KIOSK-008: a short token is shown whole, a long one cut after four characters', () => {
		const wrapper = mountTab()
		expect(wrapper.vm.shortLinkFor({ token: 'ab' })).toBe('launchpad/kiosk/ab')
		expect(wrapper.vm.shortLinkFor({ token: 'k7Qxyz' })).toBe(
			'launchpad/kiosk/k7Qx…',
		)
	})

	// @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
	it('REQ-KIOSK-008: a playlist row names its dashboards in order, its transition and its refresh', async () => {
		axios.get.mockImplementation((url) =>
			Promise.resolve({
				data: url.includes('/api/kiosk/playlists')
					? [
							{
								...lobby,
								transition: 'build',
								refreshSeconds: 600,
								entries: [
									{
										dashboardUuid: 'v',
										dwellSeconds: 30,
										title: 'Vandaag',
									},
									{
										dashboardUuid: 'gone',
										dwellSeconds: 30,
										title: null,
									},
									{
										dashboardUuid: 'n',
										dwellSeconds: 30,
										title: 'Nieuws',
									},
								],
							},
						]
					: [{ uuid: 'n', name: 'Nieuws' }],
			}),
		)
		const wrapper = mountTab()
		await flushPromises()
		const row = wrapper.find('[data-testid="kiosk-row"]')
		expect(row.find('[data-testid="kiosk-row-dashboards"]').text()).toBe(
			'Vandaag · Deleted dashboard · Nieuws',
		)
		expect(row.find('[data-testid="kiosk-row-transition"]').text()).toBe('Build')
		expect(row.find('[data-testid="kiosk-row-refresh"]').text()).toBe(
			'Every 10 minutes',
		)
		expect(row.text()).not.toContain('gone')
	})

	it('REQ-KIOSK-008: a playlist without a transition or refresh shows the defaults', async () => {
		const wrapper = mountTab()
		await flushPromises()
		const row = wrapper.find('[data-testid="kiosk-row"]')
		expect(row.find('[data-testid="kiosk-row-transition"]').text()).toBe('Fade')
		expect(row.find('[data-testid="kiosk-row-refresh"]').text()).toBe(
			'Every 5 minutes',
		)
		expect(
			wrapper.find('[data-testid="kiosk-screen-links-empty"]').exists(),
		).toBe(true)
	})

	it('REQ-KIOSKUI-001: saving a new playlist posts it', async () => {
		axios.post.mockResolvedValue({ data: { ...lobby, id: 2, name: 'Kantine' } })
		const wrapper = mountTab()
		await flushPromises()
		await wrapper.find('[data-testid="kiosk-new"]').trigger('click')
		const body = {
			name: 'Kantine',
			entries: [{ dashboardUuid: 'n', dwellSeconds: 20 }],
			refreshSeconds: 300,
		}
		wrapper.findComponent({ name: 'KioskPlaylistDialog' }).vm.$emit('save', body)
		await flushPromises()
		expect(axios.post).toHaveBeenCalledWith(
			'/index.php/apps/launchpad/api/kiosk/playlists',
			body,
		)
		expect(wrapper.findAll('[data-testid="kiosk-row"]')).toHaveLength(2)
	})

	it('REQ-KIOSKUI-001: revoking after confirmation deletes the playlist', async () => {
		axios.delete.mockResolvedValue({ status: 204 })
		const wrapper = mountTab()
		await flushPromises()
		await wrapper.find('[data-testid="kiosk-revoke"]').trigger('click')
		const confirm = wrapper.findComponent({ name: 'CnConfirmDialog' })
		expect(confirm.exists()).toBe(true)
		expect(confirm.props('message')).toContain('Lobby')
		expect(confirm.props('variant')).toBe('error')
		confirm.vm.$emit('confirm')
		await flushPromises()
		expect(axios.delete).toHaveBeenCalledWith(
			'/index.php/apps/launchpad/api/kiosk/playlists/1',
		)
		expect(wrapper.findAll('[data-testid="kiosk-row"]')).toHaveLength(0)
	})
})
