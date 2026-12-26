/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin settings page's own first-visit tour (runtime-shell REQ-SHELL-011).
 *
 * The tour is declared in `src/manifest.json` as `launchpad:admin-getting-started`
 * with `trigger: "manual"`, so the Workspace shell never starts it there. The
 * admin page is its own bundle (src/admin.js) without the shell, and runs the
 * tour itself: as a first-visit tour, with its own per-user completion
 * preference and its own browser mirror, so finishing the Workspace tour does
 * not close the admin tour and finishing the admin tour does not close the
 * Workspace tour. The admin page is only served to administrators, so nobody
 * else ever sees it.
 */

import {
	loadWalkthroughSeenVersion,
	persistWalkthroughSeenVersion,
	useWalkthrough,
} from '@conduction/nextcloud-vue'

/**
 * The admin tour's id in `manifest.walkthrough.tours`.
 */
export const ADMIN_TOUR_ID = 'launchpad:admin-getting-started'

/**
 * The key the admin page's walkthrough runs under. The library keeps one
 * walkthrough per key, and the shell around the admin page already runs the
 * Workspace walkthrough under the app id, where the admin tour is manual.
 */
export const ADMIN_TOUR_WALKTHROUGH_KEY = 'launchpad:admin-tour'

/**
 * The per-user preference that records the admin tour as seen, next to the
 * Workspace tour's `walkthrough_completed_version`.
 */
export const ADMIN_TOUR_COMPLETION_KEY = 'admin-walkthrough-completed-version'

/**
 * Appended to the library's browser-mirror key, so the admin tour's mirror is
 * not the Workspace tour's.
 */
export const ADMIN_TOUR_STORAGE_SUFFIX = ':admin-tour'

/**
 * The per-user preference that holds the tour version the administrator
 * closed the tour at (X, backdrop or Escape), so a paused tour stays hidden
 * on the next visit until it is started again (#3457, REQ-SHELL-011).
 */
export const ADMIN_TOUR_PAUSED_KEY = 'admin-walkthrough-paused-version'

/** The localStorage suffix of the paused mirror, apart from the seen one. */
export const ADMIN_TOUR_PAUSED_STORAGE_SUFFIX = ':admin-tour-paused'

/**
 * Which admin settings tab each stop of the admin tour talks about, so the
 * page opens that tab while the stop is shown (#3456, REQ-SHELL-011).
 */
export const ADMIN_TOUR_STOP_TABS = {
	general: 'general',
	templates: 'templates',
	roles: 'roles-permissions',
	sharing: 'sharing',
	kiosk: 'kiosk',
	'demo-data': 'demo-data',
}

/**
 * The manifest the admin page hands the walkthrough: only the admin tour, as a
 * first-visit tour, with the admin completion key. Null when the manifest
 * declares no admin tour.
 *
 * @param {object} manifest The app manifest.
 * @return {object|null} `{ version, walkthrough }` or null.
 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
 */
export function adminTourManifest(manifest) {
	const walkthrough = manifest?.walkthrough
	const tours = Array.isArray(walkthrough?.tours) ? walkthrough.tours : []
	const tour = tours.find(
		(candidate) => candidate && candidate.id === ADMIN_TOUR_ID,
	)
	if (!tour || walkthrough.enabled === false) {
		return null
	}
	return {
		version: manifest.version,
		walkthrough: {
			enabled: true,
			version: walkthrough.version,
			completionConfigKey: ADMIN_TOUR_COMPLETION_KEY,
			tours: [
				{ ...tour, trigger: 'first-visit', steps: openTabSteps(tour.steps) },
			],
		},
	}
}

/**
 * The spotlight of a stop about one tab: the open tab's own button. The
 * manifest names the tab strip; the page opens the stop's tab
 * (ADMIN_TOUR_STOP_TABS), so the open tab is the one the stop talks about,
 * and the card sits under it instead of over the whole panel (#3456).
 */
export const ADMIN_TOUR_OPEN_TAB_TARGET = Object.freeze({
	kind: 'selector',
	selector:
		'[data-testid="cn-admin-settings-tabs"] [role="tab"][aria-selected="true"]',
})

/**
 * The tour's stops with every stop on the tab strip narrowed to the open
 * tab's button (#3456).
 *
 * @param {Array<object>} steps The manifest's stops.
 * @return {Array<object>}
 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
 */
function openTabSteps(steps) {
	return Array.isArray(steps) ? steps.map(narrowToOpenTab) : []
}

