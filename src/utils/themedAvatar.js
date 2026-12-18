/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Nextcloud's avatar for the reader's theme (#3438). The server links every
 * avatar to `core.avatar.getAvatar` (`/avatar/{userId}/{size}`) because it
 * cannot see the theme the reader uses (the default theme follows the
 * device). On a dark page the URL gets Nextcloud's dark variant,
 * `/avatar/{userId}/{size}/dark`, as Nextcloud's own avatars do. An uploaded
 * picture is served unchanged on both routes, so only generated avatars
 * change.
 */

/** `/avatar/{userId}/{size}` at the end of the path, before any query. */
const AVATAR_PATH = /(\/avatar\/[^/?#]+\/\d+)(?=[?#]|$)/

/**
 * Whether the page is drawn in a dark theme. Nextcloud's theming sets
 * `--background-invert-if-dark` to `invert(100%)` on every dark theme
 * (explicit or following the device), the same signal @nextcloud/vue reads.
 *
 * @param {Element} [element] The element whose computed style to read.
 * @return {boolean} True on a dark theme.
 * @spec openspec/specs/people-widget/spec.md
 */
export function isDarkTheme(element) {
	try {
		const target =
			element || (typeof document !== 'undefined' ? document.body : null)
		if (
			!target
			|| typeof window === 'undefined'
			|| typeof window.getComputedStyle !== 'function'
		) {
			return false
		}
		const value = window
			.getComputedStyle(target)
			.getPropertyValue('--background-invert-if-dark')
		return String(value).trim() === 'invert(100%)'
	} catch {
		return false
	}
}

/**
 * The avatar URL for the theme: the dark variant on a dark theme, the URL as
 * given otherwise. A URL that is not Nextcloud's avatar route, or already
 * names a variant, is returned unchanged.
 *
 * @param {string} url The avatar URL the server sent.
 * @param {boolean} [dark] Whether the theme is dark (read from the page when omitted).
 * @return {string} The URL to draw.
 * @spec openspec/specs/people-widget/spec.md
 */
export function themedAvatarUrl(url, dark = isDarkTheme()) {
	if (typeof url !== 'string' || url === '' || dark !== true) {
		return url
	}
	return url.replace(AVATAR_PATH, '$1/dark')
}

/**
 * The users with their `avatarUrl` set for the theme. A user without a
 * string `avatarUrl` is passed through as it is.
 *
 * @param {Array<object>} users The users the server sent.
 * @param {boolean} [dark] Whether the theme is dark (read from the page when omitted).
 * @return {Array<object>} The users to draw.
 * @spec openspec/specs/people-widget/spec.md
 */
export function withThemedAvatars(users, dark = isDarkTheme()) {
	if (dark !== true) {
		return users
	}
	return users.map((user) => {
		if (!user || typeof user.avatarUrl !== 'string') {
			return user
		}
		const avatarUrl = themedAvatarUrl(user.avatarUrl, true)
		return avatarUrl === user.avatarUrl ? user : { ...user, avatarUrl }
	})
}
