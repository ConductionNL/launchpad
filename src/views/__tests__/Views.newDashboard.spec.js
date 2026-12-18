/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * New dashboard at the foot of More's full Dashboards list (REQ-SHELL-015):
 * offered only with personal dashboards allowed and the quota not reached,
 * administrators included, and it creates "My workspace".
 *
 * @spec openspec/changes/archive/2026-11-28-more-menu-favourites/tasks.md#task-3
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeAll, describe, expect, it, vi } from 'vitest'

const hideToast = vi.fn()
const showLoading = vi.fn(() => ({ hideToast }))
vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showInfo: vi.fn(),
	showLoading,
	showSuccess: vi.fn(),
}))

let Views

beforeAll(async () => {
	setActivePinia(createPinia())
	Views = (await import('../Views.vue')).default
}, 60_000)

describe('Views Duplicate as new dashboard (#3481)', () => {
	const canDuplicate = (state) =>
		Views.computed.canDuplicateActiveDashboard.call({
			activeDashboard: { uuid: 'today' },
			dashboardQuotaReached: false,
			...state,
		})

	it('is offered to an administrator with personal dashboards off', () => {
		expect(canDuplicate({ allowUserDashboards: false, isAdmin: true })).toBe(
			true,
		)
	})

	it('is not offered to a regular user with personal dashboards off', () => {
		expect(canDuplicate({ allowUserDashboards: false, isAdmin: false })).toBe(
			false,
		)
	})

	it('is offered to both with personal dashboards on and the quota not reached', () => {
		expect(canDuplicate({ allowUserDashboards: true, isAdmin: false })).toBe(
			true,
		)
		expect(canDuplicate({ allowUserDashboards: true, isAdmin: true })).toBe(true)
	})

	it('is not offered once the quota is reached, administrator or not', () => {
		expect(
			canDuplicate({
				allowUserDashboards: true,
				isAdmin: false,
				dashboardQuotaReached: true,
			}),
		).toBe(false)
		expect(
			canDuplicate({
				allowUserDashboards: false,
				isAdmin: true,
				dashboardQuotaReached: true,
			}),
		).toBe(false)
	})

	it('is not offered without an open dashboard', () => {
		expect(
			canDuplicate({
				allowUserDashboards: true,
				isAdmin: true,
				activeDashboard: null,
			}),
		).toBe(false)
	})
})

describe('Views New dashboard', () => {
	const canCreate = (state) =>
		Views.computed.canCreatePersonalDashboard.call(state)

	it('is offered with personal dashboards on and the quota not reached', () => {
		expect(
			canCreate({ allowUserDashboards: true, dashboardQuotaReached: false }),
		).toBe(true)
	})

	it('is not offered with personal dashboards off', () => {
		expect(
			canCreate({
				allowUserDashboards: false,
				isAdmin: false,
				dashboardQuotaReached: false,
			}),
		).toBe(false)
	})

	it('is offered to an administrator with personal dashboards off, as the server allows (REQ-ASET-003, #3481)', () => {
		expect(
			canCreate({
				allowUserDashboards: false,
				isAdmin: true,
				dashboardQuotaReached: false,
			}),
		).toBe(true)
	})

	it('is not offered once the quota is reached', () => {
		expect(
			canCreate({ allowUserDashboards: true, dashboardQuotaReached: true }),
		).toBe(false)
	})

	it('creates "My workspace", and a refusal the store already reported stays quiet', async () => {
		const createDashboard = vi.fn().mockResolvedValue(undefined)
		await Views.methods.createWorkspaceDashboard.call({ createDashboard })
		expect(createDashboard).toHaveBeenCalledWith('My workspace')
		const refused = vi.fn().mockRejectedValue(new Error('403'))
		await expect(
			Views.methods.createWorkspaceDashboard.call({
				createDashboard: refused,
			}),
		).resolves.toBeUndefined()
	})

	it('says the dashboard is being made until it opens, and ignores a second click meanwhile (#3482)', async () => {
		showLoading.mockClear()
		hideToast.mockClear()
		let finish
		const createDashboard = vi.fn(
			() =>
				new Promise((resolve) => {
					finish = resolve
				}),
		)
		const vm = { createDashboard, creatingDashboard: false }
		const first = Views.methods.createWorkspaceDashboard.call(vm)
		expect(vm.creatingDashboard).toBe(true)
		expect(showLoading).toHaveBeenCalledWith('Making a new dashboard')
		await Views.methods.createWorkspaceDashboard.call(vm)
		expect(createDashboard).toHaveBeenCalledTimes(1)
		finish()
		await first
		expect(hideToast).toHaveBeenCalledTimes(1)
		expect(vm.creatingDashboard).toBe(false)
	})

	it('takes the toast away when the server refuses (#3482)', async () => {
		hideToast.mockClear()
		const vm = {
			createDashboard: vi.fn().mockRejectedValue(new Error('403')),
			creatingDashboard: false,
		}
		await Views.methods.createWorkspaceDashboard.call(vm)
		expect(hideToast).toHaveBeenCalledTimes(1)
		expect(vm.creatingDashboard).toBe(false)
	})
})
