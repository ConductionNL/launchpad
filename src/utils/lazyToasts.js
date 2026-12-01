/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The toasts of `@nextcloud/dialogs`, loaded on first use.
 *
 * Build only: webpack resolves `@nextcloud/dialogs` to this file for launchpad's
 * own code (webpack.config.js), so call sites keep importing the package and the
 * unit tests keep mocking it. The package carries the translations of every
 * language (~280 KB minified); on the entry bundle every page parsed them
 * before its first screen. Calls made while it loads run in their own order.
 * The shim imports the package as `@nextcloud/dialogs-package` (webpack.config.js),
 * a name the shim alias never answers, so it cannot load itself.
 *
 * @spec openspec/specs/runtime-shell/spec.md
 */

let dialogs = null

/**
 * The package, imported once.
 *
 * @return {Promise<object>} The `@nextcloud/dialogs` module.
 */
function load() {
	dialogs = dialogs || import(/* webpackChunkName: "nextcloud-dialogs" */ '@nextcloud/dialogs-package')
	return dialogs
}

/**
 * A toast function that forwards to the package's own once it has loaded.
 *
 * @param {string} name The export to call.
 * @return {(...args: Array<unknown>) => void} The forwarding function.
 */
function lazyToast(name) {
	return (...args) => {
		load().then((module) => module[name](...args)).catch(() => {})
	}
}

export const showError = lazyToast('showError')
export const showSuccess = lazyToast('showSuccess')
export const showInfo = lazyToast('showInfo')
export const showWarning = lazyToast('showWarning')
