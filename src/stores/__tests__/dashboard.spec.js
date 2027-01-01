/*!
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for the Pinia dashboard store. Covers the new
 * source-aware getters added by the multi-scope-dashboards change:
 *  - `userDashboards` filters to `source === 'user'` (REQ-DASH-013)
 *  - `groupSharedDashboards` filters to `source === 'group'` (REQ-DASH-014)
 *  - `defaultGroupDashboards` filters to `source === 'default'` (REQ-DASH-012)
 *
 * The api module is mocked so `loadDashboards` exercises the
 * `/api/dashboards/visible` happy path and the legacy fallback path.
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: vi.fn(),
		post: vi.fn(),
		put: vi.fn(),
		delete: vi.fn(),
	},
}))

vi.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
}))

vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, str) => str,
	translatePlural: (_app, sing, plur, n) => (n === 1 ? sing : plur),
}))

vi.mock('../../services/api.js', () => ({
	api: {
		getDashboards: vi.fn(),
		getVisibleDashboards: vi.fn(),
		getActiveDashboard: vi.fn(),
		createDashboard: vi.fn(),
		updateDashboard: vi.fn(),
		deleteDashboard: vi.fn(),
		activateDashboard: vi.fn(),
		getDashboardById: vi.fn(),
		addWidget: vi.fn(),
		addTile: vi.fn(),
		updateWidgetPlacement: vi.fn(),
		removeWidget: vi.fn(),
		setGroupDashboardDefault: vi.fn(),
		setActiveDashboardPreference: vi.fn(),
		forkDashboard: vi.fn(),
	},
}))

let mockApi

beforeEach(async () => {
	setActivePinia(createPinia())
	const mod = await import('../../services/api.js')
	mockApi = mod.api
	for (const fn of Object.values(mockApi)) {
		if (typeof fn?.mockReset === 'function') {
			fn.mockReset()
		}
	}
})

describe('useDashboardStore — source-aware getters', () => {
	it('userDashboards returns only `source === "user"` rows', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			{ id: 1, uuid: 'a', source: 'user', name: 'Mine' },
			{ id: 2, uuid: 'b', source: 'group', name: 'Marketing' },
			{ id: 3, uuid: 'c', source: 'default', name: 'Welcome' },
		]
		expect(store.userDashboards).toHaveLength(1)
		expect(store.userDashboards[0].uuid).toBe('a')
	})

	it('groupSharedDashboards returns only `source === "group"` rows', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			{ id: 1, uuid: 'a', source: 'user' },
			{ id: 2, uuid: 'b', source: 'group' },
			{ id: 3, uuid: 'c', source: 'group' },
			{ id: 4, uuid: 'd', source: 'default' },
		]
		expect(store.groupSharedDashboards).toHaveLength(2)
		expect(store.groupSharedDashboards.map((d) => d.uuid)).toEqual(['b', 'c'])
	})

	it('defaultGroupDashboards returns only `source === "default"` rows', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			{ id: 1, uuid: 'a', source: 'user' },
			{ id: 2, uuid: 'b', source: 'group' },
			{ id: 3, uuid: 'c', source: 'default' },
		]
		expect(store.defaultGroupDashboards).toHaveLength(1)
		expect(store.defaultGroupDashboards[0].uuid).toBe('c')
	})

	it('all source-aware getters return empty array for an empty store', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		expect(store.userDashboards).toEqual([])
		expect(store.groupSharedDashboards).toEqual([])
		expect(store.defaultGroupDashboards).toEqual([])
		expect(store.sharedWithMeDashboards).toEqual([])
	})

	/*
	 * REQ-SHARE-002 — every getter here filters by an EXPLICIT source value,
	 * so a source no getter claims is silently dropped from the whole UI.
	 * That is precisely how `shared` rows went missing: the server started
	 * returning them and the switcher still showed nothing the moment the
	 * store refreshed over the server-rendered initial state.
	 */
	it('sharedWithMeDashboards returns only `source === "shared"` rows', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			{ id: 1, uuid: 'a', source: 'user' },
			{ id: 2, uuid: 'b', source: 'group' },
			{ id: 3, uuid: 'c', source: 'default' },
			{ id: 4, uuid: 'd', source: 'shared' },
			{ id: 5, uuid: 'e', source: 'shared' },
		]
		expect(store.sharedWithMeDashboards.map((d) => d.uuid)).toEqual(['d', 'e'])
	})

	it('does not leak shared rows into the owned or group buckets', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			{ id: 1, uuid: 'a', source: 'user' },
			{ id: 4, uuid: 'd', source: 'shared' },
		]
		expect(store.userDashboards.map((d) => d.uuid)).toEqual(['a'])
		expect(store.groupSharedDashboards).toEqual([])
		expect(store.defaultGroupDashboards).toEqual([])
	})

	it('accounts for every shared row in exactly one bucket', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			{ id: 1, uuid: 'a', source: 'user' },
			{ id: 2, uuid: 'b', source: 'group' },
			{ id: 3, uuid: 'c', source: 'default' },
			{ id: 4, uuid: 'd', source: 'shared' },
		]
		const bucketed = [
			...store.userDashboards,
			...store.groupSharedDashboards,
			...store.defaultGroupDashboards,
			...store.sharedWithMeDashboards,
		]
		// No row may fall through every bucket and vanish from the switcher.
		expect(bucketed).toHaveLength(store.dashboards.length)
	})
})

