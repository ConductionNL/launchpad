/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Saving a dashboard's settings refreshes that dashboard only: the open
 * dashboard and its placements are never swapped for the server's active
 * one (#3478, which wrote one dashboard's widgets onto Today).
 *
 * @spec openspec/specs/dashboards/spec.md
 */
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../../services/api.js'
import { useDashboardStore } from '../dashboard.js'

vi.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
}))

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

vi.mock('../../utils/logger.js', () => ({
	logger: { error: vi.fn(), warn: vi.fn(), info: vi.fn(), debug: vi.fn() },
}))

vi.mock('../../services/api.js', () => ({
	api: {
		getVisibleDashboards: vi.fn(),
		getDashboards: vi.fn(),
		getActiveDashboard: vi.fn(),
		getDashboardById: vi.fn(),
	},
}))

const PLACEMENTS = [{ id: 1, widgetId: 'notes' }]

/**
 * A store with dashboard 7 open, its placements and a draft on it.
 *
 * @return {object} The store.
 */
function openStore() {
	const store = useDashboardStore()
	store.dashboards = [{ id: 1, name: 'Today', source: 'user' }, { id: 7, name: 'Sprint', source: 'user' }]
	store.activeDashboard = { id: 7, uuid: 'u-7', name: 'Sprint', isOwner: true }
	store.widgetPlacements = PLACEMENTS
	store.draft = { dashboardId: 7, placements: PLACEMENTS }
	return store
}

beforeEach(() => {
	setActivePinia(createPinia())
	vi.clearAllMocks()
	api.getVisibleDashboards.mockResolvedValue({
		data: { items: [{ id: 1, name: 'Today' }, { id: 7, name: 'Sprint renamed' }], quota: { maxDashboards: 5, dashboardsUsed: 2, maxWidgetsPerDashboard: 0 } },
	})
	api.getDashboardById.mockResolvedValue({ data: { dashboard: { id: 7, uuid: 'u-7', name: 'Sprint renamed' }, placements: [] } })
})

describe('refreshSavedDashboard', () => {
	it('keeps the open dashboard, its placements and its draft, and takes its new fields', async () => {
		const store = openStore()

		await store.refreshSavedDashboard(7)

		expect(api.getActiveDashboard).not.toHaveBeenCalled()
		expect(store.activeDashboard).toMatchObject({ id: 7, uuid: 'u-7', name: 'Sprint renamed', isOwner: true })
		expect(store.widgetPlacements).toEqual(PLACEMENTS)
		expect(store.draft).toEqual({ dashboardId: 7, placements: PLACEMENTS })
		expect(store.dashboards.map((d) => d.name)).toEqual(['Today', 'Sprint renamed'])
		expect(store.quota.dashboardsUsed).toBe(2)
	})

	it('refreshes only the list when another dashboard than the open one was saved', async () => {
		const store = openStore()

		await store.refreshSavedDashboard(1)

		expect(api.getDashboardById).not.toHaveBeenCalled()
		expect(store.activeDashboard.name).toBe('Sprint')
		expect(store.widgetPlacements).toEqual(PLACEMENTS)
	})
})
