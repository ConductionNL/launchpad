import fs from 'node:fs'
import path from 'node:path'
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */
import { describe, expect, it } from 'vitest'
import { draftChanges } from '../../utils/editDraft.js'
import { asStored, findDashboards } from '../cnPageMigration.js'
import { foldEditPage, foldIntoDraft, toEditPage } from '../editCanvas.js'

const tile = {
	id: 1,
	widgetId: 'tile',
	gridX: 0,
	gridY: 0,
	gridWidth: 2,
	gridHeight: 2,
	content: { title: 'Mail', url: '/apps/mail/' },
	isCompulsory: 1,
}
const text = {
	id: 2,
	widgetId: 'text',
	gridX: 2,
	gridY: 0,
	gridWidth: 4,
	gridHeight: 2,
	content: { text: 'Hi' },
	customTitle: 'Intro',
	visibility: { groups: ['staff'] },
}

function moved(page, id, geometry) {
	return {
		...page,
		widgets: page.widgets.map((w) =>
			String(w.id) === String(id) ? { ...w, ...geometry } : w,
		),
	}
}

describe('editCanvas', () => {
	it('reads the draft as cnPage v1 with the column count', () => {
		const page = toEditPage([tile, text], 8)
		expect(page).toMatchObject({ version: 1, columns: 8 })
		expect(page.widgets.map((w) => w.type)).toEqual(['tile', 'text'])
	})

	it('folds an unchanged page back to the same draft', () => {
		const result = foldEditPage([tile, text], toEditPage([tile, text]))
		expect(result.placements).toEqual([tile, text])
		expect(result).toMatchObject({
			moved: [],
			configured: [],
			removed: [],
			added: [],
		})
	})

	it('a move writes only the grid numbers', () => {
		const page = moved(toEditPage([tile, text]), 2, { gridX: 6, gridY: 1 })
		const result = foldEditPage([tile, text], page)
		expect(result.placements[1]).toEqual({ ...text, gridX: 6, gridY: 1 })
		expect(result.moved).toEqual(['2'])
		expect(result.configured).toEqual([])
	})

	it('a configure writes content and chrome, and keeps every other key', () => {
		const page = toEditPage([tile, text])
		page.widgets[1].content = { text: 'Hello' }
		page.widgets[1].customTitle = 'Welcome'
		const result = foldEditPage([tile, text], page)
		expect(result.placements[1]).toEqual({
			...text,
			content: { text: 'Hello' },
			customTitle: 'Welcome',
		})
		expect(result.placements[1].visibility).toEqual({ groups: ['staff'] })
		expect(result.configured).toEqual(['2'])
	})

	it('keeps a key the editor dropped from a widget', () => {
		const page = toEditPage([tile, text])
		delete page.widgets[0].isCompulsory
		expect(foldEditPage([tile, text], page).placements[0]).toEqual(tile)
	})

	it('a removal leaves the draft, an addition joins it', () => {
		const page = toEditPage([tile, text])
		page.widgets = [
			page.widgets[0],
			{
				id: 'new-1',
				type: 'label',
				gridX: 0,
				gridY: 2,
				gridWidth: 3,
				gridHeight: 1,
				content: { text: 'New' },
			},
		]
		const result = foldEditPage([tile, text], page)
		expect(result.removed).toEqual(['2'])
		expect(result.added).toEqual(['new-1'])
		expect(result.placements[1]).toEqual({
			id: 'new-1',
			widgetId: 'label',
			gridX: 0,
			gridY: 2,
			gridWidth: 3,
			gridHeight: 1,
			content: { text: 'New' },
		})
	})

	it('a key-order-only change in content is no configure', () => {
		const original = { ...text, content: { a: 1, b: 2 } }
		const page = toEditPage([original])
		page.widgets[0].content = { b: 2, a: 1 }
		expect(foldEditPage([original], page).configured).toEqual([])
	})

	it('the draft pill counts a folded move once, and an unchanged fold as nothing (REQ-EDIT-001)', () => {
		const stored = { placements: [tile, text], columns: 12 }
		const still = foldEditPage(stored.placements, toEditPage(stored.placements))
		expect(
			draftChanges(stored, { placements: still.placements, columns: 12 })
				.count,
		).toBe(0)
		const move = foldEditPage(
			stored.placements,
			moved(toEditPage(stored.placements), 1, { gridX: 8 }),
		)
		expect(
			draftChanges(stored, { placements: move.placements, columns: 12 }).count,
		).toBe(1)
	})

	it('folds every seeded dashboard back unchanged', () => {
		const dir = path.resolve(__dirname, '../../../data/demo-seed')
		let checked = 0
		for (const file of fs
			.readdirSync(dir)
			.filter((name) => name.endsWith('.json'))) {
			for (const dashboard of findDashboards(
				JSON.parse(fs.readFileSync(path.join(dir, file), 'utf8')),
			)) {
				const placements = dashboard.widgets.map(asStored)
				const result = foldEditPage(
					placements,
					toEditPage(placements, dashboard.gridColumns || 12),
				)
				expect(result.placements).toEqual(placements)
				expect(result).toMatchObject({
					moved: [],
					configured: [],
					removed: [],
					added: [],
				})
				checked++
			}
		}
		expect(checked).toBeGreaterThan(30)
	})

	describe('foldIntoDraft', () => {
		const off = {
			id: 3,
			widgetId: 'clock',
			gridX: 0,
			gridY: 4,
			gridWidth: 2,
			gridHeight: 2,
			content: {},
			isVisible: 0,
		}

		it('keeps a switched-off placement, which never reaches the canvas', () => {
			const page = moved(toEditPage([tile, text]), 1, { gridY: 2 })
			const result = foldIntoDraft([tile, off, text], page)
			expect(result.placements).toEqual([{ ...tile, gridY: 2 }, text, off])
			expect(result.removed).toEqual([])
			expect(result.moved).toEqual(['1'])
		})

		it('reads the page the host sends back as the page it got: no change, no undo step', () => {
			const withMin = (p) => ({ ...p, minHeight: 1 })
			const first = toEditPage([tile, text].map(withMin))
			const page = moved(first, 2, { gridX: 6 })
			const next = foldIntoDraft([tile, text], page).placements
			expect(JSON.stringify(toEditPage(next.map(withMin)).widgets)).toBe(
				JSON.stringify(page.widgets),
			)
		})

		it('an undo that brings back a removed placement adds it with all its keys', () => {
			const page = toEditPage([tile, text])
			const result = foldIntoDraft([tile], page)
			expect(result.added).toEqual(['2'])
			expect(result.placements[1]).toEqual(text)
		})
	})
})