describe('useDashboardStore — createDashboard widgets choice (REQ-SHELL-005)', () => {
	it('sends the widgets choice only when one is given', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		mockApi.createDashboard.mockResolvedValue({
			data: { dashboard: { id: 1 }, placements: [] },
		})

		await store.createDashboard({ name: 'Mine', widgets: 'starters' })
		await store.createDashboard({ name: 'Plain' })

		expect(mockApi.createDashboard.mock.calls[0][0]).toEqual({
			name: 'Mine',
			description: undefined,
			icon: null,
			widgets: 'starters',
		})
		expect(mockApi.createDashboard.mock.calls[1][0]).not.toHaveProperty(
			'widgets',
		)
	})
})

describe('useDashboardStore — createDashboard opens the new dashboard (#3482)', () => {
	it('opens it owned with full rights, dropping the read-only level and the draft of the shared one before', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.activeDashboard = {
			id: 4,
			uuid: 'shared',
			isOwner: false,
			sharedBy: 'hr',
		}
		store.permissionLevel = 'view'
		store.draft = { dashboardId: 4, placements: [] }
		mockApi.createDashboard.mockResolvedValue({
			data: { dashboard: { id: 9, uuid: 'mine' }, placements: [] },
		})

		await store.createDashboard('My workspace')

		expect(store.activeDashboard).toEqual({
			id: 9,
			uuid: 'mine',
			isOwner: true,
			sharedBy: null,
		})
		expect(store.permissionLevel).toBe('full')
		expect(store.draft).toBeNull()
	})
})

describe('useDashboardStore — createDashboard gating (REQ-ASET-003 extended)', () => {
	beforeEach(async () => {
		const { showError } = await import('@nextcloud/dialogs')
		showError.mockReset()
	})

	it('surfaces a localised toast when the backend returns personal_dashboards_disabled', async () => {
		const { showError } = await import('@nextcloud/dialogs')
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		const err = new Error('Forbidden')
		err.response = {
			status: 403,
			data: {
				status: 'error',
				error: 'personal_dashboards_disabled',
				message: 'Personal dashboards are not enabled by your administrator',
			},
		}
		mockApi.createDashboard.mockRejectedValue(err)

		await expect(store.createDashboard({ name: 'Try it' })).rejects.toBe(err)
		expect(showError).toHaveBeenCalledWith(
			'Personal dashboards are not enabled by your administrator',
		)
	})

	it('shows a generic message for any other failure, never silence (#3482)', async () => {
		const { showError } = await import('@nextcloud/dialogs')
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		const err = new Error('Boom')
		err.response = { status: 500, data: { error: 'internal_server_error' } }
		mockApi.createDashboard.mockRejectedValue(err)

		await expect(store.createDashboard('Try it')).rejects.toBe(err)
		expect(showError).toHaveBeenCalledTimes(1)
		expect(showError).toHaveBeenCalledWith(
			'The dashboard could not be made. Try again.',
		)
	})

	it('shows the generic message when the request never reached the server (#3482)', async () => {
		const { showError } = await import('@nextcloud/dialogs')
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		const err = new Error('Network Error')
		mockApi.createDashboard.mockRejectedValue(err)

		await expect(store.createDashboard('Try it')).rejects.toBe(err)
		expect(showError).toHaveBeenCalledWith(
			'The dashboard could not be made. Try again.',
		)
	})

	it('shows only the personal-dashboards message on that 403 (#3482)', async () => {
		const { showError } = await import('@nextcloud/dialogs')
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		const err = new Error('Forbidden')
		err.response = {
			status: 403,
			data: { error: 'personal_dashboards_disabled' },
		}
		mockApi.createDashboard.mockRejectedValue(err)

		await expect(store.createDashboard('Try it')).rejects.toBe(err)
		expect(showError).toHaveBeenCalledTimes(1)
	})
})

