/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Matching OpenRegister API URLs the way the browser sends them.
 *
 * Since nextcloud-vue 2.248.0 (launchpad#2528) the app's OpenRegister calls go
 * to `/apps/openregister/api/v1/...` when OpenRegister publishes
 * `platform.apiPath`, and to `/apps/openregister/api/...` when it does not.
 * A stub or a request filter that names only one of the two misses the other,
 * so every browser-side matcher in the suite goes through these helpers.
 */

/** `/apps/openregister/api/` followed by an optional `v1/`. */
const OR_API = '/apps/openregister/api/(?:v1/)?'

/**
 * Escape a literal for use inside a RegExp.
 *
 * @param text the literal.
 * @return the escaped text.
 */
function escape(text: string): string {
	return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

/**
 * A RegExp for an OpenRegister API path, versioned or not.
 *
 * @param rest the path after `/api/`, e.g. `objects/dossiq/zaak`.
 * @param options `exact`: the pathname ends there (no deeper segment); default
 *   false, which also matches deeper paths and any query string.
 * @return a RegExp usable with `page.route`, `context.route` or `.test(url)`.
 */
export function orApi(rest: string, options: { exact?: boolean } = {}): RegExp {
	const tail = options.exact ? '(?:[?#].*)?$' : ''
	return new RegExp(`${OR_API}${escape(rest.replace(/^\//, ''))}${tail}`)
}

/**
 * Whether a URL (or pathname) is an OpenRegister API path, versioned or not.
 *
 * @param url the request URL, a URL object or a string.
 * @param rest the path after `/api/`.
 * @param options see {@link orApi}.
 * @return true when it matches.
 */
export function isOrApi(
	url: URL | string,
	rest: string,
	options: { exact?: boolean } = {},
): boolean {
	return orApi(rest, options).test(
		typeof url === 'string' ? url : url.pathname + url.search,
	)
}
