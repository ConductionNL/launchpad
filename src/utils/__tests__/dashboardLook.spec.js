/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The look of one dashboard on the client (platform-dashboard-theme-and-css
 * REQ-THM-001/002): the same contrast rules as DashboardLook.php, and the
 * scoped style that draws a look on the dashboard region only.
 */

import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))

import {
	accentCheck,
	contrast,
	cssColourToHex,
	lookStyle,
	normaliseHex,
	pageGroundHex,
	textColorFor,
	themeColourHex,
} from '../dashboardLook.js'

describe('dashboardLook', () => {
	it('normalises hex colours and refuses anything else', () => {
		expect(normaliseHex(' #1F5C3A ')).toBe('#1f5c3a')
		expect(normaliseHex('#abc')).toBe('#aabbcc')
		expect(normaliseHex('green')).toBeNull()
		expect(normaliseHex('url(x)')).toBeNull()
		expect(normaliseHex(null)).toBeNull()
	})

	it('measures WCAG contrast like the server', () => {
		expect(contrast('#000000', '#ffffff')).toBeCloseTo(21, 3)
		expect(contrast('#777777', '#ffffff')).toBeCloseTo(4.48, 2)
	})

	it('puts white text on a dark green background (REQ-THM-002)', () => {
		expect(textColorFor('#12301f')).toBe('#ffffff')
		expect(textColorFor('#f5f5dc')).toBe('#000000')
	})

	it('refuses a pale accent on the white instance background with the ratio the server gives', () => {
		expect(accentCheck('#f5f5dc', null)).toEqual({ ratio: 1.1, readable: false })
		expect(accentCheck('#1f5c3a', null).readable).toBe(true)
		expect(accentCheck('#ffffff', '#12301f').readable).toBe(true)
		expect(accentCheck(null, null)).toEqual({ ratio: null, readable: true })
	})

	it('draws a look as scoped variables, and nothing for a dashboard that follows the theme', () => {
		expect(lookStyle(null)).toEqual({})
		expect(
			lookStyle({
				themeAccent: null,
				themeBackgroundColor: null,
				themeBackgroundResource: null,
			}),
		).toEqual({})

		expect(
			lookStyle({
				themeAccent: '#1f5c3a',
				themeBackgroundColor: '#12301f',
				themeBackgroundResource: 'resource_a.b.jpg',
			}),
		).toEqual({
			'--color-primary-element': '#1f5c3a',
			'--color-primary-element-text': '#ffffff',
			'background-color': '#12301f',
			'--launchpad-look-background': '#12301f',
			color: '#ffffff',
			'--color-main-text': '#ffffff',
			'background-image':
				'url("/index.php/apps/launchpad/resource/resource_a.b.jpg")',
			'background-size': 'cover',
			'background-position': 'center',
		})
	})

	// platform-baseline 'Per-dashboard looks are separate' (REQ-PLB-003):
	// a look sets only the variables of the fields it fills, scoped to the
	// dashboard; every other value stays the organisation theme's.
	it('leaves every value a look does not set to the organisation theme', () => {
		const accentOnly = lookStyle({
			themeAccent: '#1f5c3a',
			themeBackgroundColor: null,
			themeBackgroundResource: null,
		})
		expect(accentOnly).toEqual({
			'--color-primary-element': '#1f5c3a',
			'--color-primary-element-text': '#ffffff',
		})
		expect(Object.keys(accentOnly)).not.toContain('--color-main-text')
		expect(Object.keys(accentOnly)).not.toContain('background-color')

		const groundOnly = lookStyle({
			themeAccent: null,
			themeBackgroundColor: '#12301f',
			themeBackgroundResource: null,
		})
		expect(Object.keys(groundOnly)).not.toContain('--color-primary-element')
		expect(Object.keys(groundOnly)).not.toContain('background-image')
	})

	it('never turns a stored value into CSS it was not meant to be', () => {
		const style = lookStyle({
			themeAccent: 'red;}body{display:none',
			themeBackgroundResource: '../x.png") ; foo: url("y',
		})
		expect(style).toEqual({})
	})
})

describe('the theme colour behind an empty look field (#3491)', () => {
	it('reads a computed colour as #rrggbb, hex or rgb()', () => {
		expect(cssColourToHex(' #00679E ')).toBe('#00679e')
		expect(cssColourToHex('#fff')).toBe('#ffffff')
		expect(cssColourToHex('rgb(23, 23, 23)')).toBe('#171717')
		expect(cssColourToHex('rgba(0, 103, 158, 0.5)')).toBe('#00679e')
		expect(cssColourToHex('')).toBeNull()
		expect(cssColourToHex('var(--x)')).toBeNull()
	})

	it('takes the page value of the custom property, else the fallback', () => {
		const root = document.createElement('div')
		root.style.setProperty('--color-primary-element', '#0082c9')
		root.style.setProperty('--color-main-background', 'rgb(23, 23, 23)')
		document.body.appendChild(root)
		expect(themeColourHex('--color-primary-element', '#000000', root)).toBe(
			'#0082c9',
		)
		expect(themeColourHex('--color-main-background', '#ffffff', root)).toBe(
			'#171717',
		)
		expect(themeColourHex('--not-set', '#00679e', root)).toBe('#00679e')
		root.remove()
	})
})

describe('the Background swatch of an empty field shows the ground behind the widgets (#3491)', () => {
	afterEach(() => {
		document.getElementById('app-content-vue')?.remove()
		document.documentElement.style.removeProperty('--color-background-hover')
	})

	function page(regionBackground, hover) {
		if (hover) {
			document.documentElement.style.setProperty(
				'--color-background-hover',
				hover,
			)
		}
		if (regionBackground !== undefined) {
			const region = document.createElement('div')
			region.id = 'app-content-vue'
			region.style.backgroundColor = regionBackground
			document.body.appendChild(region)
		}
		return document
	}

	it('reads the colour the content region paints, light and dark', () => {
		expect(pageGroundHex('#ffffff', page('rgb(245, 245, 245)'))).toBe('#f5f5f5')
		document.getElementById('app-content-vue').remove()
		expect(pageGroundHex('#ffffff', page('#212121'))).toBe('#212121')
	})

	it('passes over a transparent region to the theme hover colour the ground uses', () => {
		expect(pageGroundHex('#ffffff', page('transparent', '#212121'))).toBe(
			'#212121',
		)
		document.getElementById('app-content-vue').remove()
		expect(pageGroundHex('#ffffff', page('rgba(0, 0, 0, 0)', '#f5f5f5'))).toBe(
			'#f5f5f5',
		)
	})

	it('falls back without a region or theme colour', () => {
		expect(pageGroundHex('#f5f5f5', page(undefined))).toBe('#f5f5f5')
	})
})