describe('useDashboardStore — forkDashboard (REQ-DASH-020)', () => {
	beforeEach(async () => {
		const { showError } = await import('@nextcloud/dialogs')
		showError.mockReset()
	})

	it('happy path posts to /fork, pushes new dashboard, and pins it active', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		const fork = {
			id: 99,
			uuid: 'fork-uuid',
			name: 'My Marketing',
			source: 'user',
		}
		mockApi.forkDashboard.mockResolvedValue({ data: { dashboard: fork } })

		const returned = await store.forkDashboard('src-uuid', 'My Marketing')

		expect(mockApi.forkDashboard).toHaveBeenCalledWith(
			'src-uuid',
			'My Marketing',
		)
		expect(returned).toEqual(fork)
		// New dashboard pushed onto store with `source: 'user'` so the
		// `userDashboards` getter picks it up immediately.
		expect(store.dashboards.find((d) => d.uuid === 'fork-uuid')).toBeTruthy()
		expect(store.dashboards.find((d) => d.uuid === 'fork-uuid').source).toBe(
			'user',
		)
		// Active dashboard pinned so the UI rerenders without a reload.
		expect(store.activeDashboard?.uuid).toBe('fork-uuid')
		expect(store.permissionLevel).toBe('full')
	})

	it('surfaces the personal_dashboards_disabled toast on 403 envelope', async () => {
		const { showError } = await import('@nextcloud/dialogs')
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		const err = new Error('Forbidden')
		err.response = {
			status: 403,
			data: {
				status: 'error',
				error: 'personal_dashboards_disabled',
				message: 'Personal dashboards are not enabled by your administrator',
			},
		}
		mockApi.forkDashboard.mockRejectedValue(err)

		await expect(store.forkDashboard('src-uuid')).rejects.toBe(err)
		expect(showError).toHaveBeenCalledWith(
			'Personal dashboards are not enabled by your administrator',
		)
	})

	it('shows a not-found toast on 404 (source not visible)', async () => {
		const { showError } = await import('@nextcloud/dialogs')
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		const err = new Error('Not found')
		err.response = { status: 404, data: { error: 'Dashboard not found' } }
		mockApi.forkDashboard.mockRejectedValue(err)

		await expect(store.forkDashboard('missing-uuid')).rejects.toBe(err)
		expect(showError).toHaveBeenCalledWith('Dashboard not found')
	})

	it('names the dashboard limit and rereads the quota on a quota 409 (REQ-QUOTA-006)', async () => {
		const { showError } = await import('@nextcloud/dialogs')
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		const err = new Error('Conflict')
		err.response = {
			status: 409,
			data: {
				error: 'quota_exceeded',
				quota: 'dashboards',
				limit: 5,
				current: 5,
			},
		}
		mockApi.forkDashboard.mockRejectedValue(err)
		mockApi.getVisibleDashboards.mockResolvedValue({
			data: {
				items: [],
				quota: {
					maxDashboards: 5,
					dashboardsUsed: 5,
					maxWidgetsPerDashboard: 0,
				},
			},
		})

		await expect(store.forkDashboard('src-uuid')).rejects.toBe(err)
		expect(showError).toHaveBeenCalledWith(
			'You have reached the limit of {limit} dashboards',
		)
		expect(mockApi.getVisibleDashboards).toHaveBeenCalled()
	})

	it('shows the generic fork-failure toast on unrelated errors', async () => {
		const { showError } = await import('@nextcloud/dialogs')
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		const err = new Error('Boom')
		err.response = { status: 500, data: { error: 'internal_server_error' } }
		mockApi.forkDashboard.mockRejectedValue(err)

		await expect(store.forkDashboard('src-uuid')).rejects.toBe(err)
		expect(showError).toHaveBeenCalledWith('Failed to fork dashboard')
	})

	it('omits `name` from the request body when caller passes nothing', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		mockApi.forkDashboard.mockResolvedValue({
			data: { dashboard: { id: 1, uuid: 'fork', source: 'user' } },
		})

		await store.forkDashboard('src-uuid')

		// The store passes `undefined` through verbatim — the api
		// helper is responsible for building `{}` vs `{name}`.
		expect(mockApi.forkDashboard).toHaveBeenCalledWith('src-uuid', undefined)
	})
})

