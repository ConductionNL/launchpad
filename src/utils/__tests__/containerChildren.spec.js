/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The children of a well or tabs widget by key (REQ-WDG-050): their embed
 * subject, every child for the embed form, and Duplicate / Remove at any depth.
 *
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
 */

import { describe, expect, it } from 'vitest'
import {
	addChildIn,
	allChildren,
	childLabel,
	childSubjectId,
	duplicateChildIn,
	findChildIn,
	patchChildIn,
	removeChildIn,
	withChildGeometry,
} from '../containerChildren.js'

const content = {
	title: 'Werk',
	placements: [
		{
			type: 'tile',
			id: 5,
			tileTitle: 'Mail',
			gridX: 0,
			gridY: 0,
			gridWidth: 2,
			gridHeight: 2,
		},
		{
			type: 'text',
			uuid: '12-1',
			content: { title: 'Welkom' },
			gridX: 2,
			gridY: 0,
			gridWidth: 2,
			gridHeight: 3,
		},
	],
	tabs: [
		{
			id: 't1',
			title: 'Team',
			placements: [
				{
					type: 'container',
					uuid: 'w',
					content: { placements: [{ type: 'clock', uuid: 'deep' }] },
				},
			],
		},
	],
}

describe('containerChildren', () => {
	it('names a stored child as <placement>.<key>, and nothing it cannot name', () => {
		expect(childSubjectId(12, { id: 5 })).toBe('12.5')
		expect(childSubjectId('12', { uuid: '12-1' })).toBe('12.12-1')
		expect(childSubjectId(12, { type: 'tile' })).toBe('')
		expect(childSubjectId('draft-1', { uuid: 'a' })).toBe('')
		expect(childSubjectId(null, { uuid: 'a' })).toBe('')
		expect(childSubjectId(12, { uuid: 'a b' })).toBe('')
	})

	it('lists every child at any depth with the titles above it', () => {
		const found = allChildren(content).map(({ child, trail }) => [
			childLabel(child),
			trail,
		])
		expect(found).toEqual([
			['Mail', []],
			['Welkom', []],
			['container', ['Team']],
			['clock', ['Team', 'container']],
		])
		expect(allChildren(null)).toEqual([])
	})

	it('duplicates a child after itself, without its key, below the others', () => {
		const next = duplicateChildIn(content, '5')
		expect(next.placements.map((c) => c.tileTitle ?? c.type)).toEqual([
			'Mail',
			'Mail',
			'text',
		])
		expect(next.placements[1]).toEqual({
			type: 'tile',
			tileTitle: 'Mail',
			gridX: 0,
			gridY: 3,
			gridWidth: 2,
			gridHeight: 2,
		})
		expect(content.placements).toHaveLength(2)
		expect(next.tabs).toBe(content.tabs)
	})

	it('duplicates and removes a child inside a tab and a nested well', () => {
		const doubled = duplicateChildIn(content, 'deep')
		const inner = doubled.tabs[0].placements[0].content.placements
		expect(inner.map((c) => c.type)).toEqual(['clock', 'clock'])
		expect(inner[1].uuid).toBeUndefined()
		expect(content.tabs[0].placements[0].content.placements).toHaveLength(1)

		const removed = removeChildIn(content, 'w')
		expect(removed.tabs[0].placements).toEqual([])
		expect(removed.placements).toBe(content.placements)
	})

	it('changes nothing for an unknown key', () => {
		expect(duplicateChildIn(content, 'nope')).toBeNull()
		expect(removeChildIn(content, '')).toBeNull()
	})

	it('finds a child by its key at any depth', () => {
		expect(findChildIn(content, 'deep')).toEqual({ type: 'clock', uuid: 'deep' })
		expect(findChildIn(content, '5').tileTitle).toBe('Mail')
		expect(findChildIn(content, '')).toBeNull()
		expect(findChildIn(null, 'deep')).toBeNull()
	})

	it('patches a child in place, at any depth, touching nothing else', () => {
		const next = patchChildIn(content, {
			key: '12-1',
			patch: { content: { title: 'Hallo' }, customTitle: 'Groet' },
		})
		expect(next.placements[1]).toMatchObject({
			uuid: '12-1',
			content: { title: 'Hallo' },
			customTitle: 'Groet',
			gridHeight: 3,
		})
		expect(next.placements[0]).toBe(content.placements[0])
		expect(content.placements[1].content.title).toBe('Welkom')

		const deep = patchChildIn(content, {
			key: 'deep',
			patch: { content: { zone: 'UTC' } },
		})
		expect(deep.tabs[0].placements[0].content.placements[0]).toEqual({
			type: 'clock',
			uuid: 'deep',
			content: { zone: 'UTC' },
		})
		expect(patchChildIn(content, { key: 'nope', patch: {} })).toBeNull()
	})

	// lp-tile-label-langs, REQ-WTL-003.
	it('names a child whose tile title is a language map by its text, not its type', () => {
		expect(
			childLabel({
				type: 'tile',
				tileTitle: { en: 'Element', nl: 'Element' },
			}),
		).toBe('Element')
		expect(childLabel({ type: 'tile', tileTitle: {} })).toBe('tile')
	})
})

