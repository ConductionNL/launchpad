/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The More menu folds its Dashboards column on every open, except when it
 * opens for the first-visit tour, which points at New dashboard below the
 * full list (REQ-SHELL-010).
 */

import { describe, expect, it } from 'vitest'
import { favouriteDashboardsMixin } from '../favouriteDashboards.js'

const fold = favouriteDashboardsMixin.methods.foldDashboards

describe('foldDashboards', () => {
	it('folds the column when the menu opens as usual', () => {
		const menu = { dashboardsExpanded: true }
		fold.call(menu)
		expect(menu.dashboardsExpanded).toBe(false)
		fold.call(menu, { forTour: false })
		expect(menu.dashboardsExpanded).toBe(false)
	})

	it('lists every dashboard when the menu opens for the tour', () => {
		const menu = { dashboardsExpanded: false }
		fold.call(menu, { forTour: true })
		expect(menu.dashboardsExpanded).toBe(true)
	})
})
