/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { afterEach, describe, expect, it } from 'vitest'
import { tourIsShowing } from '../tourHold.js'

describe('tourIsShowing', () => {
	afterEach(() => {
		document.body.innerHTML = ''
	})

	it('is false with no tour in the page', () => {
		document.body.innerHTML = '<div class="cn-walkthrough-other"></div>'
		expect(tourIsShowing()).toBe(false)
	})

	it('is true while the tour overlay is in the page', () => {
		document.body.innerHTML = '<div class="cn-walkthrough" role="dialog"></div>'
		expect(tourIsShowing()).toBe(true)
	})

	it('is false without a document', () => {
		expect(tourIsShowing(null)).toBe(false)
	})
})
