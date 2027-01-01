/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { describe, expect, it } from 'vitest'
import { syncScrollRegions } from '../focusableScrollRegion.js'

/**
 * A root holding one region with the given scroll and client heights.
 *
 * @param {number} scrollHeight The region's content height.
 * @param {number} clientHeight The region's box height.
 * @return {{root: HTMLElement, region: HTMLElement}}
 */
function build(scrollHeight, clientHeight) {
	const root = document.createElement('div')
	const region = document.createElement('div')
	region.className = 'items'
	Object.defineProperty(region, 'scrollHeight', { value: scrollHeight })
	Object.defineProperty(region, 'clientHeight', { value: clientHeight })
	root.appendChild(region)
	return { root, region }
}

describe('syncScrollRegions', () => {
	it('makes an overflowing region focusable and named', () => {
		const { root, region } = build(300, 100)
		syncScrollRegions(root, '.items', 'People')
		expect(region.getAttribute('tabindex')).toBe('0')
		expect(region.getAttribute('role')).toBe('region')
		expect(region.getAttribute('aria-label')).toBe('People')
	})

	it('leaves a region that fits alone and undoes an earlier mark', () => {
		const { root, region } = build(100, 100)
		syncScrollRegions(root, '.items', 'People')
		expect(region.hasAttribute('tabindex')).toBe(false)
		region.setAttribute('tabindex', '0')
		region.setAttribute('role', 'region')
		syncScrollRegions(root, '.items', 'People')
		expect(region.hasAttribute('tabindex')).toBe(false)
		expect(region.hasAttribute('role')).toBe(false)
	})

	it('ignores a missing root', () => {
		expect(() => syncScrollRegions(null, '.items', 'People')).not.toThrow()
	})
})
