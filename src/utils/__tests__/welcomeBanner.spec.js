/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */

import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'en-GB',
	getLanguage: () => 'en',
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (match, key) => String(vars[key] ?? match)),
}))

const {
	isoWeek,
	isPlainBanner,
	isWelcomeBanner,
	organisationName,
	welcomeBannerContent,
} = await import('../welcomeBanner.js')

const now = new Date(2026, 10, 29, 14, 50)
const today = new Intl.DateTimeFormat('en-GB', {
	weekday: 'long',
	day: 'numeric',
	month: 'long',
	year: 'numeric',
}).format(now)
const seeded = {
	title: 'Today',
	banner: true,
	greeting: true,
	showDate: true,
	showWeek: true,
}

describe('welcomeBanner', () => {
	afterEach(() => {
		delete window.OC
	})

	it('reads the organisation as kicker, the greeting as heading and the date and week as its line', () => {
		const content = welcomeBannerContent(seeded, {
			now,
			organisation: 'Municipality of Zuiddrecht',
		})

		expect(content).toMatchObject({
			kicker: 'Municipality of Zuiddrecht',
			greeting: true,
			subtitle: `${today} · week 48`,
			greetingLine: false,
			showDate: false,
			showWeek: false,
			plain: false,
			ground: false,
			textAlign: 'left',
			verticalAlign: 'bottom',
		})
	})

	it('keeps a kicker, a subtitle and an alignment someone set', () => {
		const content = welcomeBannerContent(
			{
				...seeded,
				kicker: 'Team Communicatie',
				subtitle: 'The office is open on Saturday',
				textAlign: 'center',
			},
			{ now, organisation: 'Municipality of Zuiddrecht' },
		)

		expect(content.kicker).toBe('Team Communicatie')
		expect(content.subtitle).toBe('The office is open on Saturday')
		expect(content.textAlign).toBe('center')
	})

	it("writes its text in the banner colour's own text token, so the dark theme is readable (#3437)", () => {
		expect(
			welcomeBannerContent(seeded, { now, organisation: '' }).textColor,
		).toBe('var(--color-primary-element-text)')
		expect(
			welcomeBannerContent(
				{ ...seeded, textColor: '#123456' },
				{ now, organisation: '' },
			).textColor,
		).toBe('#123456')
	})

	it('leaves out the date or the week when the banner does not ask for it', () => {
		expect(
			welcomeBannerContent(
				{ ...seeded, showDate: false },
				{ now, organisation: '' },
			).subtitle,
		).toBe('week 48')
		expect(
			welcomeBannerContent(
				{ ...seeded, showWeek: false },
				{ now, organisation: '' },
			).subtitle,
		).toBe(today)
	})

	it('takes the organisation from the instance theming', () => {
		window.OC = { theme: { name: ' Municipality of Zuiddrecht ' } }
		expect(organisationName()).toBe('Municipality of Zuiddrecht')
		expect(welcomeBannerContent(seeded, { now }).kicker).toBe(
			'Municipality of Zuiddrecht',
		)
		delete window.OC
		expect(organisationName()).toBe('')
	})

	it('is only a banner for a header that says so', () => {
		expect(
			isWelcomeBanner({ widgetId: 'header', content: { banner: true } }),
		).toBe(true)
		expect(
			isWelcomeBanner({ widgetId: 'header', content: { greetingLine: true } }),
		).toBe(false)
		expect(
			isWelcomeBanner({ widgetId: 'text', content: { banner: true } }),
		).toBe(false)
		expect(isWelcomeBanner(null)).toBe(false)
	})

	it('counts ISO weeks across the year boundary', () => {
		expect(isoWeek(new Date(2026, 10, 29))).toBe(48)
		expect(isoWeek(new Date(2026, 0, 1))).toBe(1)
		expect(isoWeek(new Date(2027, 0, 1))).toBe(53)
	})
})

describe('isPlainBanner (board LpToday)', () => {
	it('is a welcome banner with bannerLook plain, nothing else', () => {
		expect(
			isPlainBanner({
				widgetId: 'header',
				content: { banner: true, bannerLook: 'plain' },
			}),
		).toBe(true)
		expect(
			isPlainBanner({ widgetId: 'header', content: { banner: true } }),
		).toBe(false)
		expect(
			isPlainBanner({ widgetId: 'header', content: { bannerLook: 'plain' } }),
		).toBe(false)
		expect(
			isPlainBanner({
				widgetId: 'text',
				content: { banner: true, bannerLook: 'plain' },
			}),
		).toBe(false)
		expect(isPlainBanner(null)).toBe(false)
	})
})
