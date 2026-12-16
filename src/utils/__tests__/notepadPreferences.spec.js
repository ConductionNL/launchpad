/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Each Notepad keeps its own note; the note all Notepads shared before goes to
 * the first one that loads empty (#3755).
 *
 * @spec openspec/specs/widgets/spec.md
 */

import { readFileSync as readRaw } from 'node:fs'
import { join } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { buildRendererExtraProps } from '../../services/widgetDataAdapters.js'
import { squash } from '../../test-helpers/squash.js'
import {
	LEGACY_NOTEPAD_KEY,
	resetNotepadClaim,
	withLegacyNotepad,
} from '../notepadPreferences.js'

const readFileSync = (...args) => squash(readRaw(...args))

/**
 * A preference group over a plain object.
 *
 * @param {object} stored The stored values by key.
 * @return {object}
 */
function group(stored) {
	return {
		values: { kept: true },
		read: vi.fn(async (key, fallback = null) =>
			key in stored ? stored[key] : fallback,
		),
		write: vi.fn(async (key, value) => {
			stored[key] = value
			return true
		}),
	}
}

beforeEach(() => resetNotepadClaim())

describe('the Notepad keys its note by its own placement (#3755)', () => {
	it('gets the placement id as widgetId; other types get nothing new', () => {
		expect(
			buildRendererExtraProps('notepad', { id: 42, dashboardId: 7 }),
		).toEqual({ widgetId: 42 })
		expect(buildRendererExtraProps('notepad', null)).toEqual({})
		expect(buildRendererExtraProps('clock', { id: 42 })).toEqual({})
		expect(buildRendererExtraProps('files', { id: 42 })).toEqual({
			apiBase: '/apps/launchpad',
		})
	})

	it('is given its dashboard id and the wrapped preferences by WidgetRenderer', () => {
		const source = readFileSync(
			join(__dirname, '../../components/WidgetRenderer.vue'),
			'utf8',
		)
		expect(source).toContain(
			'cnDashboardPageId: () => this.placement?.dashboardId || null',
		)
		expect(source).toContain(
			'cnUserPreferences: withLegacyNotepad(this.parentUserPreferences)',
		)
		expect(source).toContain(
			'buildRendererExtraProps(this.placement?.widgetId, this.placement)',
		)
	})
})

describe('withLegacyNotepad (#3755)', () => {
	it('moves the shared note to the first Notepad that loads empty, once', async () => {
		const stored = { [LEGACY_NOTEPAD_KEY]: { text: 'Bel Femke', updatedAt: 1 } }
		const prefs = withLegacyNotepad(group(stored))
		const [first, second] = await Promise.all([
			prefs.read('notepad.7.42', null),
			prefs.read('notepad.9.51', null),
		])
		expect(first).toEqual({ text: 'Bel Femke', updatedAt: 1 })
		expect(second).toBeNull()
		expect(stored['notepad.7.42']).toEqual({ text: 'Bel Femke', updatedAt: 1 })
		expect(stored[LEGACY_NOTEPAD_KEY]).toBeNull()
		expect(await prefs.read('notepad.7.42', null)).toEqual({
			text: 'Bel Femke',
			updatedAt: 1,
		})
	})

	it("keeps a Notepad's own note and leaves the shared note when there is none to move", async () => {
		const stored = {
			'notepad.7.42': { text: 'Eigen', updatedAt: 2 },
			[LEGACY_NOTEPAD_KEY]: { text: '  ', updatedAt: 1 },
		}
		const prefs = withLegacyNotepad(group(stored))
		expect(await prefs.read('notepad.7.42', null)).toEqual({
			text: 'Eigen',
			updatedAt: 2,
		})
		expect(await prefs.read('notepad.7.43', 'none')).toBe('none')
		expect(stored[LEGACY_NOTEPAD_KEY]).toEqual({ text: '  ', updatedAt: 1 })
	})

	it('passes other keys and writes through, keeps the rest of the group, and answers null without a group', async () => {
		const base = group({ 'columns.order': ['a'] })
		const prefs = withLegacyNotepad(base)
		expect(await prefs.read('columns.order', null)).toEqual(['a'])
		expect(await prefs.read('other', 'x')).toBe('x')
		await prefs.write('notepad.1.2', { text: 'n' })
		expect(base.write).toHaveBeenCalledWith('notepad.1.2', { text: 'n' })
		expect(prefs.values).toEqual({ kept: true })
		expect(withLegacyNotepad(null)).toBeNull()
	})
})
