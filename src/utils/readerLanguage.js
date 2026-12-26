/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The widget texts in the reader's language (widget-texts-per-language
 * REQ-WTL-003). The workspace payload keeps every language so the owner can
 * edit it; what a reader sees is resolved here: the reader's Nextcloud
 * language, else the dashboard's primary language, else the first filled
 * value. Public, kiosk and embed payloads arrive resolved by the server, and
 * a plain string passes through unchanged.
 */

// The pure helpers, read from the library's source so they hold no state of
// the registry; the paths a type declares come from its registry entry.
import {
	resolveWidgetContent,
	resolveWidgetText,
} from '@conduction/nextcloud-vue/src/utils/widgetText.js'
import { getLanguage } from '@nextcloud/l10n'

let primaryLanguage = ''

/**
 * Remember the primary language of the dashboard the reader has open.
 *
 * @param {string} code The base language code, '' when unknown.
 * @return {void}
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
 */
export function setPrimaryLanguage(code) {
	primaryLanguage = typeof code === 'string' ? code : ''
}

/**
 * The reader's language and the primary, as nextcloud-vue's
 * `cnWidgetReaderLanguage` provide expects them.
 *
 * @return {{language: string, primary: string}}
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
 */
export function readerLanguage() {
	return { language: currentLanguage(), primary: primaryLanguage }
}

/**
 * The session's Nextcloud language, '' when it cannot be read.
 *
 * @return {string}
 */
function currentLanguage() {
	try {
		return getLanguage() || ''
	} catch {
		return ''
	}
}

/**
 * One text for the reader.
 *
 * @param {string|object|null|undefined} value A plain string or a language map.
 * @return {string}
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
 */
export function readerText(value) {
	return resolveWidgetText(value, currentLanguage(), primaryLanguage)
}

/**
 * A widget's content with every translatable text of its type resolved.
 *
 * @param {object|null} entry The type's registry entry; its `translatable` paths are resolved.
 * @param {object} content The content.
 * @return {object} The content for the reader; the same object when nothing needed resolving.
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
 */
export function readerContent(entry, content) {
	const paths = Array.isArray(entry?.translatable) ? entry.translatable : []
	return resolveWidgetContent(content, paths, currentLanguage(), primaryLanguage)
}

/**
 * The `?lang=` of the page's own address, as query parameters for the
 * page's data request. A kiosk screen and a public share read their texts
 * in the language their link names (REQ-WTL-003); the server resolves them,
 * so the player and the share view forward the link's `lang` to it. An
 * address without one gives no parameters: the server then falls back to
 * `Accept-Language` (share) or the primary language (kiosk).
 *
 * @param {string} [search] A query string; defaults to the page's own.
 * @return {{lang?: string}}
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
 */
export function pageLanguageParams(search) {
	let query = search
	if (typeof query !== 'string') {
		try {
			query = window.location.search
		} catch {
			query = ''
		}
	}
	const lang = (new URLSearchParams(query || '').get('lang') || '').trim()
	return /^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})?$/.test(lang) ? { lang } : {}
}
