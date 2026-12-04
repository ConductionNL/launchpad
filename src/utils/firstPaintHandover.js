/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The hand-over from the server's first-paint shell to the mounted page
 * (first-paint-skeleton D4). The shell lives in `#launchpad-first-paint`,
 * beside the mount point `#workspace-vue`, not inside it, so mounting Vue
 * does not empty it. While the shell shows, the mount point is laid out but
 * transparent and aria-hidden, under the shell; once the grid has laid out,
 * the mount point becomes visible and the shell goes, in one animation frame,
 * so the page never shows both or neither. Without a shell (the template
 * printed none) both steps do nothing.
 *
 * Opacity and aria-hidden, not visibility or inert: both of those inherit, so
 * lifting them restyles every element of the mounted page (~670 on the
 * Workspace, 10-30 ms), where opacity and aria-hidden restyle the mount point.
 * For the same reason keyboard focus is kept out of the held page by a
 * focusin listener rather than by inert: focus that lands in it is taken off
 * again, and handed back to that element when the page shows.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
 */

/** The shell's id, printed by templates/index.php. */
export const SHELL_ID = 'launchpad-first-paint'

/** The mount point's id. */
export const MOUNT_ID = 'workspace-vue'

/** The element that took focus while the mount point was held, per mount point. */
const heldFocus = new WeakMap()

/**
 * Take focus off an element inside the held mount point, and remember it.
 *
 * @param {FocusEvent} event The focusin event.
 * @return {void}
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
 */
function keepFocusOut(event) {
	const target = event.target
	if (target && typeof target.blur === 'function') {
		heldFocus.set(event.currentTarget, target)
		target.blur()
	}
}

/**
 * Hide the mount point while the shell shows. Call before mounting.
 *
 * @param {Document} [doc] The document.
 * @return {boolean} Whether a shell is showing.
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
 */
export function holdMountWhileShellShows(doc = document) {
	const shell = doc.getElementById(SHELL_ID)
	const mount = doc.getElementById(MOUNT_ID)
	if (!shell || !mount) {
		return false
	}
	mount.style.opacity = '0'
	mount.setAttribute('aria-hidden', 'true')
	mount.addEventListener('focusin', keepFocusOut, true)
	return true
}

/**
 * Show the mounted page and remove the shell, in one animation frame, once
 * the browser has reported the shell's paint (see whenShellPaintReported).
 * Safe to call more than once; without a shell it only makes sure the
 * mount point is visible.
 *
 * @param {Document} [doc] The document.
 * @param {Function} [frame] requestAnimationFrame, or a stand-in.
 * @param {(shell: HTMLElement, done: () => void) => void} [whenReported] whenShellPaintReported, or a stand-in.
 * @return {boolean} Whether a shell was handed over.
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
 */
export function handOver(doc = document, frame = globalThis.requestAnimationFrame?.bind(globalThis), whenReported = whenShellPaintReported) {
	const shell = doc.getElementById(SHELL_ID)
	const mount = doc.getElementById(MOUNT_ID)
	const swap = () => {
		if (mount) {
			mount.style.opacity = ''
			mount.removeAttribute('aria-hidden')
			mount.removeEventListener('focusin', keepFocusOut, true)
			const wanted = heldFocus.get(mount)
			heldFocus.delete(mount)
			if (wanted && wanted.isConnected && (!doc.activeElement || doc.activeElement === doc.body)) {
				wanted.focus()
			}
		}
		doc.getElementById(SHELL_ID)?.remove()
	}
	if (!shell) {
		swap()
		return false
	}
	whenReported(shell, () => {
		if (typeof frame === 'function') {
			frame(swap)
		} else {
			swap()
		}
	})
	return true
}

/**
 * Call `done` once the browser has reported the shell's paint as a
 * largest-contentful-paint candidate, or after `cap` ms, or at once where
 * the browser reports no such paints.
 *
 * Chrome reports a paint only when the frame it was in has been presented,
 * and the page's boot holds the main thread right after the shell's first
 * frame. A shell removed before that report never counts: the page's first
 * useful content then read as the mounted header (~850 ms) although the
 * shell had painted at ~300 ms.
 *
 * @param {HTMLElement} shell The first-paint shell.
 * @param {() => void} done Called once.
 * @param {object} [options] Stand-ins.
 * @param {number} [options.cap] The longest wait in ms.
 * @param {typeof PerformanceObserver} [options.Observer] PerformanceObserver, or a stand-in.
 * @param {typeof setTimeout} [options.setTimer] setTimeout, or a stand-in.
 * @param {typeof clearTimeout} [options.clearTimer] clearTimeout, or a stand-in.
 * @return {void}
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
 */