describe('useDashboardStore — loadDashboards source plumbing', () => {
	it('calls /api/dashboards/visible and stores the source-tagged payload', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		mockApi.getVisibleDashboards.mockResolvedValue({
			data: [
				{ id: 1, uuid: 'a', source: 'user', name: 'Mine' },
				{ id: 2, uuid: 'b', source: 'group', name: 'Marketing' },
				{ id: 3, uuid: 'c', source: 'default', name: 'Welcome' },
			],
		})
		mockApi.getActiveDashboard.mockResolvedValue({ data: null })

		await store.loadDashboards()

		expect(mockApi.getVisibleDashboards).toHaveBeenCalledTimes(1)
		expect(store.dashboards).toHaveLength(3)
		expect(store.dashboards[0].source).toBe('user')
		expect(store.dashboards[1].source).toBe('group')
		expect(store.dashboards[2].source).toBe('default')
	})

	it('asks for the active dashboard without waiting for the list', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		let answerList
		mockApi.getVisibleDashboards.mockReturnValue(
			new Promise((resolve) => {
				answerList = resolve
			}),
		)
		mockApi.getActiveDashboard.mockResolvedValue({
			data: { dashboard: { id: 1, uuid: 'a' }, placements: [{ id: 9 }] },
		})

		const load = store.loadDashboards()
		await Promise.resolve()
		expect(mockApi.getActiveDashboard).toHaveBeenCalledTimes(1)

		answerList({ data: [{ id: 1, uuid: 'a', source: 'user', name: 'Mine' }] })
		await load

		expect(store.dashboards).toHaveLength(1)
		expect(store.widgetPlacements).toEqual([{ id: 9 }])
	})

	it('falls back to /api/dashboards and tags rows as `source: "user"`', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		mockApi.getVisibleDashboards.mockRejectedValue(new Error('404'))
		mockApi.getDashboards.mockResolvedValue({
			data: [
				{ id: 1, uuid: 'a', name: 'Mine' },
				{ id: 2, uuid: 'b', name: 'Other' },
			],
		})
		mockApi.getActiveDashboard.mockResolvedValue({ data: null })

		await store.loadDashboards()

		expect(mockApi.getVisibleDashboards).toHaveBeenCalled()
		expect(mockApi.getDashboards).toHaveBeenCalled()
		expect(store.dashboards).toHaveLength(2)
		// Legacy payloads receive `source: 'user'` so getters still work.
		expect(store.dashboards.every((d) => d.source === 'user')).toBe(true)
	})
})

