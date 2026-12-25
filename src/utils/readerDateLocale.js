/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The locale a date is written in for the reader. Nextcloud keeps the
 * language (the words) apart from the locale (the formats), and a server's
 * default locale applies to everyone who chose none: an English reader on a
 * Dutch server has the locale nl_NL. A date written in that locale reads
 * "zaterdag 12 december 2026" on an English page, so the words follow the
 * language and only the region follows the locale ("en-NL": "Saturday 12
 * December 2026").
 */

import { getCanonicalLocale, getLanguage } from '@nextcloud/l10n'

/**
 * A Nextcloud language or locale code as a BCP 47 tag: `en_GB` → `en-GB`.
 *
 * @param {string} code The code.
 * @return {string}
 */
function tag(code) {
	return typeof code === 'string' ? code.trim().replace(/_/g, '-') : ''
}

/**
 * Whether Intl writes dates in this tag.
 *
 * @param {string} candidate The tag.
 * @return {boolean}
 */
function supported(candidate) {
	try {
		return Intl.DateTimeFormat.supportedLocalesOf([candidate]).length > 0
	} catch {
		return false
	}
}

/**
 * The tag to write a date in: the locale when it speaks the language, else
 * the language with the locale's region (formats follow the locale, words
 * the language), else the language.
 *
 * @param {string} language The reader's language (`en`, `en_GB`, `nl`).
 * @param {string} locale The reader's locale (`nl-NL`, `nl_NL`).
 * @return {string|undefined} The tag, undefined when neither is known.
 * @spec openspec/changes/archive/2026-12-04-title-date-line-parts/specs/dashboard-title-widget/spec.md
 */
export function dateLocale(language, locale) {
	const lang = tag(language)
	const loc = tag(locale)
	if (lang === '') {
		return loc || undefined
	}
	const [langBase] = lang.split('-')
	const [locBase, locRegion] = loc.split('-')
	if (loc !== '' && langBase.toLowerCase() === locBase.toLowerCase()) {
		return loc
	}
	if (locRegion !== undefined) {
		const combined = `${langBase}-${locRegion}`
		if (supported(combined)) {
			return combined
		}
	}
	return lang
}

/**
 * The tag to write a date in for the current reader, undefined when unknown.
 *
 * @return {string|undefined}
 * @spec openspec/changes/archive/2026-12-04-title-date-line-parts/specs/dashboard-title-widget/spec.md
 */
export function readerDateLocale() {
	return dateLocale(
		safely(() => getLanguage()),
		safely(() => getCanonicalLocale()),
	)
}

/**
 * What a Nextcloud reader returns, '' when it cannot be read.
 *
 * @param {() => string} read The reader.
 * @return {string}
 */
function safely(read) {
	try {
		return read() || ''
	} catch {
		return ''
	}
}
