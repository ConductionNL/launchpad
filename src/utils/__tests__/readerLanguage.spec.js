/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-WTL-003: the workspace shows each widget text in the reader's
 * Nextcloud language, with the dashboard's primary language as fallback.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
 */

import { afterEach, describe, expect, it, vi } from 'vitest'

let language = 'en'
vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	getLanguage: () => language,
}))

const { readerContent, readerLanguage, readerText, setPrimaryLanguage } = await import('../readerLanguage.js')
const { resolveWidgetTitle } = await import('../widgetTitle.js')
await import('../../constants/widgetRegistry.js')

afterEach(() => {
	language = 'en'
	setPrimaryLanguage('')
})

describe('reader language', () => {
	it('shows English to an English reader and Dutch to a German one', () => {
		setPrimaryLanguage('nl')
		const title = { nl: 'Wachttijd KCC', en: 'KCC waiting time' }

		expect(readerText(title)).toBe('KCC waiting time')
		language = 'de'
		expect(readerText(title)).toBe('Wachttijd KCC')
		expect(readerText('Welkom')).toBe('Welkom')
		expect(readerLanguage()).toEqual({ language: 'de', primary: 'nl' })
	})

	it('resolves the declared texts of a widget type and leaves the rest', async () => {
		setPrimaryLanguage('nl')
		const content = { label: { nl: 'Wachttijd', en: 'Waiting time' }, format: { suffix: { nl: ' minuten', en: ' minutes' }, prefix: '' }, url: 'https://example.org' }

		const { getWidgetTypeEntry } = await import('../../constants/widgetRegistry.js')
		expect(readerContent(getWidgetTypeEntry('livetile'), content)).toEqual({ label: 'Waiting time', format: { suffix: ' minutes', prefix: '' }, url: 'https://example.org' })
	})

	it('titles a placement in the reader language', () => {
		setPrimaryLanguage('nl')
		expect(resolveWidgetTitle({ widgetId: 'text', customTitle: { nl: 'Nieuws', en: 'News' } }, [])).toBe('News')
	})
})
