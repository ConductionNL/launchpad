/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { describe, expect, it } from 'vitest'
import { entryWithMenuActionTexts, MENU_ACTION_TEXT_PATH, withMenuActionTexts } from '../menuActionTexts.js'

// @spec openspec/changes/widget-menu-actions/specs/widget-texts-per-language/spec.md
describe('menu action reader texts', () => {
	it('adds the path to an entry with chrome, once', () => {
		const entry = entryWithMenuActionTexts({ translatable: ['title'] })
		expect(entry.translatable).toEqual(['title', MENU_ACTION_TEXT_PATH])
		expect(entryWithMenuActionTexts(entry)).toBe(entry)
	})

	it('leaves an entry without chrome as it is', () => {
		const entry = { noChrome: true, translatable: ['text'] }
		expect(entryWithMenuActionTexts(entry)).toBe(entry)
	})

	it('changes the registry in place and hands back the types it was given', () => {
		const registry = { search: {}, title: { noChrome: true }, empty: null }
		const types = ['search']
		expect(withMenuActionTexts(registry, types)).toBe(types)
		expect(registry.search.translatable).toEqual([MENU_ACTION_TEXT_PATH])
		expect(registry.title.translatable).toBeUndefined()
		expect(registry.empty).toBeNull()
	})
})
