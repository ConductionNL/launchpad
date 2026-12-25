/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The title widget's helpers: the subline per mode, the in-page title for a
 * dashboard without one, and the title first on a narrow grid.
 *
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import { readingOrder } from '../narrowGridLayout.js'
import {
	descriptionLine,
	greetingHeading,
	greetingLine,
	isoWeek,
	menuButtonKind,
	titleContent,
	translatedDashboard,
	withTitlePlacement,
} from '../titleWidget.js'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, key) => vars[key] ?? ''),
}))

vi.mock('@conduction/nextcloud-vue', () => ({
	getDashboardColumnOpts: () => ({}),
}))

// Tuesday 24 November 2026, 09:10.
const NOW = new Date(2026, 10, 24, 9, 10)

describe('titleWidget', () => {
	it('fills every key of the content and keeps an unknown subline on greeting', () => {
		expect(titleContent({})).toEqual({
			subline: 'greeting',
			greeting: true,
			showDate: true,
			showWeek: true,
		})
		expect(titleContent({ subline: 'none', showWeek: false })).toEqual({
			subline: 'none',
			greeting: true,
			showDate: true,
			showWeek: false,
		})
		expect(titleContent({ subline: 'banner' }).subline).toBe('greeting')
		expect(titleContent({ heading: 'greeting' }).heading).toBe('greeting')
		expect('heading' in titleContent({ heading: 'banner' })).toBe(false)
		expect(titleContent({ kindText: 'Department dashboard' }).kindText).toBe(
			'Department dashboard',
		)
		expect('kindText' in titleContent({ kindText: '  ' })).toBe(false)
	})

	it('writes the greeting line with the first name, the date and the week (REQ-TTL-005)', () => {
		expect(isoWeek(NOW)).toBe(48)
		const reader = { displayName: 'Pieter Jansen', now: NOW, locale: 'nl' }
		expect(greetingLine({}, reader)).toBe(
			'Good morning, Pieter · dinsdag 24 november 2026 · week 48',
		)
		expect(greetingLine({ showWeek: false }, reader)).toBe(
			'Good morning, Pieter · dinsdag 24 november 2026',
		)
		expect(greetingLine({ greeting: false, showDate: false }, reader)).toBe(
			'week 48',
		)
	})

	it('writes the description line of a group dashboard (REQ-TTL-005, REQ-DPD-001)', () => {
		const line = descriptionLine(
			{
				dashboard: {
					description: 'Cijfers van deze maand',
					groupId: 'bedrijfsvoering',
					groupDisplayName: 'Bedrijfsvoering',
					updatedAt: new Date(2026, 10, 24, 8, 45).toISOString(),
				},
				source: 'group',
				permissionLevel: 'view_only',
			},
			NOW,
			'en-GB',
		)
		expect(line).toBe(
			'Cijfers van deze maand · Group dashboard of Bedrijfsvoering · view only · Last changed today 08:45',
		)
		const withoutKind = descriptionLine(
			{
				dashboard: { description: 'Cijfers' },
				source: 'user',
				permissionLevel: 'view_only',
			},
			NOW,
			'en-GB',
			false,
		)
		expect(withoutKind).toBe('Cijfers · view only')
	})

	it("leaves view only off the start page's description line (#3445)", () => {
		const line = descriptionLine(
			{
				dashboard: {
					description: 'The dashboard everyone starts on.',
					slug: 'start',
					groupId: 'default',
				},
				source: 'default',
				permissionLevel: 'view_only',
			},
			NOW,
			'en-GB',
		)
		expect(line).toBe('The dashboard everyone starts on.')
	})

	it("gives the title widget the name and description in the reader's language", () => {
		const dashboard = { uuid: 'u', name: 'My Dashboard', description: 'Mine' }
		expect(
			translatedDashboard(dashboard, {
				name: 'Mijn dashboard',
				description: '',
			}),
		).toEqual({ uuid: 'u', name: 'Mijn dashboard', description: 'Mine' })
		expect(translatedDashboard(dashboard, null)).toBe(dashboard)
		expect(translatedDashboard(null, { name: 'x' })).toBeNull()
	})

	it('adds a title at the top and moves the rest down by two when there is none (REQ-TTL-002)', () => {
		const placements = [
			{ id: 1, widgetId: 'tile', gridY: 0 },
			{ id: 2, widgetId: 'calendar', gridY: 4 },
		]
		const shown = withTitlePlacement(placements, 8)
		expect(shown[0]).toMatchObject({
			widgetId: 'title',
			gridX: 0,
			gridY: 0,
			gridWidth: 8,
			gridHeight: 2,
		})
		expect(shown.slice(1).map((p) => p.gridY)).toEqual([2, 6])
		expect(placements[0].gridY).toBe(0)

		const withTitle = [{ id: 3, widgetId: 'title', gridY: 0 }, ...placements]
		expect(withTitlePlacement(withTitle, 12)).toBe(withTitle)
	})

	it('puts the title first on a narrow grid, even right of the counters (REQ-TTL-006)', () => {
		const nodes = [
			{ id: 'a', x: 0, y: 0, w: 2, h: 2 },
			{ id: 'b', x: 2, y: 0, w: 2, h: 2 },
			{ id: 't', x: 6, y: 0, w: 6, h: 2, widgetId: 'title' },
		]
		expect(readingOrder(nodes, 12).map((node) => node.id)).toEqual([
			't',
			'a',
			'b',
		])
	})
})

