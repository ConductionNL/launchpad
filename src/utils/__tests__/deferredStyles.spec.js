/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/first-paint-shell/spec.md
 */

import { describe, expect, it } from 'vitest'
import { linkDeferredStyles } from '../deferredStyles.js'

/**
 * A page head as PageController renders the Workspace's.
 *
 * @return {Document} The page.
 */
function workspaceHead() {
	const doc = document.implementation.createHTMLDocument('w')
	doc.head.innerHTML = [
		'<link rel="stylesheet" href="/core/css/server.css">',
		'<link rel="stylesheet" href="/apps/launchpad/css/launchpad.css?v=1">',
		'<link rel="stylesheet" href="/apps/notifications/css/main.css">',
		'<link rel="preload" as="style" href="/apps/launchpad/css/nextcloud-vue.css?v=2" data-launchpad-style="nextcloud-vue">',
		'<link rel="preload" as="style" href="/apps/launchpad/css/launchpad-main.css?v=2" data-launchpad-style="launchpad-main">',
	].join('')
	return doc
}

/**
 * Fire the event a stylesheet link sends, on every sheet the call added.
 *
 * @param {Document} doc The page.
 * @param {string} type 'load' or 'error'.
 * @return {void}
 */
function settleSheets(doc, type) {
	doc.querySelectorAll('link[rel="stylesheet"][href*="?v=2"]').forEach((link) =>
		link.dispatchEvent(new Event(type)),
	)
}

describe('linkDeferredStyles', () => {
	it('links the preloaded sheets in order right after launchpad.css', async () => {
		const doc = workspaceHead()
		const done = linkDeferredStyles(doc)
		settleSheets(doc, 'load')
		await done

		const sheets = [...doc.querySelectorAll('link[rel="stylesheet"]')].map((l) =>
			l.getAttribute('href'),
		)
		expect(sheets).toEqual([
			'/core/css/server.css',
			'/apps/launchpad/css/launchpad.css?v=1',
			'/apps/launchpad/css/nextcloud-vue.css?v=2',
			'/apps/launchpad/css/launchpad-main.css?v=2',
			'/apps/notifications/css/main.css',
		])
	})

	it('waits until every sheet has loaded', async () => {
		const doc = workspaceHead()
		let settled = false
		const done = linkDeferredStyles(doc).then(() => {
			settled = true
		})
		await Promise.resolve()
		expect(settled).toBe(false)
		settleSheets(doc, 'load')
		await done
		expect(settled).toBe(true)
	})

	it('still settles when a sheet fails to load, so the page mounts', async () => {
		const doc = workspaceHead()
		const done = linkDeferredStyles(doc)
		settleSheets(doc, 'error')
		await expect(done).resolves.toBeUndefined()
	})

	it('settles at once on a page without preloaded sheets', async () => {
		const doc = document.implementation.createHTMLDocument('p')
		await expect(linkDeferredStyles(doc)).resolves.toBeUndefined()
		expect(doc.querySelectorAll('link').length).toBe(0)
	})

	it('appends to the head when launchpad.css is not linked', async () => {
		const doc = document.implementation.createHTMLDocument('p')
		doc.head.innerHTML =
			'<link rel="preload" as="style" href="/apps/launchpad/css/nextcloud-vue.css?v=2" data-launchpad-style="nextcloud-vue">'
		const done = linkDeferredStyles(doc)
		settleSheets(doc, 'load')
		await done
		expect(doc.head.lastElementChild.getAttribute('rel')).toBe('stylesheet')
	})
})