describe('useDashboardStore — resolveActive (REQ-DASH-018)', () => {
	const make = (overrides = {}) => ({
		id: overrides.id ?? overrides.uuid,
		uuid: overrides.uuid,
		source: 'user',
		isDefault: 0,
		groupId: null,
		...overrides,
	})

	it('returns null when there are no dashboards', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		expect(store.resolveActive).toBeNull()
	})

	it('step 1: honours the chosen start dashboard if still visible', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			make({ uuid: 'd', source: 'default', groupId: 'default', isDefault: 1 }),
			make({ uuid: 'b', source: 'group', groupId: 'eng' }),
		]
		store.startDashboardUuid = 'b'
		store.primaryGroup = 'eng'
		expect(store.resolveActive.uuid).toBe('b')
	})

	it('the dashboard looked at last does not win over the start page', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			make({ uuid: 'team', source: 'group', groupId: 'eng' }),
			make({
				uuid: 'vandaag',
				source: 'default',
				groupId: 'default',
				isDefault: 1,
			}),
		]
		store.activeDashboard = { id: 'team' }
		store.primaryGroup = 'support'
		expect(store.resolveActive.uuid).toBe('vandaag')
	})

	it('a start dashboard that is no longer visible falls through', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			make({
				uuid: 'vandaag',
				source: 'default',
				groupId: 'default',
				isDefault: 1,
			}),
		]
		store.startDashboardUuid = 'deleted'
		expect(store.resolveActive.uuid).toBe('vandaag')
	})

	it('step 2: primary-group default beats default-group default', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.primaryGroup = 'eng'
		store.dashboards = [
			make({ uuid: 'd', source: 'default', groupId: 'default', isDefault: 1 }),
			make({ uuid: 'g', source: 'group', groupId: 'eng', isDefault: 1 }),
		]
		expect(store.resolveActive.uuid).toBe('g')
	})

	it('step 3: falls through to default-group default when primary group has none', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.primaryGroup = 'support'
		store.dashboards = [
			make({ uuid: 'd', source: 'default', groupId: 'default', isDefault: 1 }),
		]
		expect(store.resolveActive.uuid).toBe('d')
	})

	it('step 4: first group-shared in primary group when no defaults exist', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.primaryGroup = 'eng'
		store.dashboards = [
			make({ uuid: 'g1', source: 'group', groupId: 'eng', isDefault: 0 }),
			make({ uuid: 'g2', source: 'group', groupId: 'eng', isDefault: 0 }),
		]
		expect(store.resolveActive.uuid).toBe('g1')
	})

	it('step 5: first default-group dashboard when nothing in primary group', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.primaryGroup = 'orphan'
		store.dashboards = [
			make({
				uuid: 'd1',
				source: 'default',
				groupId: 'default',
				isDefault: 0,
			}),
			make({
				uuid: 'd2',
				source: 'default',
				groupId: 'default',
				isDefault: 0,
			}),
		]
		expect(store.resolveActive.uuid).toBe('d1')
	})

	it('step 6: first personal dashboard when no group/default rows exist', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.primaryGroup = ''
		store.dashboards = [make({ uuid: 'mine', source: 'user' })]
		expect(store.resolveActive.uuid).toBe('mine')
	})
})

describe('useDashboardStore — persistActivePreference (REQ-DASH-019)', () => {
	it('POSTs the uuid to /api/dashboards/active fire-and-forget', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		mockApi.setActiveDashboardPreference.mockResolvedValue({
			data: { status: 'success' },
		})

		store.persistActivePreference('uuid-xyz')

		expect(mockApi.setActiveDashboardPreference).toHaveBeenCalledWith('uuid-xyz')
	})

	it('passes empty string when called with no uuid (clears the preference)', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		mockApi.setActiveDashboardPreference.mockResolvedValue({
			data: { status: 'success' },
		})

		store.persistActivePreference('')

		expect(mockApi.setActiveDashboardPreference).toHaveBeenCalledWith('')
	})

	it('swallows network errors so a failed POST does not break the UI', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		mockApi.setActiveDashboardPreference.mockRejectedValue(new Error('boom'))

		// Returns void synchronously; rejection is caught internally.
		const ret = store.persistActivePreference('uuid-xyz')
		expect(ret).toBeUndefined()
		// Settle the rejected promise so the test doesn't leak an unhandled rejection.
		await new Promise((resolve) => setTimeout(resolve, 0))
	})
})