describe('titleContent figures', () => {
	it('keeps figures, so an edit does not drop them', () => {
		const figures = [{ caption: 'zaken' }]
		expect(titleContent({ figures }).figures).toBe(figures)
		expect('figures' in titleContent({ figures: [] })).toBe(false)
		expect('figures' in titleContent({})).toBe(false)
	})
})

describe('greetingHeading date line parts', () => {
	const reader = { displayName: 'Ruud Hofstede', now: NOW, locale: 'nl' }

	it('writes only the date by default', () => {
		expect(greetingHeading({ heading: 'greeting' }, reader)).toEqual({
			heading: 'Good morning, Ruud',
			dateLine: 'dinsdag 24 november 2026',
		})
	})

	it('adds the context and the week after the date when asked', () => {
		const content = {
			heading: 'greeting',
			dateLineContext: ' team registratie Utrecht ',
			dateLineWeek: true,
		}
		expect(greetingHeading(content, reader).dateLine).toBe(
			'dinsdag 24 november 2026 · team registratie Utrecht · week 48',
		)
		expect(
			greetingHeading({ heading: 'greeting', dateLineWeek: true }, reader)
				.dateLine,
		).toBe('dinsdag 24 november 2026 · week 48')
	})

	it('writes no date line when the date is off, whatever else is asked', () => {
		expect(
			greetingHeading(
				{
					heading: 'greeting',
					showDate: false,
					dateLineContext: 'team',
					dateLineWeek: true,
				},
				reader,
			).dateLine,
		).toBe('')
	})

	it('keeps the parts through an edit and drops empty ones', () => {
		expect(
			titleContent({ dateLineContext: 'team', dateLineWeek: true }),
		).toMatchObject({ dateLineContext: 'team', dateLineWeek: true })
		expect('dateLineContext' in titleContent({ dateLineContext: '  ' })).toBe(
			false,
		)
		expect('dateLineWeek' in titleContent({ dateLineWeek: 'yes' })).toBe(false)
	})
})

describe('title menu button', () => {
	it('reads the More button kind from the title placement', () => {
		expect(
			menuButtonKind([
				{ widgetId: 'title', content: { menuButton: 'customize' } },
			]),
		).toBe('customize')
		expect(menuButtonKind([{ widgetId: 'title', content: {} }])).toBe('more')
		expect(
			menuButtonKind([
				{ widgetId: 'notes', content: { menuButton: 'customize' } },
			]),
		).toBe('more')
		expect(
			menuButtonKind([{ widgetId: 'title', content: { menuButton: 'odd' } }]),
		).toBe('more')
		expect(menuButtonKind(null)).toBe('more')
	})

	it('keeps the menu button through an edit, and only a non-default one', () => {
		expect(titleContent({ menuButton: 'customize' }).menuButton).toBe(
			'customize',
		)
		expect('menuButton' in titleContent({ menuButton: 'more' })).toBe(false)
		expect('menuButton' in titleContent({ menuButton: 'odd' })).toBe(false)
	})
})
