/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Open LaunchPad's private-address hatch for a spec whose fixture server
 * listens on this runner (127.0.0.1 by default).
 *
 * WHY. LaunchPad's egress guard refuses private, loopback and link-local
 * addresses ('blocked-private', REQ-ASET-022) on top of Nextcloud's own
 * `allow_local_remote_servers`. An intranet deployment reaches such a host by
 * setting `allowed_sites_reach_private` to `yes` with an allowed-sites mode
 * other than Allow all. Specs fed by a local fixture open exactly that for
 * their run, as an intranet deployment would, and put both back afterwards;
 * without it every fixture-fed test skips as "unreachable".
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
 */

import type { APIRequestContext } from '@playwright/test'

import { expect } from '@playwright/test'

const HATCH =
	'/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/launchpad/allowed_sites_reach_private'
const SITES = '/index.php/apps/launchpad/api/admin/allowed-sites'
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

/**
 * Open the hatch (and leave Allow all for Only this list, keeping the sites)
 * and return the function that restores both.
 *
 * @param admin An API context signed in as an administrator.
 * @return Resolves to a restore function; call it in afterAll.
 */
export async function openPrivateHatch(
	admin: APIRequestContext,
): Promise<() => Promise<void>> {
	const hatchRes = await admin.get(`${HATCH}?format=json`, { headers: OCS })
	const hatchData = hatchRes.ok() ? (await hatchRes.json())?.ocs?.data?.data : null
	const hatchBefore =
		typeof hatchData === 'string' && hatchData !== '' ? hatchData : null

	const sitesRes = await admin.get(SITES, { headers: OCS })
	expect(sitesRes.status(), await sitesRes.text()).toBeLessThan(300)
	const sitesBefore = (await sitesRes.json()) as {
		mode?: string
		sites?: unknown[]
	}

	const opened = await admin.post(`${HATCH}?format=json`, {
		headers: OCS,
		form: { value: 'yes' },
	})
	expect(
		opened.ok(),
		`set allowed_sites_reach_private -> ${opened.status()}`,
	).toBeTruthy()
	if (sitesBefore.mode === 'all') {
		const listed = await admin.put(SITES, {
			headers: OCS,
			data: { sites: sitesBefore.sites ?? [], mode: 'list' },
		})
		expect(listed.status(), await listed.text()).toBeLessThan(300)
	}

	return async () => {
		if (sitesBefore.mode) {
			await admin.put(SITES, {
				headers: OCS,
				data: { sites: sitesBefore.sites ?? [], mode: sitesBefore.mode },
			})
		}
		if (hatchBefore === null) {
			await admin.delete(`${HATCH}?format=json`, { headers: OCS })
		} else {
			await admin.post(`${HATCH}?format=json`, {
				headers: OCS,
				form: { value: hatchBefore },
			})
		}
	}
}