describe('useDashboardStore — a dashboard the address names', () => {
	it('is opened after the first load, so the stored preference does not replace it', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()

		mockApi.getVisibleDashboards.mockResolvedValue({
			data: [
				{ id: 35, uuid: 'linked', source: 'user', name: 'Route check' },
				{ id: 36, uuid: 'stored', source: 'user', name: 'Andere' },
			],
		})
		mockApi.getActiveDashboard.mockResolvedValue({
			data: {
				dashboard: { id: 36, uuid: 'stored' },
				placements: [{ id: 9 }],
				permissionLevel: 'full',
			},
		})
		mockApi.getDashboardById.mockResolvedValue({
			data: {
				dashboard: { id: 35, uuid: 'linked' },
				placements: [],
				permissionLevel: 'full',
				isOwner: true,
			},
		})
		mockApi.activateDashboard.mockResolvedValue({ data: {} })
		mockApi.setActiveDashboardPreference.mockResolvedValue({ data: {} })

		await store.openDashboard('35')
		expect(mockApi.getDashboardById).not.toHaveBeenCalled()
		await store.loadDashboards()

		expect(store.activeDashboard.uuid).toBe('linked')
		expect(store.widgetPlacements).toEqual([])
		expect(mockApi.setActiveDashboardPreference).toHaveBeenCalledWith('linked')
	})

	it('is opened at once when the first load has finished', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.loadedOnce = true
		mockApi.getDashboardById.mockResolvedValue({
			data: {
				dashboard: { id: 35, uuid: 'linked' },
				placements: [],
				permissionLevel: 'full',
				isOwner: true,
			},
		})
		mockApi.setActiveDashboardPreference.mockResolvedValue({ data: {} })

		await store.openDashboard(35)

		expect(store.activeDashboard.uuid).toBe('linked')
		expect(store.requestedDashboardId).toBeNull()
	})

	it('is found by its uuid, also when the uuid starts with digits', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.loadedOnce = true
		store.dashboards = [
			{ id: 3, uuid: 'other', source: 'user' },
			{ id: 41, uuid: '3f6b2d84-0d03', source: 'shared' },
		]
		mockApi.getDashboardById.mockResolvedValue({
			data: {
				dashboard: { id: 41, uuid: '3f6b2d84-0d03' },
				placements: [],
				permissionLevel: 'view_only',
				isOwner: false,
			},
		})
		mockApi.setActiveDashboardPreference.mockResolvedValue({ data: {} })

		await store.openDashboard('3f6b2d84-0d03')

		expect(mockApi.getDashboardById).toHaveBeenCalledWith(41)
		expect(store.activeDashboard.uuid).toBe('3f6b2d84-0d03')
	})

	it('leaves an unknown uuid alone instead of asking the API for its leading digits', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.loadedOnce = true
		store.dashboards = [{ id: 3, uuid: 'other', source: 'user' }]
		store.activeDashboard = { id: 3, uuid: 'other' }

		await store.openDashboard('3f6b2d84-unknown')

		expect(mockApi.getDashboardById).not.toHaveBeenCalled()
		expect(store.activeDashboard.uuid).toBe('other')
	})
})

describe('dashboardIdForAddress', () => {
	it('resolves a uuid, keeps a numeric id and drops anything else', async () => {
		const { dashboardIdForAddress } = await import('../dashboard.js')
		const rows = [{ id: 7, uuid: 'abc' }]
		expect(dashboardIdForAddress(rows, 'abc')).toBe(7)
		expect(dashboardIdForAddress(rows, '12')).toBe('12')
		expect(dashboardIdForAddress(rows, 12)).toBe(12)
		expect(dashboardIdForAddress(rows, '3f6b')).toBeNull()
		expect(dashboardIdForAddress(rows, null)).toBeNull()
	})
})

