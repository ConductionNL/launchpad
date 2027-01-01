/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end tests for the office tile pack
 * (integrations-office-tiles, task 5): an unknown creator is refused.
 *
 * Placing a "New ..." tile and creating documents from it needs an office
 * server, which the CI fixture does not run; that scenario carries an
 * @e2e exclude in the spec.
 *
 * The add flow is opened through "More" → "Add widget".
 * Accounts are throwaway non-admin accounts logged in from an empty storage
 * state.
 *
 * Gate-19 @e2e traceability:
 *   @e2e office-tiles::unknown-creator-refused
 *
 * @spec openspec/changes/integrations-office-tiles/specs/office-tiles/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	deprovisionUser,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { contextFor } from './support/principals.ts'

const ADMIN = {
	user: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

const API = '/index.php/apps/launchpad/api'

type Account = { username: string; password: string }

let account: Account | null = null

/**
 * An API context as the administrator, or as the given account.
 *
 * @param who the account; the administrator when omitted.
 * @return the context; the caller disposes it.
 */
async function apiAs(who?: Account): Promise<APIRequestContext> {
	return contextFor(who?.username ?? ADMIN.user, who?.password ?? ADMIN.pass)
}

/**
 * The WebDAV etag of a file of the account, or null when it does not exist.
 *
 * @param path the path below the account's root.
 * @return the etag or null.
 */
async function etagOf(path: string): Promise<string | null> {
	const api = await apiAs(account!)
	try {
		const url = `/remote.php/dav/files/${encodeURIComponent(account!.username)}/${path
			.replace(/^\/+/, '')
			.split('/')
			.map(encodeURIComponent)
			.join('/')}`
		const res = await api.fetch(url, {
			method: 'PROPFIND',
			headers: { Depth: '0', 'Content-Type': 'application/xml' },
			data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:"><d:prop><d:getetag/></d:prop></d:propfind>',
		})
		if (res.status() === 404) {
			return null
		}
		expect(res.status(), await res.text()).toBe(207)
		const match = (await res.text()).match(/<d:getetag>([^<]*)<\/d:getetag>/)
		return match ? match[1] : ''
	} finally {
		await api.dispose()
	}
}

test.beforeAll(async () => {
	const admin = await apiAs()
	try {
		const enable = await admin.put(`${API}/admin/settings`, {
			data: { allowUserDash: true },
		})
		expect(enable.status(), await enable.text()).toBeLessThan(300)
	} finally {
		await admin.dispose()
	}
	account = await provisionThrowawayUser('e2e-office')
	const api = await apiAs(account)
	try {
		const created = await api.post(`${API}/dashboard`, {
			data: { name: 'E2E Mijn werkplek' },
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const body = await created.json()
		const dash = body.dashboard ?? body.data?.dashboard ?? body
		const activate = await api.post(`${API}/dashboard/${dash.id}/activate`)
		expect(activate.status(), await activate.text()).toBeLessThan(300)
		const preference = await api.post(`${API}/dashboards/default`, {
			data: { uuid: dash.uuid },
		})
		expect(preference.status(), await preference.text()).toBeLessThan(300)
	} finally {
		await api.dispose()
	}
})

test.afterAll(async () => {
	if (account) {
		await deprovisionUser(account.username)
	}
})

// @e2e office-tiles::unknown-creator-refused
test('an unknown creator is refused with 400 and creates nothing', async () => {
	const api = await apiAs(account!)
	const name = `Nooit ${Date.now()}`
	try {
		const res = await api.post(`${API}/office-tiles/create`, {
			data: { creatorId: 'no-such-creator', name, folder: 'Documents' },
		})
		expect(res.status(), await res.text()).toBe(400)
	} finally {
		await api.dispose()
	}
	for (const extension of [
		'docx',
		'odt',
		'xlsx',
		'ods',
		'pptx',
		'odp',
		'md',
		'txt',
	]) {
		expect(await etagOf(`Documents/${name}.${extension}`)).toBeNull()
	}
})
