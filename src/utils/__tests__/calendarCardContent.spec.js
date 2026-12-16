/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3441: a Calendar card says "Calendar" once.
 */

import { describe, expect, it } from 'vitest'
import { calendarCardContent, placementShowsTitle } from '../calendarCardContent.js'

describe('placementShowsTitle', () => {
	it('shows the card title unless the stored flag turns it off', () => {
		expect(placementShowsTitle({})).toBe(true)
		expect(placementShowsTitle({ showTitle: null })).toBe(true)
		expect(placementShowsTitle({ showTitle: 1 })).toBe(true)
		expect(placementShowsTitle({ showTitle: true })).toBe(true)
		expect(placementShowsTitle({ showTitle: 0 })).toBe(false)
		expect(placementShowsTitle({ showTitle: '0' })).toBe(false)
		expect(placementShowsTitle({ showTitle: false })).toBe(false)
		expect(placementShowsTitle({ showTitle: '' })).toBe(false)
	})
})

describe('calendarCardContent', () => {
	const content = { viewMode: 'agenda', internalCalendars: ['1'] }

	it("drops the calendar's own title when the card shows its title", () => {
		expect(
			calendarCardContent({ widgetId: 'calendar', showTitle: 1 }, content),
		).toEqual({ ...content, showTitle: false })
		expect(calendarCardContent({ widgetId: 'calendar' }, content)).toEqual({
			...content,
			showTitle: false,
		})
	})

	it("keeps the calendar's own title when the card title is off, so it stays named", () => {
		expect(
			calendarCardContent({ widgetId: 'calendar', showTitle: 0 }, content),
		).toEqual({ ...content, showTitle: true })
	})

	it('lets the card decide, whatever the calendar stored itself', () => {
		const hidden = { ...content, showTitle: false }
		expect(
			calendarCardContent({ widgetId: 'calendar', showTitle: 0 }, hidden),
		).toEqual({ ...content, showTitle: true })
		expect(
			calendarCardContent(
				{ widgetId: 'calendar', showTitle: 1 },
				{ ...content, showTitle: true },
			),
		).toEqual({ ...content, showTitle: false })
	})

	it('leaves every other widget as it is', () => {
		expect(
			calendarCardContent({ widgetId: 'files', showTitle: 1 }, content),
		).toBe(content)
	})
})
