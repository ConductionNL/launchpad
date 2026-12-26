/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The look of one dashboard (platform-dashboard-theme-and-css REQ-THM-001/002):
 * the same contrast rules the server enforces in DashboardLook.php, so the
 * editor can show the refusal before saving, and the CSS variables that draw
 * the look on the dashboard region only.
 */

import { generateUrl } from '@nextcloud/router'

/** The least contrast an accent needs against the background (WCAG 2.2 SC 1.4.11). */
export const MIN_ACCENT_CONTRAST = 3

/** The background a dashboard without a background colour of its own is drawn on. */
export const INSTANCE_BACKGROUND = '#ffffff'

/**
 * A colour as lower-case `#rrggbb`, or null when it is not a hex colour.
 *
 * @param {string} colour The colour as entered.
 * @return {string|null}
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-each-dashboard-can-have-its-own-look-req-thm-001
 */
export function normaliseHex(colour) {
	let value = String(colour ?? '')
		.trim()
		.toLowerCase()
	const short = value.match(/^#([0-9a-f])([0-9a-f])([0-9a-f])$/)
	if (short) {
		value = `#${short[1]}${short[1]}${short[2]}${short[2]}${short[3]}${short[3]}`
	}
	return /^#[0-9a-f]{6}$/.test(value) ? value : null
}

/**
 * A CSS colour as the theme gives it (`#rgb`, `#rrggbb` or `rgb()`/`rgba()`)
 * as lower-case `#rrggbb`, or null when it is neither.
 *
 * @param {string} value The computed value of a custom property.
 * @return {string|null}
 * @spec openspec/changes/archive/2026-11-27-own-look-fields/specs/dashboards/spec.md#requirement-a-colour-field-shows-its-picker-beside-its-input-req-thm-005
 */
export function cssColourToHex(value) {
	const hex = normaliseHex(value)
	if (hex !== null) {
		return hex
	}
	const rgb = String(value ?? '')
		.trim()
		.match(/^rgba?\(\s*(\d{1,3})[\s,]+(\d{1,3})[\s,]+(\d{1,3})/i)
	if (!rgb) {
		return null
	}
	return (
		'#'
		+ rgb
			.slice(1, 4)
			.map((part) => Math.min(255, Number(part)).toString(16).padStart(2, '0'))
			.join('')
	)
}

/**
 * The colour a dashboard uses where its own look leaves a colour empty:
 * the theme's value of a custom property, read from the page, or the given
 * fallback where the page gives none (#3491).
 *
 * @param {string} property The custom property, like `--color-primary-element`.
 * @param {string} fallback The `#rrggbb` to use without a theme value.
 * @param {Element|null} [element] Where to read it; the document root by default.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-27-own-look-fields/specs/dashboards/spec.md#requirement-a-colour-field-shows-its-picker-beside-its-input-req-thm-005
 */
export function themeColourHex(property, fallback, element = null) {
	return (
		cssColourToHex(
			themeProperty(property, element ?? globalThis.document?.documentElement),
		) ?? fallback
	)
}

/**
 * The colour painted behind a dashboard's widgets, for an empty Background
 * colour field: the computed background of the content region that paints it
 * (#app-content-vue, nextcloud-vue's page ground), else the theme's
 * --color-background-hover that ground uses, else the fallback (#3491).
 * A transparent region is passed over, as it paints nothing.
 *
 * @param {string} fallback The `#rrggbb` to use without either.
 * @param {Document|null} [doc] The page; the current document by default.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-27-own-look-fields/specs/dashboards/spec.md#requirement-a-colour-field-shows-its-picker-beside-its-input-req-thm-005
 */
export function pageGroundHex(fallback, doc = null) {
	const page = doc ?? globalThis.document
	const region = page?.getElementById?.('app-content-vue')
	if (region) {
		const painted = String(
			globalThis.getComputedStyle(region).backgroundColor ?? '',
		).trim()
		const transparent =
			painted === ''
			|| painted === 'transparent'
			|| /^rgba\([^)]*,\s*0(\.0+)?\s*\)$/i.test(painted)
		const hex = transparent ? null : cssColourToHex(painted)
		if (hex !== null) {
			return hex
		}
	}
	return themeColourHex(
		'--color-background-hover',
		fallback,
		page?.documentElement ?? null,
	)
}

/**
 * The computed value of a custom property on an element, '' without one.
 *
 * @param {string} property The custom property.
 * @param {Element|undefined} root Where to read it.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-27-own-look-fields/specs/dashboards/spec.md#requirement-a-colour-field-shows-its-picker-beside-its-input-req-thm-005
 */
function themeProperty(property, root) {
	return root ? globalThis.getComputedStyle(root).getPropertyValue(property) : ''
}

/**
 * The WCAG relative luminance of a `#rrggbb` colour.
 *
 * @param {string} colour The colour.
 * @return {number}
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-a-look-must-stay-readable-req-thm-002
 */
export function relativeLuminance(colour) {
	const [r, g, b] = [1, 3, 5].map((offset) => {
		const value = parseInt(colour.slice(offset, offset + 2), 16) / 255
		return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4
	})
	return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

/**
 * The WCAG contrast ratio between two colours.
 *
 * @param {string} first One colour.
 * @param {string} second The other.
 * @return {number}
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-a-look-must-stay-readable-req-thm-002
 */
export function contrast(first, second) {
	const a = relativeLuminance(first)
	const b = relativeLuminance(second)
	return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)
}

/**
 * Black or white, whichever reads better on the background.
 *
 * @param {string} background The background colour.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-a-look-must-stay-readable-req-thm-002
 */
export function textColorFor(background) {
	return contrast('#000000', background) >= contrast('#ffffff', background)
		? '#000000'
		: '#ffffff'
}

/**
 * The accent's contrast against the background, and whether the server will accept it.
 *
 * @param {string|null} accent The accent, or null for none.
 * @param {string|null} background The background, or null for the instance's.
 * @return {{ratio: number|null, readable: boolean}}
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-a-look-must-stay-readable-req-thm-002
 */
export function accentCheck(accent, background) {
	if (!accent) {
		return { ratio: null, readable: true }
	}
	const ratio =
		Math.round(contrast(accent, background || INSTANCE_BACKGROUND) * 10) / 10
	return {
		ratio,
		readable:
			contrast(accent, background || INSTANCE_BACKGROUND)
			>= MIN_ACCENT_CONTRAST,
	}
}

/**
 * The inline style that draws a dashboard's look on its region: the accent as
 * Nextcloud's primary colour variables, the background colour with black or
 * white text, and the background image. Empty for a dashboard that follows
 * the theme, so nothing outside the region and nothing on such a dashboard
 * changes.
 *
 * @param {object|null} dashboard The dashboard.
 * @return {object}
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-each-dashboard-can-have-its-own-look-req-thm-001
 */
export function lookStyle(dashboard) {
	return {
		...accentStyle(normaliseHex(dashboard?.themeAccent)),
		...backgroundColorStyle(normaliseHex(dashboard?.themeBackgroundColor)),
		...backgroundImageStyle(String(dashboard?.themeBackgroundResource ?? '')),
	}
}

/**
 * The accent as Nextcloud's primary colour variables, or nothing without one.
 *
 * @param {string|null} accent The accent.
 * @return {object}
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-each-dashboard-can-have-its-own-look-req-thm-001
 */
function accentStyle(accent) {
	if (!accent) {
		return {}
	}
	return {
		'--color-primary-element': accent,
		'--color-primary-element-text': textColorFor(accent),
	}
}

/**
 * The background colour with black or white text, or nothing without one.
 * The colour is also exposed as `--launchpad-look-background`, so a theme
 * that narrows the dashboard column can carry it to the window's sides.
 *
 * @param {string|null} background The background colour.
 * @return {object}
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-each-dashboard-can-have-its-own-look-req-thm-001
 */
function backgroundColorStyle(background) {
	if (!background) {
		return {}
	}
	const text = textColorFor(background)
	return {
		'background-color': background,
		'--launchpad-look-background': background,
		color: text,
		'--color-main-text': text,
	}
}

/**
 * The background image of a LaunchPad resource, or nothing for no or another name.
 *
 * @param {string} resource The resource file name.
 * @return {object}
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-each-dashboard-can-have-its-own-look-req-thm-001
 */
function backgroundImageStyle(resource) {
	if (
		!/^[A-Za-z0-9][A-Za-z0-9._-]*\.(png|jpe?g|gif|webp|svg)$/i.test(resource)
		|| resource.includes('..')
	) {
		return {}
	}
	return {
		'background-image': `url("${generateUrl('/apps/launchpad/resource/' + encodeURIComponent(resource))}")`,
		'background-size': 'cover',
		'background-position': 'center',
	}
}
