/**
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

import { getTranslatablePaths, resolveWidgetContent, resolveWidgetText } from '@conduction/nextcloud-vue'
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
	return { language: getLanguage(), primary: primaryLanguage }
}

/**
 * One text for the reader.
 *
 * @param {string|object|null|undefined} value A plain string or a language map.
 * @return {string}
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
 */
export function readerText(value) {
	return resolveWidgetText(value, getLanguage(), primaryLanguage)
}

/**
 * A widget's content with every translatable text of its type resolved.
 *
 * @param {string} type The widget type.
 * @param {object} content The content.
 * @return {object} The content for the reader; the same object when nothing needed resolving.
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
 */
export function readerContent(type, content) {
	const paths = getTranslatablePaths(type).filter((path) => path !== 'customTitle')
	return resolveWidgetContent(content, paths, getLanguage(), primaryLanguage)
}
