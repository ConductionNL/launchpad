/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Workspace floor (Ruben, 13 Dec 2026): the Workspace page itself with
 * every bundle launchpad ships to the browser blocked, so the floor carries
 * exactly the core Nextcloud scripts the Workspace page carries (core-main,
 * core-common, the unsupported-browser check and its parser chunk,
 * notifications, user_status) and floor and subject differ only by
 * launchpad's own work. The bare Dashboard floor it replaces carried a
 * different set of core work, so the ADR-124 budget partly measured core.
 *
 * budget.json names the floor page as the Workspace path plus
 * FLOOR_MARKER; a navigation to a URL with the marker runs with
 * LAUNCHPAD_ASSETS blocked (Chromium's Network.setBlockedURLs, which also
 * blocks cached responses and, unlike page.route, leaves the HTTP cache on).
 * Every other navigation runs unblocked. The switch is made before the
 * navigation starts, so no request of the floor page can slip through.
 *
 * Without launchpad's scripts nothing renders the page's `main` landmark (the
 * mounted app does), so the harness's default ready selector would never
 * match: on the floor page markFloorMain gives Nextcloud's own content region
 * `role="main"` once the document is parsed.
 *
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-first-paint-is-measured-against-the-speed-rule-req-fps-007
 */

import type { Page } from '@playwright/test'

/** Query marker of the floor page in tests/performance/budget.json. */
export const FLOOR_MARKER = 'perf-floor=without-launchpad-assets'

/** What launchpad ships to the browser: its scripts, styles and translations. */
export const LAUNCHPAD_ASSETS = [
	'*/launchpad/js/*',
	'*/launchpad/css/*',
	'*/launchpad/l10n/*',
]

/**
 * The blocked URL patterns for a navigation to `url`.
 *
 * @param url The URL navigated to.
 * @return LAUNCHPAD_ASSETS for the floor page, none for every other page.
 */
export function blockedFor(url: string): string[] {
	return String(url).includes(FLOOR_MARKER) ? LAUNCHPAD_ASSETS : []
}

/**
 * On the floor page, give Nextcloud's content region the main role when no
 * main landmark exists. Runs in the browser as an init script, so it takes no
 * outside references.
 *
 * @param marker FLOOR_MARKER.
 * @param doc The document (the page's own in the browser).
 * @param href The page's address.
 */
export function markFloorMain(
	marker: string,
	doc: Document = document,
	href: string = location.href,
): void {
	if (!href.includes(marker)) {
		return
	}
	const mark = () => {
		if (doc.querySelector('main, [role="main"]') === null) {
			;(doc.getElementById('content') ?? doc.body)?.setAttribute(
				'role',
				'main',
			)
		}
	}
	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', mark)
	} else {
		mark()
	}
}

/**
 * Make `page` load the floor page without launchpad's assets. Chromium only;
 * on another browser the floor page loads in full (a stricter floor, never a
 * looser one).
 *
 * @param page Playwright page.
 * @return Whether blocking is active.
 */
export async function installLaunchpadFreeFloor(page: Page): Promise<boolean> {
	let cdp
	try {
		cdp = await page.context().newCDPSession(page)
		await cdp.send('Network.enable')
	} catch {
		return false
	}
	await page.addInitScript(markFloorMain, FLOOR_MARKER)
	const session = cdp
	let current = ''
	const goto = page.goto.bind(page)
	page.goto = async (url: string, options?: Parameters<Page['goto']>[1]) => {
		const urls = blockedFor(url)
		const key = urls.join(' ')
		if (key !== current) {
			await session.send('Network.setBlockedURLs', { urls })
			current = key
		}
		return goto(url, options)
	}
	return true
}