// REQ-CONT-010 / REQ-TABS-006: Add widget here.
describe('addChildIn', () => {
	it('puts the first widget of an empty container at column 1, row 1', () => {
		const next = addChildIn(
			{ title: 'Werk' },
			{ child: { type: 'label', content: { text: 'Hi' } } },
		)
		expect(next.title).toBe('Werk')
		expect(next.placements).toEqual([
			{
				type: 'label',
				content: { text: 'Hi' },
				gridX: 0,
				gridY: 0,
				gridWidth: 2,
				gridHeight: 2,
			},
		])
	})

	it('moves no child that is there', () => {
		const first = {
			type: 'stat',
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 2,
		}
		const next = addChildIn(
			{ placements: [first] },
			{ child: { type: 'label' } },
		)
		expect(next.placements[0]).toBe(first)
		expect(next.placements[1]).toMatchObject({ type: 'label', gridY: 2 })
	})

	it('adds into one tab only', () => {
		const content = {
			tabs: [
				{ id: 'a', title: 'Werk', placements: [{ type: 'stat' }] },
				{ id: 'b', title: 'Samenwerken' },
			],
		}
		const next = addChildIn(content, { child: { type: 'label' }, tabKey: 'b' })
		expect(next.tabs[0]).toBe(content.tabs[0])
		expect(next.tabs[1].placements).toHaveLength(1)
		expect(next.tabs[1].title).toBe('Samenwerken')
	})

	it('answers null for a tab that is not there', () => {
		expect(
			addChildIn({ tabs: [] }, { child: { type: 'label' }, tabKey: 'x' }),
		).toBe(null)
	})
})

describe('withChildGeometry', () => {
	const a = {
		id: 'a',
		type: 'label',
		gridX: 0,
		gridY: 0,
		gridWidth: 2,
		gridHeight: 2,
		content: { text: { nl: 'Een', en: 'One' } },
	}
	const b = {
		id: 'b',
		type: 'label',
		gridX: 2,
		gridY: 0,
		gridWidth: 2,
		gridHeight: 2,
		content: { text: 'Twee' },
	}

	it('takes over only the grid fields of a moved child in a well', () => {
		const stored = { title: { nl: 'Bak', en: 'Box' }, placements: [a, b] }
		const reported = {
			title: 'Box',
			placements: [{ ...a, content: { text: 'One' }, gridX: 2, gridY: 2 }, b],
		}
		expect(withChildGeometry(stored, reported)).toEqual({
			title: { nl: 'Bak', en: 'Box' },
			placements: [{ ...a, gridX: 2, gridY: 2 }, b],
		})
	})

	it('takes over a resize in the tab it happened in, the other tabs stay', () => {
		const stored = {
			tabs: [
				{ id: 't1', placements: [a] },
				{ id: 't2', placements: [b] },
			],
		}
		const reported = {
			tabs: [
				{ id: 't1', placements: [a] },
				{ id: 't2', placements: [{ ...b, gridHeight: 4 }] },
			],
		}
		const next = withChildGeometry(stored, reported)
		expect(next.tabs[0]).toBe(stored.tabs[0])
		expect(next.tabs[1].placements).toEqual([{ ...b, gridHeight: 4 }])
	})

	it('answers null when nothing moved or the shapes do not match', () => {
		expect(
			withChildGeometry({ placements: [a] }, { placements: [{ ...a }] }),
		).toBeNull()
		expect(withChildGeometry({ placements: [a] }, {})).toBeNull()
		expect(withChildGeometry(null, { placements: [a] })).toBeNull()
		expect(
			withChildGeometry({ tabs: [{ placements: [a] }] }, { tabs: [] }),
		).toBeNull()
	})
})
