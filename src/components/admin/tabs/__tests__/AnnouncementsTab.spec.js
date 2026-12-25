/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Announcements tab: every announcement with its status, the form as a
 * section, End now, Delete, Seen and confirmed, and its state in the fragment
 * (announcements-managed-in-settings REQ-ANN-006, REQ-ANN-008, REQ-ANN-009).
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const api = vi.hoisted(() => ({
	manageList: vi.fn(),
	update: vi.fn(),
	remove: vi.fn(),
	receipts: vi.fn(),
	receiptCounts: vi.fn(),
	acknowledgedWidgets: vi.fn(),
}))
vi.mock('../../../../utils/logger.js', () => ({ logger: { error: vi.fn() } }))
vi.mock('../../../../services/announcementsApi.js', () => ({
	announcementsApi: api,
}))
vi.mock('../../../../dialogs/AnnouncementDialog.vue', () => ({
	default: { name: 'AnnouncementDialog', render: () => null },
}))

const {
	default: AnnouncementsTab,
	announcementStatus,
	announcementsFragment,
	filterAnnouncements,
} = await import('../AnnouncementsTab.vue')

function t(_app, text, vars = {}) {
	return text.replace(/{(\w+)}/g, (_m, key) => vars[key] ?? `{${key}}`)
}

/**
 * A `this` for the tab's methods.
 *
 * @return {object}
 */
function context() {
	const ctx = {
		t,
		filter: 'active',
		items: [],
		loading: false,
		error: '',
		editing: null,
		receiptsOf: null,
		receipts: null,
		widgets: [],
		widgetsError: '',
		openWidgetItem: null,
		deleteTarget: null,
		deleteAnswer: null,
	}
	for (const [name, method] of Object.entries(AnnouncementsTab.methods)) {
		ctx[name] = method.bind(ctx)
	}
	return ctx
}

