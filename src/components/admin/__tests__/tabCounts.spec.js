/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin tab numbers follow the lists after a create or delete (#3463).
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
 */

import { describe, expect, it, vi } from 'vitest'
import AdminSettings from '../AdminSettings.vue'
import RolePermissionsSection from '../RolePermissionsSection.vue'
import AnnouncementsTab from '../tabs/AnnouncementsTab.vue'
import KioskTab from '../tabs/KioskTab.vue'
import TemplatesPage from '../tabs/TemplatesPage.vue'
import { withTabCount } from '../../../utils/adminTabCounts.js'

describe('AdminSettings tab numbers (#3463)', () => {
	it("takes a list's new number for a tab the server counted, and none for another", () => {
		const ctx = { liveTabCounts: null, tabCounts: { kiosk: 0, templates: 2 } }
		AdminSettings.methods.setTabCount.call(ctx, 'kiosk', 1)
		expect(ctx.liveTabCounts).toEqual({ kiosk: 1, templates: 2 })
		AdminSettings.methods.setTabCount.call(ctx, 'sharing', 4)
		AdminSettings.methods.setTabCount.call(ctx, 'templates', -1)
		AdminSettings.methods.setTabCount.call(ctx, 'templates', 1.5)
		expect(ctx.liveTabCounts).toEqual({ kiosk: 1, templates: 2 })
		const empty = { liveTabCounts: null, tabCounts: [] }
		AdminSettings.methods.setTabCount.call(empty, 'kiosk', 1)
		expect(empty.liveTabCounts).toBeNull()
	})

	it('provides the callback to the tabs and draws the live numbers on the pills', () => {
		const ctx = { setTabCount: vi.fn() }
		AdminSettings.provide.call(ctx).launchpadTabCount('kiosk', 3)
		expect(ctx.setTabCount).toHaveBeenCalledWith('kiosk', 3)
	})
})

describe('the lists report their number once loaded (#3463)', () => {
	const report = (component, id, ctx) => {
		const launchpadTabCount = vi.fn()
		component.watch.tabCountReport.call(
			{ launchpadTabCount },
			component.computed.tabCountReport.call(ctx),
		)
		return launchpadTabCount.mock.calls
			.filter((call) => call[0] === id)
			.map((call) => call[1])
	}

	it('Announcements counts the live ones, as the server does', () => {
		const now = () => new Date('2026-12-08T12:00:00Z')
		const items = [
			{
				status: 'published',
				publishAt: '2026-12-01T00:00:00Z',
				expiresAt: '2026-12-31T00:00:00Z',
			},
			{
				status: 'published',
				publishAt: '2026-12-20T00:00:00Z',
				expiresAt: '2026-12-31T00:00:00Z',
			},
			{ status: 'draft', publishAt: null, expiresAt: '2026-12-31T00:00:00Z' },
		]
		expect(
			report(AnnouncementsTab, 'announcements', {
				loading: false,
				items,
				now,
			}),
		).toEqual([1])
		expect(
			report(AnnouncementsTab, 'announcements', { loading: true, items, now }),
		).toEqual([])
	})

	it('Templates, Kiosk and Roles count their rows, never before the first load', () => {
		expect(
			report(TemplatesPage, 'templates', {
				templatesLoaded: true,
				templates: [{}, {}],
			}),
		).toEqual([2])
		expect(
			report(TemplatesPage, 'templates', {
				templatesLoaded: false,
				templates: [],
			}),
		).toEqual([])
		expect(
			report(KioskTab, 'kiosk', { playlistsLoaded: true, playlists: [{}] }),
		).toEqual([1])
		expect(
			report(KioskTab, 'kiosk', { playlistsLoaded: false, playlists: [] }),
		).toEqual([])
		expect(
			report(RolePermissionsSection, 'roles-permissions', {
				permissionsLoaded: true,
				store: { permissions: [{}, {}, {}] },
			}),
		).toEqual([3])
		expect(
			report(RolePermissionsSection, 'roles-permissions', {
				permissionsLoaded: false,
				store: { permissions: [] },
			}),
		).toEqual([])
	})

	it('stays quiet outside the admin page, where nothing provides the callback', () => {
		expect(() =>
			KioskTab.watch.tabCountReport.call({ launchpadTabCount: null }, 2),
		).not.toThrow()
	})
})

describe('withTabCount (#3463)', () => {
	it('answers the new numbers, or null when nothing changes', () => {
		expect(withTabCount({ kiosk: 0 }, 'kiosk', 2)).toEqual({ kiosk: 2 })
		expect(withTabCount({ kiosk: 2 }, 'kiosk', 2)).toBeNull()
		expect(withTabCount({ kiosk: 0 }, 'sharing', 2)).toBeNull()
		expect(withTabCount([], 'kiosk', 2)).toBeNull()
		expect(withTabCount(null, 'kiosk', 2)).toBeNull()
		expect(withTabCount({ kiosk: 0 }, 'kiosk', -1)).toBeNull()
	})
})