describe('useDashboardStore — switchDashboard wires the active-pref POST', () => {
	it('calls setActiveDashboardPreference with the new uuid after a successful switch', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			{ id: 'd-1', uuid: 'uuid-1', source: 'user', isOwner: true },
		]

		mockApi.activateDashboard.mockResolvedValue({ data: { status: 'ok' } })
		mockApi.getDashboardById.mockResolvedValue({
			data: {
				dashboard: { id: 'd-1', uuid: 'uuid-1' },
				placements: [],
				permissionLevel: 'full',
				isOwner: true,
				sharedBy: null,
			},
		})
		mockApi.setActiveDashboardPreference.mockResolvedValue({
			data: { status: 'success' },
		})

		await store.switchDashboard('d-1')

		expect(mockApi.setActiveDashboardPreference).toHaveBeenCalledWith('uuid-1')
	})

	it('asks for the dashboard and persists the active flag at the same time, not one after the other', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			{ id: 'd-2', uuid: 'uuid-2', source: 'user', isOwner: true },
		]

		let releaseActivate
		mockApi.activateDashboard.mockReturnValue(
			new Promise((resolve) => {
				releaseActivate = resolve
			}),
		)
		mockApi.getDashboardById.mockResolvedValue({
			data: {
				dashboard: { id: 'd-2', uuid: 'uuid-2' },
				placements: [{ id: 7 }],
				permissionLevel: 'full',
				isOwner: true,
				sharedBy: null,
			},
		})
		mockApi.setActiveDashboardPreference.mockResolvedValue({
			data: { status: 'success' },
		})

		const switching = store.switchDashboard('d-2')
		await Promise.resolve()
		// The read went out while the activate is still pending.
		expect(mockApi.getDashboardById).toHaveBeenCalledWith('d-2')
		expect(mockApi.activateDashboard).toHaveBeenCalledWith('d-2')

		releaseActivate({ data: { status: 'ok' } })
		await switching
		expect(store.widgetPlacements).toEqual([{ id: 7 }])
		expect(store.loading).toBe(false)
	})

	it('a failed activate still fails the switch and leaves the dashboard as it was', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = [
			{ id: 'd-3', uuid: 'uuid-3', source: 'user', isOwner: true },
		]
		store.activeDashboard = { id: 'd-0', uuid: 'uuid-0' }

		mockApi.activateDashboard.mockRejectedValue(new Error('500'))
		mockApi.getDashboardById.mockResolvedValue({
			data: {
				dashboard: { id: 'd-3', uuid: 'uuid-3' },
				placements: [],
				permissionLevel: 'full',
				isOwner: true,
				sharedBy: null,
			},
		})
		mockApi.setActiveDashboardPreference.mockClear()

		await store.switchDashboard('d-3')

		expect(store.activeDashboard.uuid).toBe('uuid-0')
		expect(mockApi.setActiveDashboardPreference).not.toHaveBeenCalled()
		expect(store.loading).toBe(false)
	})

	it('does NOT call the legacy activate endpoint for a group/default dashboard', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		// Group/default rows have user_id NULL → isOwner false; the legacy
		// id-based activate would 400 with "Access denied".
		store.dashboards = [
			{ id: 1, uuid: 'group-uuid', source: 'group', isOwner: false },
		]

		mockApi.getDashboardById.mockResolvedValue({
			data: {
				dashboard: { id: 1, uuid: 'group-uuid' },
				placements: [],
				permissionLevel: 'view',
				isOwner: false,
				sharedBy: 'someone',
			},
		})
		mockApi.setActiveDashboardPreference.mockResolvedValue({
			data: { status: 'success' },
		})

		await store.switchDashboard(1)

		expect(mockApi.activateDashboard).not.toHaveBeenCalled()
		expect(mockApi.setActiveDashboardPreference).toHaveBeenCalledWith(
			'group-uuid',
		)
	})
})

describe('useDashboardStore — setGroupDashboardDefault (REQ-DASH-015)', () => {
	const seed = () => [
		{ id: 1, uuid: 'a', source: 'group', groupId: 'marketing', isDefault: 1 },
		{ id: 2, uuid: 'b', source: 'group', groupId: 'marketing', isDefault: 0 },
		{ id: 3, uuid: 'c', source: 'group', groupId: 'marketing', isDefault: 0 },
		// Different group — must NOT be touched.
		{ id: 4, uuid: 'x', source: 'group', groupId: 'sales', isDefault: 1 },
		// Personal — must NOT be touched.
		{ id: 5, uuid: 'p', source: 'user', groupId: null, isDefault: 0 },
	]

	it('optimistically flips target → 1 and every other row in the same group → 0 on success', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = seed()
		mockApi.setGroupDashboardDefault.mockResolvedValue({
			data: { status: 'ok' },
		})

		await store.setGroupDashboardDefault('marketing', 'c')

		const byUuid = Object.fromEntries(store.dashboards.map((d) => [d.uuid, d]))
		expect(byUuid.a.isDefault).toBe(0)
		expect(byUuid.b.isDefault).toBe(0)
		expect(byUuid.c.isDefault).toBe(1)
		// Untouched scopes remain stable.
		expect(byUuid.x.isDefault).toBe(1)
		expect(byUuid.p.isDefault).toBe(0)
		expect(mockApi.setGroupDashboardDefault).toHaveBeenCalledWith(
			'marketing',
			'c',
		)
	})

	it('rolls back the snapshot on a 4xx/5xx and re-throws', async () => {
		const { useDashboardStore } = await import('../dashboard.js')
		const store = useDashboardStore()
		store.dashboards = seed()
		mockApi.setGroupDashboardDefault.mockRejectedValue(new Error('403'))

		await expect(
			store.setGroupDashboardDefault('marketing', 'c'),
		).rejects.toThrow('403')

		const byUuid = Object.fromEntries(store.dashboards.map((d) => [d.uuid, d]))
		// Snapshot restored.
		expect(byUuid.a.isDefault).toBe(1)
		expect(byUuid.b.isDefault).toBe(0)
		expect(byUuid.c.isDefault).toBe(0)
		// Other group untouched.
		expect(byUuid.x.isDefault).toBe(1)
	})
})
