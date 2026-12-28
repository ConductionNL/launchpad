/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A new announcement takes the author's Nextcloud language as its primary
 * language (announcement-texts-per-language REQ-ATL-003).
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-primary-language-is-a-field-of-the-announcement-req-atl-003
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const getLanguageMock = vi.hoisted(() => vi.fn())
vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	getLanguage: (...args) => getLanguageMock(...args),
}))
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

import AnnouncementDialog, {
	authorLanguage,
	formFromAnnouncement,
} from '../AnnouncementDialog.vue'

describe("A new announcement takes the author's language", () => {
	beforeEach(() => {
		getLanguageMock.mockReset()
	})

	it('makes Dutch the primary language of the form for a Dutch author', () => {
		getLanguageMock.mockReturnValue('nl')

		expect(authorLanguage()).toBe('nl')
		expect(
			AnnouncementDialog.data.call({ announcement: null }).form.language,
		).toBe('nl')
	})

	it('reduces a regional language to its base language', () => {
		getLanguageMock.mockReturnValue('nl-NL')

		expect(formFromAnnouncement({}).language).toBe('nl')
	})

	it('follows the author, not a fixed default', () => {
		getLanguageMock.mockReturnValue('de')

		expect(formFromAnnouncement({}).language).toBe('de')
	})

	it('keeps the stored primary language of an announcement that has one', () => {
		getLanguageMock.mockReturnValue('nl')

		expect(formFromAnnouncement({ language: 'en' }).language).toBe('en')
	})

	it('falls back to English when the language cannot be read', () => {
		getLanguageMock.mockImplementation(() => {
			throw new Error('no language')
		})

		expect(authorLanguage()).toBe('en')
	})
})
