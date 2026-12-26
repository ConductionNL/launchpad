/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A negative assertion held over a fixed window.
 *
 * "The page sent no such request" and "the item is not shown" are true the
 * moment the page appears, so checking them once right after a load event
 * proves nothing: a request that goes out 300 ms later is never seen.
 * `networkidle` used to give late requests their chance, but hydra gate-58
 * refuses it (it never settles on a page that polls), and `domcontentloaded`
 * has already fired by the time a spec reaches its assertion.
 *
 * `holdsFor` runs the check repeatedly over a short fixed window and fails on
 * the first sample that breaks it, so a late request or a late render fails
 * the spec instead of slipping past it.
 */

import type { Page } from '@playwright/test'

/** How long a negative condition must hold, in milliseconds. */
export const QUIET_WINDOW_MS = 3_000

/** How often the condition is sampled inside the window, in milliseconds. */
const SAMPLE_MS = 100

/**
 * Assert that `check` keeps passing for `windowMs`.
 *
 * @param page The page whose clock paces the samples.
 * @param check Throws (an `expect` failure) when the condition is broken.
 * @param windowMs How long the condition must hold.
 */
export async function holdsFor(
	page: Page,
	check: () => void | Promise<void>,
	windowMs: number = QUIET_WINDOW_MS,
): Promise<void> {
	const until = Date.now() + windowMs
	await check()
	while (Date.now() < until) {
		await page.waitForTimeout(
			Math.min(SAMPLE_MS, Math.max(0, until - Date.now())),
		)
		await check()
	}
}
