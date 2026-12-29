/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The actions a placement adds to its reader menu (widget-menu-actions):
 * `content.menuActions`, each `{ label, icon?, href }` or
 * `{ label, icon?, event, payload? }`. A link opens; an event goes through
 * nextcloud-vue's header-action resolver to the dashboard's dispatch.
 */

import { resolveWidgetHeaderActions } from '@conduction/nextcloud-vue/src/utils/widgetHeaderActions.js'

/**
 * The app a Nextcloud link points into, '' when it names none.
 *
 * @param {string} href The link.
 * @return {string}
 * @spec openspec/changes/widget-menu-actions/specs/widgets/spec.md#requirement-a-placement-adds-its-own-actions-to-its-reader-menu
 */
export function linkedApp(href) {
	const match = /^(?:https?:\/\/[^/]+)?(?:\/index\.php)?\/apps\/([a-z0-9_]+)(?:[/?#]|$)/i.exec(String(href || ''))
	return match ? match[1] : ''
}

/**
 * Whether a link's app is installed and enabled for this reader. Unknown
 * roots (no `OC.appswebroots`) hide nothing.
 *
 * @param {string} href The link.
 * @param {object|null} roots The apps' web roots.
 * @return {boolean}
 * @spec openspec/changes/widget-menu-actions/specs/widgets/spec.md#requirement-a-placement-adds-its-own-actions-to-its-reader-menu
 */
export function linkAvailable(href, roots) {
	const app = linkedApp(href)
	if (app === '' || !roots || typeof roots !== 'object') {
		return true
	}
	return Object.hasOwn(roots, app)
}

/**
 * The menu entries of a placement's `content.menuActions`, in declared order.
 * An entry needs a label and either an `href` or an `event`; a link into an
 * app this reader does not have is left out.
 *
 * @param {object|null} placement The placement.
 * @param {object} [options] How texts, links and events are handled.
 * @param {(value: unknown) => string} [options.text] Resolves a plain string or a language map for the reader.
 * @param {(href: string) => void} [options.navigate] Opens a link.
 * @param {(action: object) => unknown} [options.dispatch] Receives an event action.
 * @param {object|null} [options.roots] The apps' web roots, `OC.appswebroots` by default.
 * @return {Array<{key: string, label: string, icon: string, run: () => unknown}>}
 * @spec openspec/changes/widget-menu-actions/specs/widgets/spec.md#requirement-a-placement-adds-its-own-actions-to-its-reader-menu
 */
export function placementMenuActions(placement, {
	text = (value) => (typeof value === 'string' ? value : ''),
	navigate = (href) => window.location.assign(href),
	dispatch = () => undefined,
	roots = (typeof window !== 'undefined' && window.OC?.appswebroots) || null,
} = {}) {
	const list = Array.isArray(placement?.content?.menuActions) ? placement.content.menuActions : []
	const entries = []
	list.forEach((entry, index) => {
		if (!entry || typeof entry !== 'object') {
			return
		}
		const label = String(text(entry.label) || '').trim()
		const icon = typeof entry.icon === 'string' ? entry.icon : ''
		const key = `menu-${index}`
		if (label === '') {
			return
		}
		if (typeof entry.href === 'string' && entry.href !== '') {
			if (!linkAvailable(entry.href, roots)) {
				return
			}
			entries.push({ key, label, icon, run: () => navigate(entry.href) })
			return
		}
		if (typeof entry.event === 'string' && entry.event !== '') {
			const action = { type: 'event', event: entry.event, payload: entry.payload ?? null }
			const [resolved] = resolveWidgetHeaderActions(
				{ menuActions: [{ label, icon, action }] },
				{ dispatch },
				'menuActions',
			)
			if (resolved) {
				entries.push({ key, label, icon, run: resolved.run })
			}
		}
	})
	return entries
}
