/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Keep a scrolling region reachable by keyboard: while its content is taller
 * than its box it gets tabindex 0, role "region" and a label (WCAG 2.1.1,
 * axe scrollable-region-focusable); when it fits, the attributes go again.
 * The widget library draws the scrolling list, so the host adds the attributes.
 *
 * @param {Element|null} root The element to search inside.
 * @param {string} selector The scrolling region's selector.
 * @param {string} label The accessible name for the region.
 * @return {void}
 *
 * @spec exclude generic keyboard-reachability helper (WCAG 2.1.1) with no capability of its own; its one caller, WidgetWrapper.vue, carries the widgets spec.
 */
export function syncScrollRegions(root, selector, label) {
	if (!root || typeof root.querySelectorAll !== 'function') {
		return
	}
	root.querySelectorAll(selector).forEach((el) => {
		if (el.scrollHeight > el.clientHeight + 1) {
			el.setAttribute('tabindex', '0')
			el.setAttribute('role', 'region')
			el.setAttribute('aria-label', label)
		} else if (el.getAttribute('tabindex') === '0') {
			el.removeAttribute('tabindex')
			el.removeAttribute('role')
			el.removeAttribute('aria-label')
		}
	})
}
