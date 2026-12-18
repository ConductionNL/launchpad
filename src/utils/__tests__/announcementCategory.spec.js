/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-category-reads-in-the-readers-language-req-atl-007
 */

import { describe, expect, it } from 'vitest'
import { categoryLabel } from '../announcementCategory.js'

describe('categoryLabel (REQ-ATL-007)', () => {
	it("shows the name in the reader's language, else the category, else nothing", () => {
		expect(
			categoryLabel({
				category: 'Handelsregister',
				categoryLabel: 'Trade register',
			}),
		).toBe('Trade register')
		expect(categoryLabel({ category: 'Handelsregister' })).toBe(
			'Handelsregister',
		)
		expect(categoryLabel({ category: null })).toBe('')
		expect(categoryLabel(null)).toBe('')
	})
})
