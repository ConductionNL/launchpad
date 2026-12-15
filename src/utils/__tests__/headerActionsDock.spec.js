/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The top-right controls dock into a greeting row on the page ground and
 * float otherwise (LpStart; floating, they covered the greeting).
 *
 * @spec openspec/specs/runtime-shell/spec.md#requirement-req-shell-009-no-navigation-panel-the-destinations-are-in-the-more-menu
 */

import { beforeEach, describe, expect, it } from 'vitest'
import {
	HEADER_ACTIONS_CLASS,
	HERO_DOCK_CLASS,
	PAGE_HEADER_DOCK_CLASS,
	resolveHeaderActionsTarget,
	TITLE_WIDGET_DOCK_CLASS,
} from '../headerActionsDock.js'

/**
 * @param {string} html Inner HTML of the container.
 * @return {HTMLElement} The container, attached to the document.
 */
function container(html) {
	const el = document.createElement('div')
	el.className = 'launchpad-container'
	el.innerHTML = html
	document.body.appendChild(el)
	return el
}

const GROUND =
	'<div class="cn-header-widget cn-header-widget--plain cn-header-widget--ground"><div class="cn-header-widget__content"><h2>Goedemiddag</h2><a class="cn-header-widget__cta">Startpagina aanpassen</a></div></div>'

describe('resolveHeaderActionsTarget', () => {
	beforeEach(() => {
		document.body.innerHTML = ''
	})

	it('floats when there is no container', () => {
		expect(resolveHeaderActionsTarget(null, false)).toBeNull()
	})

	it('floats on a dashboard without a greeting on the page ground', () => {
		const el = container(
			'<div class="cn-header-widget"><div class="cn-header-widget__content"></div></div>',
		)
		expect(resolveHeaderActionsTarget(el, false)).toBeNull()
		expect(el.querySelector('.' + HEADER_ACTIONS_CLASS)).toBeNull()
	})

	it('docks into the greeting row, after the greeting, and reuses the same element', () => {
		const el = container(GROUND)
		const target = resolveHeaderActionsTarget(el, false)
		const header = el.querySelector('.cn-header-widget--ground')
		expect(target).not.toBeNull()
		expect(target.parentElement).toBe(header)
		expect(header.lastElementChild).toBe(target)
		expect(resolveHeaderActionsTarget(el, false)).toBe(target)
		expect(el.querySelectorAll('.' + HEADER_ACTIONS_CLASS)).toHaveLength(1)
	})

	it('docks into the title widget at its top right, not into a page row (REQ-TTL-007)', () => {
		const el = container(
			`<div class="${PAGE_HEADER_DOCK_CLASS}"></div><div class="lp-title-widget"><h1>Vandaag</h1><div class="${TITLE_WIDGET_DOCK_CLASS}"></div></div>`,
		)
		expect(resolveHeaderActionsTarget(el, false)).toBe(
			el.querySelector('.' + TITLE_WIDGET_DOCK_CLASS),
		)
	})

	it('docks into the today-first hero at its top right, not into the page title row (LpToday)', () => {
		const el = container(
			`<div class="${PAGE_HEADER_DOCK_CLASS}"></div><section class="today-first"><div class="${HERO_DOCK_CLASS}"></div></section>`,
		)
		expect(resolveHeaderActionsTarget(el, false)).toBe(
			el.querySelector('.' + HERO_DOCK_CLASS),
		)
	})

	it('prefers the title widget over the hero, and leaves the hero while editing', () => {
		const el = container(
			`<div class="${PAGE_HEADER_DOCK_CLASS}"></div><div class="${TITLE_WIDGET_DOCK_CLASS}"></div><section class="today-first"><div class="${HERO_DOCK_CLASS}"></div></section>`,
		)
		expect(resolveHeaderActionsTarget(el, false)).toBe(
			el.querySelector('.' + TITLE_WIDGET_DOCK_CLASS),
		)
		expect(resolveHeaderActionsTarget(el, true)).toBe(
			el.querySelector('.' + PAGE_HEADER_DOCK_CLASS),
		)
	})

	it('leaves the title widget while editing', () => {
		const el = container(
			`<div class="lp-title-widget"><div class="${TITLE_WIDGET_DOCK_CLASS}"></div></div>`,
		)
		expect(resolveHeaderActionsTarget(el, true)).toBeNull()
	})

	it('floats while editing and removes the actions element', () => {
		const el = container(GROUND)
		resolveHeaderActionsTarget(el, false)
		expect(resolveHeaderActionsTarget(el, true)).toBeNull()
		expect(el.querySelector('.' + HEADER_ACTIONS_CLASS)).toBeNull()
	})

	it('moves to the new greeting row when another dashboard replaces it', () => {
		const el = container(GROUND)
		const first = resolveHeaderActionsTarget(el, false)
		el.innerHTML = GROUND
		const second = resolveHeaderActionsTarget(el, false)
		expect(second).not.toBe(first)
		expect(second.parentElement).toBe(
			el.querySelector('.cn-header-widget--ground'),
		)
	})

	it('docks into the page title row on a dashboard without a greeting row', () => {
		const el = container(
			'<header class="launchpad-page-header"><div class="'
				+ PAGE_HEADER_DOCK_CLASS
				+ '"></div></header>',
		)
		const slot = el.querySelector('.' + PAGE_HEADER_DOCK_CLASS)
		expect(resolveHeaderActionsTarget(el, false)).toBe(slot)
		expect(resolveHeaderActionsTarget(el, true)).toBe(slot)
		expect(el.querySelector('.' + HEADER_ACTIONS_CLASS)).toBeNull()
	})
})