describe('AnnouncementsTab', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('names each announcement draft, scheduled, active or ended', () => {
		const now = new Date('2026-11-27T12:00:00Z')
		expect(announcementStatus({ status: 'draft' }, now)).toBe('draft')
		expect(
			announcementStatus(
				{
					status: 'published',
					publishAt: '2026-12-01T08:00:00Z',
					expiresAt: '2026-12-05T08:00:00Z',
				},
				now,
			),
		).toBe('scheduled')
		expect(
			announcementStatus(
				{ status: 'published', expiresAt: '2026-12-05T08:00:00Z' },
				now,
			),
		).toBe('active')
		expect(
			announcementStatus(
				{ status: 'published', expiresAt: '2026-11-27T11:00:00Z' },
				now,
			),
		).toBe('ended')
	})

	it('reads its state from the fragment', () => {
		expect(announcementsFragment('#announcements')).toEqual({
			uuid: '',
			section: '',
		})
		expect(announcementsFragment('#announcements/abc')).toEqual({
			uuid: 'abc',
			section: 'edit',
		})
		expect(announcementsFragment('#announcements/abc/receipts')).toEqual({
			uuid: 'abc',
			section: 'receipts',
		})
		expect(announcementsFragment('#sharing/abc')).toEqual({
			uuid: '',
			section: '',
		})
	})

	it('loads every announcement for the list, with its seen and confirmed counts', async () => {
		api.manageList.mockResolvedValue([
			{ uuid: 'a', title: 'Onderhoud' },
			{ uuid: 'b', title: 'Nieuw' },
		])
		api.receiptCounts.mockResolvedValue({
			a: { seen: 3, confirmed: 2, audience: 164 },
		})
		const ctx = context()
		await ctx.load()
		expect(api.receiptCounts).toHaveBeenCalledWith(['a', 'b'])
		expect(ctx.items).toEqual([
			{
				uuid: 'a',
				title: 'Onderhoud',
				seenCount: 3,
				confirmedCount: 2,
				audienceCount: 164,
			},
			{
				uuid: 'b',
				title: 'Nieuw',
				seenCount: 0,
				confirmedCount: 0,
				audienceCount: null,
			},
		])
		// Board LpAnnouncements: "151 of 164" once seen, the bare count before.
		expect(ctx.seenOf(ctx.items[0])).toBe('3 of 164')
		expect(ctx.seenOf(ctx.items[1])).toBe('0')
		expect(ctx.seenOf({ seenCount: 5 })).toBe('5')
		api.receiptCounts.mockRejectedValue(new Error('500'))
		await ctx.load()
		expect(ctx.items).toHaveLength(2)
		expect(ctx.items[0].seenCount).toBeUndefined()
		api.manageList.mockRejectedValue(new Error('403'))
		await ctx.load()
		expect(ctx.error).toBe('The announcements could not be loaded.')
	})

	it('opens the form for a new and a stored announcement, with the fragment', () => {
		const replace = vi.spyOn(globalThis.history, 'replaceState')
		const ctx = context()
		ctx.openForm(null)
		expect(ctx.editing).toEqual({ uuid: '' })
		ctx.openForm({ uuid: 'abc', title: 'X' })
		expect(ctx.editing.uuid).toBe('abc')
		expect(replace).toHaveBeenLastCalledWith(null, '', '#announcements/abc')
		ctx.closeForm()
		expect(ctx.editing).toBeNull()
	})

	it('ends an announcement now and deletes one after asking', async () => {
		api.manageList.mockResolvedValue([])
		const ctx = context()
		await ctx.endNow({ uuid: 'abc' })
		expect(api.update).toHaveBeenCalledWith('abc', {
			expiresAt: expect.any(String),
		})

		globalThis.confirm = vi.fn(() => true)
		let asked = ctx.remove({ uuid: 'abc', title: 'X' })
		expect(ctx.deleteTarget).toEqual({ uuid: 'abc', title: 'X' })
		expect(AnnouncementsTab.computed.deleteQuestion.call(ctx)).toBe(
			'Delete the announcement "X"?',
		)
		ctx.answerDelete(false)
		expect(await asked).toBe(false)
		expect(ctx.deleteTarget).toBeNull()
		expect(api.remove).not.toHaveBeenCalled()
		expect(globalThis.confirm).not.toHaveBeenCalled()

		asked = ctx.remove({ uuid: 'abc', title: 'X' })
		ctx.answerDelete(true)
		expect(await asked).toBe(true)
		expect(api.remove).toHaveBeenCalledWith('abc')
	})

	it('settles an open delete question as declined when a second one is asked', async () => {
		const ctx = context()
		const first = ctx.remove({ uuid: 'a', title: 'A' })
		const second = ctx.remove({ uuid: 'b', title: 'B' })
		expect(await first).toBe(false)
		expect(ctx.deleteTarget).toEqual({ uuid: 'b', title: 'B' })
		ctx.answerDelete(true)
		expect(await second).toBe(true)
		expect(api.remove).toHaveBeenCalledTimes(1)
		expect(api.remove).toHaveBeenCalledWith('b')
	})

	it('keeps active, scheduled, ended or all announcements under Show, a draft under All only (LpAnnouncements)', () => {
		const now = new Date('2026-11-27T12:00:00Z')
		const items = [
			{
				uuid: 'a',
				status: 'published',
				publishAt: '2026-11-20T08:00:00Z',
				expiresAt: '2026-11-30T17:00:00Z',
			},
			{
				uuid: 's',
				status: 'published',
				publishAt: '2026-12-01T08:00:00Z',
				expiresAt: '2026-12-05T17:00:00Z',
			},
			{ uuid: 'e', status: 'published', expiresAt: '2026-11-01T17:00:00Z' },
			{ uuid: 'd', status: 'draft' },
		]
		const ids = (filter) =>
			filterAnnouncements(items, filter, now).map((item) => item.uuid)
		expect(ids('active')).toEqual(['a'])
		expect(ids('scheduled')).toEqual(['s'])
		expect(ids('ended')).toEqual(['e'])
		expect(ids('all')).toEqual(['a', 's', 'e', 'd'])
	})

	it('writes the status pill with its period', () => {
		const ctx = context()
		ctx.now = () => new Date('2026-11-27T12:00:00Z')
		expect(
			ctx.statusPill({
				status: 'published',
				publishAt: '2026-11-20T08:00:00Z',
				expiresAt: '2026-11-30T17:00:00Z',
			}),
		).toMatch(/^Active · .+ to .+$/)
		expect(
			ctx.statusPill({
				status: 'published',
				expiresAt: '2026-11-30T17:00:00Z',
			}),
		).toMatch(/^Active · until .+$/)
		expect(
			ctx.statusPill({
				status: 'published',
				publishAt: '2026-12-01T08:00:00Z',
				expiresAt: '2026-12-05T17:00:00Z',
			}),
		).toMatch(/^Scheduled · .+$/)
		expect(
			ctx.statusPill({
				status: 'published',
				expiresAt: '2026-11-01T17:00:00Z',
			}),
		).toMatch(/^Ended · .+$/)
		expect(ctx.statusPill({ status: 'draft' })).toBe('Draft')
	})

	it('ends and deletes from the form, and shows a saved announcement under its own Show filter', async () => {
		api.manageList.mockResolvedValue([])
		const ctx = context()
		ctx.now = () => new Date('2026-11-27T12:00:00Z')
		ctx.editing = { uuid: 'abc', title: 'X' }
		await ctx.endFromForm()
		expect(api.update).toHaveBeenCalledWith('abc', {
			expiresAt: expect.any(String),
		})
		expect(ctx.editing).toBeNull()

		ctx.editing = { uuid: 'abc', title: 'X' }
		let asked = ctx.removeFromForm()
		ctx.answerDelete(false)
		await asked
		expect(api.remove).not.toHaveBeenCalled()
		expect(ctx.editing).not.toBeNull()
		asked = ctx.removeFromForm()
		ctx.answerDelete(true)
		await asked
		expect(api.remove).toHaveBeenCalledWith('abc')
		expect(ctx.editing).toBeNull()

		await ctx.onSaved({
			status: 'published',
			publishAt: '2026-12-01T08:00:00Z',
			expiresAt: '2026-12-05T17:00:00Z',
		})
		expect(ctx.filter).toBe('scheduled')
		await ctx.onSaved({ status: 'draft' })
		expect(ctx.filter).toBe('all')
	})

	it('shows who confirmed one announcement', async () => {
		api.receipts.mockResolvedValue({
			acknowledgedCount: 1,
			pendingCount: 1,
			rows: [],
		})
		const ctx = context()
		await ctx.openReceipts({ uuid: 'abc', title: 'X' })
		expect(ctx.receiptsOf.uuid).toBe('abc')
		expect(ctx.receipts.acknowledgedCount).toBe(1)
		api.receipts.mockRejectedValue(new Error('400'))
		await ctx.openReceipts({ uuid: 'abc', title: 'X' })
		expect(ctx.receipts.error).toBeTruthy()
	})

	it('lists the widgets that ask for confirmation and opens one (REQ-ACK-008)', async () => {
		const row = {
			announcementKey: 'ak-1',
			title: 'New expense rules',
			dashboard: 'Intranet',
			acknowledgedCount: 3,
			pendingCount: 2,
		}
		api.acknowledgedWidgets.mockResolvedValue([row])
		const ctx = context()
		await ctx.loadWidgets()
		expect(ctx.widgets).toEqual([row])
		ctx.openWidget(row)
		expect(ctx.openWidgetItem).toBe(row)

		api.acknowledgedWidgets.mockRejectedValue(new Error('403'))
		await ctx.loadWidgets()
		expect(ctx.widgets).toEqual([])
		expect(ctx.widgetsError).toBe(
			'The widgets that ask for confirmation could not be loaded.',
		)
	})
})
