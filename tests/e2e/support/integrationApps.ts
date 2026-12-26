/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Stage which integration apps the workspace believes are enabled.
 *
 * Add widget offers a type with a `requiresApp` (or `requires.graphql`) only
 * when the page's `integrationApps` initial state says that app is enabled for
 * the viewer (widgetRegistry.js offeredForViewer, #3733). A spec that picks
 * such a type (the Assistant reads through Hermiq, Spend analytics through
 * financeq) would otherwise depend on that app being installed on the
 * instance under test, which CI and the sandbox rigs do not have. This
 * rewrites the state in the page's HTML; the app's own endpoints are still
 * the spec's to stage.
 *
 * @spec openspec/specs/widgets/spec.md
 */

import type { Page } from '@playwright/test'

const STATE =
	/(<input[^>]*id="initial-state-launchpad-integrationApps"[^>]*value=")([^"]*)(")/

/**
 * Make the workspace page report the given apps as enabled (or not).
 *
 * @param page the page, before its first navigation.
 * @param apps app id to enabled flag, merged over what the instance reports.
 * @return nothing.
 */
export async function stageIntegrationApps(
	page: Page,
	apps: Record<string, boolean>,
): Promise<void> {
	await page.route(
		(url) =>
			url.pathname.includes('/apps/launchpad')
			&& !url.pathname.includes('/api/'),
		async (route) => {
			if (route.request().resourceType() !== 'document') {
				await route.fallback()
				return
			}
			const response = await route.fetch()
			const html = (await response.text()).replace(
				STATE,
				(_match, head: string, value: string, tail: string) => {
					let current: Record<string, unknown>
					try {
						current = JSON.parse(
							Buffer.from(value, 'base64').toString('utf8'),
						)
					} catch {
						current = {}
					}
					const merged = Buffer.from(
						JSON.stringify({ ...current, ...apps }),
					).toString('base64')
					return `${head}${merged}${tail}`
				},
			)
			// route.fetch() hands back a decoded body, so the original
			// encoding and length no longer describe it.
			const headers = { ...response.headers() }
			delete headers['content-encoding']
			delete headers['content-length']
			await route.fulfill({ status: response.status(), headers, body: html })
		},
	)
}
