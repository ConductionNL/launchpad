/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/widgets/spec.md
 */

import { describe, expect, it } from 'vitest'
import { isTilePlacement } from '../tilePlacement.js'

describe('isTilePlacement', () => {
	it.each([
		['the launcher tile', { widgetId: 'tile' }],
		['the app tile', { widgetId: 'app-tile' }],
		['a launcher tile with an id', { widgetId: 'tile-7' }],
		[
			'an inline tile with a tile type',
			{ widgetId: 'custom-1', tileType: 'link' },
		],
	])('counts %s as a tile', (_label, placement) => {
		expect(isTilePlacement(placement)).toBe(true)
	})

	it.each([
		['a widget that only starts like a tile word', { widgetId: 'tiles' }],
		['a widget named after a tile elsewhere in its id', { widgetId: 'my-tile' }],
		['a widget without a tile type', { widgetId: 'calendar' }],
		['an empty tile type', { widgetId: 'calendar', tileType: '' }],
		['a placement without a widget id', {}],
	])('does not count %s as a tile', (_label, placement) => {
		expect(isTilePlacement(placement)).toBe(false)
	})

	it('answers false for a missing placement', () => {
		expect(isTilePlacement(undefined)).toBe(false)
		expect(isTilePlacement(null)).toBe(false)
	})
})
