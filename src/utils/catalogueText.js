/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A text a widget draws itself, through the app's catalogue, as the card head
 * draws its title (CnWidgetWrapper's host translate). The start page is
 * seeded with English texts the catalogue knows ("At work today"), so a
 * Dutch reader reads "Vandaag aan het werk"; a text the catalogue does not
 * know shows as written. `content.headerTextAsWritten: true` keeps every
 * text as written, as it does for the card head.
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * The text in the reader's language when the app's catalogue has it.
 *
 * @param {string} text The text as stored (already resolved per language).
 * @param {object|null} [content] The placement content; `headerTextAsWritten: true` skips the catalogue.
 * @return {string} The text for the reader.
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
export function catalogueText(text, content) {
	if (
		typeof text !== 'string'
		|| text === ''
		|| content?.headerTextAsWritten === true
	) {
		return text
	}
	return t('launchpad', text)
}
