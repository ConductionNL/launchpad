/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Closing the widget picker or the widget form never leaves focus on the page
 * body (REQ-WDG-013 "focus MUST return to the element that triggered the open").
 */

import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

let Views

/**
 * A host with the real Views methods.
 *
 * @return {object} host
 */
function makeHost() {
	const host = {}
	for (const [name, fn] of Object.entries(Views.methods)) {
		host[name] = fn.bind(host)
	}
	return host
}

/**
 * Put the More menu button on the page.
 *
 * @return {HTMLElement} the button.
 */
function moreMenuButton() {
	const menu = document.createElement('div')
	menu.setAttribute('data-testid', 'launchpad-more-menu')
	menu.innerHTML =
		'<button data-testid="launchpad-more-menu-trigger">More</button>'
	document.body.appendChild(menu)
	return menu.querySelector('button')
}

/**
 * Wait until the restore's task has put focus on the element. A fixed wait
 * lost the race on a loaded machine.
 *
 * @param {HTMLElement} element The element focus should land on.
 * @return {Promise<void>}
 */
function focusLandsOn(element) {
	return vi.waitFor(() => expect(document.activeElement).toBe(element))
}

beforeEach(async () => {
	setActivePinia(createPinia())
	Views = (await import('../Views.vue')).default
})

afterEach(() => {
	document.body.innerHTML = ''
})

describe('Views widget dialog focus', () => {
	it('a widget form closed before its focus trap ran gives focus to the More menu button', async () => {
		const button = moreMenuButton()
		const pickerItem = document.createElement('button')
		document.body.appendChild(pickerItem)
		pickerItem.focus()
		const host = makeHost()
		host.widgetDialogOpener = document.activeElement
		host.isCustomWidgetModalOpen = true
		pickerItem.remove()

		host.closeCustomWidgetModal()
		await focusLandsOn(button)

		expect(host.isCustomWidgetModalOpen).toBe(false)
	})

	it('a dismissed widget picker gives focus back to the More menu button', async () => {
		const button = moreMenuButton()
		const host = makeHost()
		host.widgetDialogOpener = null
		host.isWidgetModalOpen = true

		host.onWidgetPickerClose()
		await focusLandsOn(button)

		expect(host.isWidgetModalOpen).toBe(false)
	})
})
