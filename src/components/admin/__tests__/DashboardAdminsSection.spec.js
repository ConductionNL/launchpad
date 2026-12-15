import { mount } from '@vue/test-utils'
/**
 * DashboardAdminsSection (#3461): lists the Dashboard Admin role holders
 * and removes one after the confirm.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import DashboardAdminsSection from '../DashboardAdminsSection.vue'
import { api } from '../../../services/api.js'

vi.mock('../../../services/api.js', () => ({
	api: {
		listAdminRoles: vi.fn(),
		deleteAdminRole: vi.fn(),
	},
}))

vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
}))

const stubs = {
	NcButton: {
		name: 'NcButton',
		emits: ['click'],
		template: '<button @click="$emit(\'click\')"><slot /></button>',
	},
	CnConfirmDialog: {
		name: 'CnConfirmDialog',
		props: ['message'],
		emits: ['confirm', 'close'],
		template:
			'<div data-testid="confirm">{{ message }}<button data-testid="yes" @click="$emit(\'confirm\')" /></div>',
	},
}

async function flush() {
	await new Promise((resolve) => setTimeout(resolve, 0))
	await new Promise((resolve) => setTimeout(resolve, 0))
}

beforeEach(() => {
	api.listAdminRoles.mockReset().mockResolvedValue({
		data: [
			{ id: 1, groupId: 'admins-kcc', userId: null, role: 'admin' },
			{ id: 2, groupId: 'readers', userId: null, role: 'viewer' },
			{ id: 3, groupId: null, userId: 'alice', role: 'admin' },
		],
	})
	api.deleteAdminRole.mockReset().mockResolvedValue({})
})

describe('DashboardAdminsSection', () => {
	it('lists only the admin role holders', async () => {
		const wrapper = mount(DashboardAdminsSection, { global: { stubs } })
		await flush()
		const rows = wrapper.findAll('.dashboard-admins__row')
		expect(
			rows.map((row) => row.find('.dashboard-admins__name').text()),
		).toEqual(['admins-kcc', 'alice'])
	})

	it('removes one after the confirm', async () => {
		const wrapper = mount(DashboardAdminsSection, { global: { stubs } })
		await flush()
		await wrapper
			.findAll('[data-testid="dashboard-admins-remove"]')[0]
			.trigger('click')
		expect(wrapper.find('[data-testid="confirm"]').exists()).toBe(true)
		await wrapper.find('[data-testid="yes"]').trigger('click')
		await flush()
		expect(api.deleteAdminRole).toHaveBeenCalledWith(1)
		expect(wrapper.findAll('.dashboard-admins__row')).toHaveLength(1)
	})

	it('says so when nobody has the role', async () => {
		api.listAdminRoles.mockResolvedValue({ data: [] })
		const wrapper = mount(DashboardAdminsSection, { global: { stubs } })
		await flush()
		expect(wrapper.find('[data-testid="dashboard-admins-none"]').exists()).toBe(
			true,
		)
	})
})
