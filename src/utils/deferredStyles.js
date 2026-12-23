/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Workspace preloads its big stylesheets instead of linking them, so they
 * do not hold back the first-paint shell's first paint (REQ-FPS-007,
 * PageController::deferredStylesFor). Before the app mounts, they are linked
 * right after the app's own launchpad.css, the place they had in the cascade.
 *
 * @spec openspec/specs/first-paint-shell/spec.md
 */

/** The preload links the page carries for the deferred sheets. */
const PRELOADS = 'link[rel="preload"][as="style"][data-launchpad-style]'

/** The app stylesheet every Nextcloud page links; the deferred sheets follow it. */
const ANCHOR = 'link[rel="stylesheet"][href*="/launchpad/css/launchpad.css"]'

/**
 * Link every preloaded app stylesheet, in order, after launchpad.css.
 *
 * @param {Document} doc The page.
 * @return {Promise<void>} Settles once every sheet loaded or failed to load.
 * @spec openspec/specs/first-paint-shell/spec.md
 */
export function linkDeferredStyles(doc = document) {
	let anchor = doc.querySelector(ANCHOR)
	const loads = [...doc.querySelectorAll(PRELOADS)].map((preload) => {
		const sheet = doc.createElement('link')
		sheet.rel = 'stylesheet'
		sheet.href = preload.getAttribute('href')
		const loaded = new Promise((resolve) => {
			sheet.addEventListener('load', resolve, { once: true })
			sheet.addEventListener('error', resolve, { once: true })
		})
		if (anchor) {
			anchor.after(sheet)
		} else {
			doc.head.appendChild(sheet)
		}
		anchor = sheet
		return loaded
	})
	return Promise.all(loads).then(() => undefined)
}
