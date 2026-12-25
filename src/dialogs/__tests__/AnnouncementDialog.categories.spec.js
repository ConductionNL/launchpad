/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Karin picks an existing category and types a new one in the announcement
 * form (REQ-ANN-020): the picker offers the categories already in use plus the
 * ones typed, takes new ones, and the form sends both, the first leading.
 *
 * @spec openspec/specs/announcements/spec.md#requirement-an-announcement-has-several-categories-req-ann-020
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
vi.mock('../../services/announcementsApi.js', () => ({
	announcementsApi: {
		groups: vi.fn(async () => []),
		reach: vi.fn(async () => 0),
		reachFor: vi.fn(),
		publish: vi.fn(),
		create: vi.fn(),
		update: vi.fn(),
	},
}))
vi.mock('../../utils/logger.js', () => ({
	logger: { error: vi.fn(), warn: vi.fn() },
}))

import AnnouncementDialog, { formFromAnnouncement } from '../AnnouncementDialog.vue'
import { categoryLabel } from '../../utils/announcementCategory.js'

describe('two categories, one typed new (REQ-ANN-020)', () => {
	it('offers Privacy, takes the typed ICT and sends both with Privacy first', () => {
		const form = {
			...formFromAnnouncement({ kind: 'news', title: 'Nieuw beleid' }),
			categories: ['Privacy', 'ICT'],
		}
		const self = { form, knownCategories: ['Privacy', 'HR'] }

		expect(AnnouncementDialog.computed.categoryOptions.call(self)).toEqual([
			'HR',
			'ICT',
			'Privacy',
		])
		expect(AnnouncementDialog.computed.payload.call(self).categories).toEqual([
			'Privacy',
			'ICT',
		])
		expect(
			categoryLabel({ category: 'Privacy', categories: ['Privacy', 'ICT'] }),
		).toBe('Privacy, ICT')
	})

	it('lets the category picker take a typed name', () => {
		const source = readFileSync(
			join(__dirname, '../AnnouncementDialog.vue'),
			'utf8',
		)
		const picker = source.slice(
			source.indexOf('v-model="form.categories"'),
			source.indexOf('data-test="editor-category"'),
		)
		expect(picker).toContain(':options="categoryOptions"')
		expect(picker).toContain(':multiple="true"')
		expect(picker).toContain(':taggable="true"')
	})
})