export function whenShellPaintReported(shell, done, {
	cap = 500,
	Observer = globalThis.PerformanceObserver,
	setTimer = globalThis.setTimeout,
	clearTimer = globalThis.clearTimeout,
} = {}) {
	if (typeof Observer !== 'function' || !(Observer.supportedEntryTypes ?? []).includes('largest-contentful-paint')) {
		done()
		return
	}
	let finished = false
	let observer = null
	let timer = null
	const finish = () => {
		if (finished) {
			return
		}
		finished = true
		observer?.disconnect()
		if (timer !== null) {
			clearTimer(timer)
		}
		done()
	}
	observer = new Observer((list) => {
		if (list.getEntries().some((entry) => entry.element && shell.contains(entry.element))) {
			finish()
		}
	})
	observer.observe({ type: 'largest-contentful-paint', buffered: true })
	timer = setTimer(finish, cap)
}

/**
 * The manifest pages that render the dashboard view, whose grid hands over
 * (Views.vue). Every other page (Marketplace, Reports, Flows, Roadmap) has
 * no grid, so nothing would ever hand over and the shell would stay over it
 * until the 15 s 'could not load' line.
 *
 * @param {object} manifest The merged manifest.
 * @return {Set<string>} The page ids (route names) of the dashboard view.
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
 */
export function workspacePageIds(manifest) {
	return new Set((manifest?.pages ?? [])
		.filter((page) => page?.component === 'WorkspaceApp')
		.map((page) => page.id))
}

/**
 * Hand over at once when the router lands on a page other than the
 * dashboard view; the dashboard view keeps its own hand-over.
 *
 * @param {{name?: string|symbol}} route The route landed on.
 * @param {Set<string>} workspacePages From {@link workspacePageIds}.
 * @param {Document} [doc] The document.
 * @param {(callback: () => void) => unknown} [frame] requestAnimationFrame, or a stand-in.
 * @return {boolean} Whether this call handed over.
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
 */
export function handOverOffTheWorkspace(route, workspacePages, doc = document, frame = globalThis.requestAnimationFrame?.bind(globalThis)) {
	if (workspacePages.has(route?.name) || !doc.getElementById(SHELL_ID)) {
		return false
	}
	return handOver(doc, frame)
}

/** How long a mount waits for a frame that does not come (a tab hidden mid-load). */
export const MOUNT_FRAME_CAP_MS = 1000

/**
 * Run the mount once the browser has drawn its first frame: a task after the
 * next animation frame. Mounting inside the deferred script held the page's
 * DOMContentLoaded, core's scripts behind it (notifications, user status) and
 * the first frame behind a ~230 ms boot task; after the frame the shell paints
 * first and the rest of the page starts its work ~90 ms earlier.
 *
 * A hidden page, or one without requestAnimationFrame, mounts at once (a
 * hidden tab draws no frames); a frame that does not come within the cap
 * mounts anyway. The mount runs once.
 *
 * @param {() => void} mount Mounts the app.
 * @param {object} [env] Stand-ins for tests.
 * @param {Document} [env.doc] The document.
 * @param {((callback: () => void) => unknown)|null} [env.frame] requestAnimationFrame.
 * @param {(callback: () => void, ms: number) => unknown} [env.later] setTimeout.
 * @param {number} [env.capMs] The cap.
 * @return {void}
 * @spec openspec/changes/mount-after-first-frame/specs/first-paint-shell/spec.md#requirement-the-page-mounts-after-its-first-frame
 */
export function mountAfterFirstFrame(mount, {
	doc = document,
	frame = globalThis.requestAnimationFrame?.bind(globalThis),
	later = globalThis.setTimeout.bind(globalThis),
	capMs = MOUNT_FRAME_CAP_MS,
} = {}) {
	let mounted = false
	const run = () => {
		if (mounted) {
			return
		}
		mounted = true
		mount()
	}
	if (typeof frame !== 'function' || doc.visibilityState === 'hidden') {
		run()
		return
	}
	frame(() => later(run, 0))
	later(run, capMs)
}
