/*!
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Request-context options that really sign in as the given account.
 *
 * Under the test runner `request.newContext()` inherits the config's
 * `storageState`: the admin browser session from global setup. Nextcloud's
 * OCS 401 carries no WWW-Authenticate challenge, so `httpCredentials` with
 * Playwright's default `send: 'unauthorized'` never sends Basic auth, and the
 * context silently rides that admin session. Two things then go wrong:
 *
 *  1. every @PasswordConfirmationRequired call (provisioning config writes,
 *     account creation) answers 403 'Password confirmation is required' once
 *     the session's password confirmation from global setup is older than
 *     30 minutes, so a spec goes red only late in a long run;
 *  2. a context meant for another account (member, non-member) runs as admin.
 *
 * Spread these options into the context instead: no inherited session, and
 * Basic auth on every request (a password login confirms the password on each
 * call). Same fix as fixtures/secondary-user.ts.
 *
 *   api = await request.newContext({
 *       baseURL: BASE_URL,
 *       ...basicAuth(ADMIN.user, ADMIN.pass),
 *       extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
 *   })
 */

/** The parts of APIRequestContext options that sign in as `username`. */
export interface BasicAuthOptions {
	storageState: { cookies: []; origins: [] }
	httpCredentials: { username: string; password: string; send: 'always' }
}

/**
 * Options for a request context that signs in as `username` with Basic auth on
 * every request and without the global-setup browser session.
 *
 * @param username Account to sign in as.
 * @param password That account's password.
 * @return Options to spread into `request.newContext()`.
 */
export function basicAuth(username: string, password: string): BasicAuthOptions {
	return {
		storageState: { cookies: [], origins: [] },
		httpCredentials: { username, password, send: 'always' },
	}
}