/**
 * One stop, narrowed to the open tab's button when it names the tab strip.
 *
 * @param {object} step A stop.
 * @return {object}
 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
 */
function narrowToOpenTab(step) {
	return step?.target?.ref === 'cn-admin-settings-tabs'
		? { ...step, target: { ...ADMIN_TOUR_OPEN_TAB_TARGET } }
		: step
}

/**
 * A storage that keeps the admin tour's browser mirror under its own keys.
 * Without a usable base storage it keeps nothing, rather than falling back to
 * the shared mirror.
 *
 * @param {Storage|null} [base] The storage to wrap; `window.localStorage` when omitted.
 * @param {string} [suffix] The key suffix; the seen mirror's by default.
 * @return {{getItem: (key: string) => (string|null), setItem: (key: string, value: string) => void, removeItem: (key: string) => void}} The scoped storage.
 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
 */
export function adminTourStorage(base, suffix = ADMIN_TOUR_STORAGE_SUFFIX) {
	const storage = base === undefined ? browserStorage() : base
	if (!storage) {
		return { getItem: () => null, setItem: () => {}, removeItem: () => {} }
	}
	return {
		getItem: (key) => storage.getItem(key + suffix),
		setItem: (key, value) => storage.setItem(key + suffix, value),
		removeItem: (key) => storage.removeItem(key + suffix),
	}
}

/**
 * Read the tour version this administrator paused the admin tour at, '' when
 * not paused (#3457).
 *
 * @param {string} appId The app id.
 * @param {{http?: object, storage?: Storage|null}} [options] Injected HTTP client and storage.
 * @return {Promise<string>}
 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
 */
export function loadAdminTourPaused(appId, options = {}) {
	return loadWalkthroughSeenVersion(appId, ADMIN_TOUR_PAUSED_KEY, {
		http: options.http,
		storage: adminTourStorage(options.storage, ADMIN_TOUR_PAUSED_STORAGE_SUFFIX),
	})
}

/**
 * Store the tour version the admin tour was paused at, or '' to clear it
 * when the tour is finished, skipped or started again (#3457).
 *
 * @param {string} appId The app id.
 * @param {string} version The paused tour version, or ''.
 * @param {{http?: object, storage?: Storage|null}} [options] Injected HTTP client and storage.
 * @return {Promise<boolean>}
 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
 */
export function persistAdminTourPaused(appId, version, options = {}) {
	return persistWalkthroughSeenVersion(appId, ADMIN_TOUR_PAUSED_KEY, version, {
		http: options.http,
		storage: adminTourStorage(options.storage, ADMIN_TOUR_PAUSED_STORAGE_SUFFIX),
	})
}

/**
 * The version the user last finished the admin tour at, or '' when never.
 *
 * @param {string} appId The app id.
 * @param {object} [options] `{ http, storage }` injection points for tests.
 * @return {Promise<string>} The seen version.
 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
 */
export function loadAdminTourSeen(appId, options = {}) {
	return loadWalkthroughSeenVersion(appId, ADMIN_TOUR_COMPLETION_KEY, {
		http: options.http,
		storage: adminTourStorage(options.storage),
	})
}

/**
 * Record the admin tour as finished at a version, for this user.
 *
 * @param {string} appId The app id.
 * @param {string} version The app version.
 * @param {object} [options] `{ http, storage }` injection points for tests.
 * @return {Promise<boolean>} True when the server preference was written.
 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
 */
export function persistAdminTourSeen(appId, version, options = {}) {
	return persistWalkthroughSeenVersion(appId, ADMIN_TOUR_COMPLETION_KEY, version, {
		http: options.http,
		storage: adminTourStorage(options.storage),
	})
}

/**
 * The browser's localStorage, or null where it cannot be used.
 *
 * @return {Storage|null}
 */
function browserStorage() {
	try {
		return typeof window === 'undefined' ? null : window.localStorage
	} catch {
		return null
	}
}

/**
 * Run the admin tour again from its first step, every step shown. The tour
 * engine is kept per walkthrough key with the seen version it was created
 * with, so remounting the tour with an empty seen version does not start it.
 *
 * @param {object} tourManifest The admin tour manifest ({@link adminTourManifest}).
 * @return {void}
 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
 */
export function restartAdminTour(tourManifest) {
	useWalkthrough(ADMIN_TOUR_WALKTHROUGH_KEY, tourManifest).restart(ADMIN_TOUR_ID)
}
