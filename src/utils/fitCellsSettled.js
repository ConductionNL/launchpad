/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Wait until the grid's size-to-content cells have their content's height.
 *
 * CnDashboardGrid sizes such a cell a few frames after it mounts (its content
 * observer resizes a frame after the content renders). Handing the page over
 * from the first-paint shell before that lets the cell grow on screen and the
 * cards under it slide down (on a phone, the title's cell with the install
 * offer and the hidden-widgets notice, board LpMobile). A cell has settled
 * when its widget has mounted (LazyMount) and loaded, and it is as tall as the grid's
 * content fit gives it: its padding and its content's first child, in whole
 * grid rows (CnDashboardGrid `contentFit`).
 *
 * @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
 */

/** How long the wait may hold the hand-over at most, in ms. */
export const SETTLE_CAP_MS = 3000

/**
 * Whether one size-to-content cell is as tall as its content's fit.
 *
 * @param {HTMLElement} cell The `.grid-stack-item` cell.
 * @param {number} rowPx One grid row in px.
 * @return {boolean} True when settled, or when it cannot be measured.
 * @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
 */
export function cellSettled(cell, rowPx) {
	const content = cell.querySelector('.grid-stack-item-content')
	const child = content?.firstElementChild
	// A cell its row maximum caps scrolls instead (GridStack's `size-to-content-max`).
	if (!child || !(rowPx > 0) || cell.classList.contains('size-to-content-max')) {
		return true
	}
	// Its widget is still a LazyMount box, or still loading: the content's height comes later.
	if (
		cell.querySelector(
			'.launchpad-lazy-mount[data-mounted="false"], [aria-busy="true"]',
		)
	) {
		return false
	}
	const padding = cell.clientHeight - content.clientHeight
	const wanted =
		Math.ceil((padding + child.getBoundingClientRect().height) / rowPx - 1e-6)
		* rowPx
	return Math.abs(cell.getBoundingClientRect().height - wanted) < 1
}

/**
 * Call `done` once every size-to-content cell under `root` has settled,
 * checked each frame, or after {@link SETTLE_CAP_MS} at the latest. Without
 * such a cell `done` runs at once; once the grid has left the page (it was
 * rebuilt, and the new one waits for itself) it never runs.
 *
 * @param {HTMLElement|null|undefined} root The grid's element.
 * @param {function(): void} done What to run.
 * @param {object} [options] Injection points for tests.
 * @param {function(function(): void): void} [options.frame] Runs a callback on the next frame.
 * @param {function(): number} [options.now] Millisecond clock.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
 */
export function whenFitCellsSettle(
	root,
	done,
	{
		frame = globalThis.requestAnimationFrame?.bind(globalThis)
			|| ((fn) => setTimeout(fn, 16)),
		now = () => Date.now(),
	} = {},
) {
	const fitCells = () => [
		...root.querySelectorAll('.grid-stack-item[gs-size-to-content]'),
	]
	if (!(root instanceof HTMLElement) || fitCells().length === 0) {
		done()
		return
	}
	const grid = root.querySelector('.grid-stack') || root
	const rowPx = parseFloat(
		getComputedStyle(grid).getPropertyValue('--gs-cell-height'),
	)
	const started = now()
	const check = () => {
		// A grid rebuilt in the meantime hands over from its own mount.
		if (!root.isConnected) {
			return
		}
		// The cells are read again each frame: the grid may render them anew.
		if (
			now() - started >= SETTLE_CAP_MS
			|| fitCells().every((cell) => cellSettled(cell, rowPx))
		) {
			done()
			return
		}
		frame(check)
	}
	check()
}
