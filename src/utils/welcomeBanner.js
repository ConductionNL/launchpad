/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The welcome banner (board LpIntranet's "Welkom", the start page of
 * REQ-DWB-008): a header placement with `content.banner` reads the
 * organisation as its kicker, the greeting as its heading and the date and
 * week as its line. The header widget draws a kicker above the heading and a
 * subtitle under it, so the banner content is mapped onto those.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */

import { getCanonicalLocale, translate as t } from '@nextcloud/l10n'

/**
 * The ISO 8601 week number of a date.
 *
 * @param {Date} date The date.
 * @return {number} The week, 1 to 53.
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
export function isoWeek(date) {
	const day = new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()))
	const weekday = day.getUTCDay() || 7
	day.setUTCDate(day.getUTCDate() + 4 - weekday)
	const yearStart = new Date(Date.UTC(day.getUTCFullYear(), 0, 1))
	return Math.ceil(((day - yearStart) / 86400000 + 1) / 7)
}

/**
 * The organisation's name: the instance's theming name, '' when unknown.
 *
 * @return {string} The name.
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
export function organisationName() {
	const name = window.OC?.theme?.name
	return typeof name === 'string' ? name.trim() : ''
}

/**
 * Whether a placement is a welcome banner.
 *
 * @param {object|null} placement The placement.
 * @return {boolean}
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
export function isWelcomeBanner(placement) {
	return placement?.widgetId === 'header' && placement?.content?.banner === true
}

/**
 * Whether a welcome banner wears the plain look (`content.bannerLook:
 * "plain"`, board LpToday): one deep brand colour with its own edge, no
 * skyline, a 24px greeting. Without it the banner keeps LpIntranet's look.
 *
 * @param {object|null} placement The placement.
 * @return {boolean}
 * @spec openspec/specs/default-widget-bundle/spec.md
 */
export function isPlainBanner(placement) {
	return isWelcomeBanner(placement) && placement?.content?.bannerLook === 'plain'
}

/**
 * Today's date written out with the week, as the banner's line: "Sunday 29
 * November 2026 · week 48". Each part only when the content asks for it.
 *
 * @param {object} content The banner content.
 * @param {Date} now The moment to describe.
 * @return {string} The line.
 */
function dateLine(content, now) {
	const parts = []
	if (content.showDate === true) {
		const options = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }
		let locale
		try {
			locale = getCanonicalLocale()
		} catch {
			locale = undefined
		}
		parts.push(new Intl.DateTimeFormat(locale || undefined, options).format(now))
	}
	if (content.showWeek === true) {
		parts.push(t('launchpad', 'week {number}', { number: isoWeek(now) }))
	}
	return parts.join(' · ')
}

/**
 * The content the header widget gets for a welcome banner: the organisation
 * as kicker unless one is set, the greeting as heading, and the stored
 * subtitle or else the date and week as the line under it, all in the
 * banner colour's text token unless a text colour is stored.
 *
 * @param {object} content The stored banner content.
 * @param {object} [context] What the banner reads.
 * @param {Date} [context.now] The moment to describe.
 * @param {string} [context.organisation] The organisation's name.
 * @return {object} The header widget content.
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
export function welcomeBannerContent(content, { now = new Date(), organisation = organisationName() } = {}) {
	const kicker = typeof content.kicker === 'string' && content.kicker !== '' ? content.kicker : organisation
	const subtitle = typeof content.subtitle === 'string' && content.subtitle.trim() !== ''
		? content.subtitle
		: dateLine(content, now)
	return {
		textAlign: 'left',
		verticalAlign: 'bottom',
		// The banner is painted --color-primary-element (workspace.css), so
		// its text is that colour's own text token. The header widget marks
		// its auto-contrast white important inline, which no stylesheet can
		// override: on the dark theme that left white on #0091f2 (3.3:1)
		// beside a black kicker (#3437). A stored textColor still wins.
		textColor: 'var(--color-primary-element-text)',
		...content,
		kicker,
		subtitle,
		greetingLine: false,
		showDate: false,
		showWeek: false,
		plain: false,
		ground: false,
	}
}
