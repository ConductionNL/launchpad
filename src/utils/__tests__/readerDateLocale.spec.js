/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-04-title-date-line-parts/specs/dashboard-title-widget/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const reader = { language: 'en', locale: 'nl-NL' }

vi.mock('@nextcloud/l10n', () => ({
	getLanguage: () => reader.language,
	getCanonicalLocale: () => reader.locale,
}))

const { dateLocale, readerDateLocale } = await import('../readerDateLocale.js')

const options = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }
const saturday = new Date(2026, 11, 12, 18, 0)

describe('readerDateLocale', () => {
	beforeEach(() => {
		reader.language = 'en'
		reader.locale = 'nl-NL'
	})

	it("writes an English reader's date in English on a server whose locale is Dutch", () => {
		const tag = readerDateLocale()

		expect(tag).toBe('en-NL')
		const line = saturday.toLocaleDateString(tag, options)
		expect(line).toContain('Saturday')
		expect(line).toContain('December')
		expect(line).not.toContain('zaterdag')
	})

	it("keeps the locale when it speaks the reader's language", () => {
		expect(dateLocale('nl', 'nl-NL')).toBe('nl-NL')
		expect(dateLocale('en', 'en_GB')).toBe('en-GB')
	})

	it('takes the region from the locale, also when the language names one', () => {
		expect(dateLocale('en_US', 'nl-NL')).toBe('en-NL')
		expect(
			new Date(2026, 10, 25, 21, 12).toLocaleTimeString(
				dateLocale('en_US', 'nl-NL'),
				{ hour: '2-digit', minute: '2-digit' },
			),
		).toBe('21:12')
	})

	it('falls back to the language without a region, and to the locale without a language', () => {
		expect(dateLocale('en', 'nl')).toBe('en')
		expect(dateLocale('', 'nl-NL')).toBe('nl-NL')
		expect(dateLocale('', '')).toBeUndefined()
	})

	it("reads nothing when Nextcloud's language and locale cannot be read", () => {
		reader.language = ''
		reader.locale = ''

		expect(readerDateLocale()).toBeUndefined()
	})
})
