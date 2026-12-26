/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A dashboard with a card that keeps its content's height packs its cards
 * upward in view mode; every other dashboard floats as before.
 *
 * @spec openspec/changes/size-to-content-cards-pack-up/specs/grid-layout/spec.md
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

let Views

beforeEach(async () => {
	Views = (await import('../Views.vue')).default
})

const fit = { id: 1, content: { sizeToContent: true } }
const plain = { id: 2, content: {} }

describe('Views packsCardsUp', () => {
	it('packs in view mode when a card keeps its content height', () => {
		expect(
			Views.computed.packsCardsUp.call({
				isEditMode: false,
				shownPlacements: [plain, fit],
			}),
		).toBe(true)
	})

	it('does not pack a dashboard without such a card', () => {
		expect(
			Views.computed.packsCardsUp.call({
				isEditMode: false,
				shownPlacements: [plain, { id: 3 }],
			}),
		).toBe(false)
	})

	it('does not pack in edit mode', () => {
		expect(
			Views.computed.packsCardsUp.call({
				isEditMode: true,
				shownPlacements: [fit],
			}),
		).toBe(false)
	})

	it('hands the grid float as the opposite of packing', () => {
		const source = readFileSync(join(__dirname, '../Views.vue'), 'utf8')
		expect(source).toContain('float: !this.packsCardsUp')
	})
})
