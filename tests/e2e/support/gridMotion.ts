/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The grid's entrance motion (src/styles/motion.css): in view mode every
 * grid item rises into place with `lp-motion-enter`, a 320 ms translateY with
 * a 50 ms stagger per item. `boundingBox()` includes that transform, so two
 * boxes read one after the other while it runs describe two animation
 * frames: items of one row sit a pixel apart, and a line read after its
 * heading sits above the heading's bottom. A layout assertion reads the
 * boxes once the motion has ended.
 */

import type { Page } from '@playwright/test'

/** The keyframes every grid item enters with. */
export const ENTRANCE_ANIMATION = 'lp-motion-enter'

/**
 * Wait until no grid item on the page is still entering.
 *
 * @param page The page.
 * @param timeoutMs Give up after this long.
 */
export async function entranceSettled(
	page: Page,
	timeoutMs = 10_000,
): Promise<void> {
	await page.waitForFunction(
		(name) =>
			document
				.getAnimations()
				.every(
					(animation) =>
						(animation as CSSAnimation).animationName !== name
						|| animation.playState === 'finished',
				),
		ENTRANCE_ANIMATION,
		{ timeout: timeoutMs },
	)
}
