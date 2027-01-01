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
 * Whether a link is safe to open: a path on this site (one leading `/`) or an
 * http(s) URL. Anything else, such as `javascript:`, `data:` or a `//host`
 * or `/\\host` link, is refused, as the links widget's server-side validator does.
 *
 * @param {unknown} href The link.
 * @return {boolean}
 * @spec openspec/changes/widget-menu-actions/specs/widgets/spec.md#requirement-a-placement-adds-its-own-actions-to-its-reader-menu
 */
export function safeHref(href) {
	return typeof href === 'string' && /^(?:\/(?![/\\])|https?:\/\/)/i.test(href.trim())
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
export function placementMenuActions(placement, options = {}) {
	const list = Array.isArray(placement?.content?.menuActions) ? placement.content.menuActions : []
	const handlers = { ...defaultHandlers(), ...options }
	return list
		.map((entry, index) => menuEntry(entry, { ...handlers, key: `menu-${index}` }))
		.filter((entry) => entry !== null)
}

/**
 * The handlers placementMenuActions uses when its caller names none.
 *
 * @return {{text: (value: unknown) => string, navigate: (href: string) => void, dispatch: (action: object) => unknown, roots: object|null}}
 */
function defaultHandlers() {
	return {
		text: (value) => (typeof value === 'string' ? value : ''),
		navigate: (href) => window.location.assign(href),
		dispatch: () => undefined,
		roots: (typeof window !== 'undefined' && window.OC?.appswebroots) || null,
	}
}

/**
 * One declared menu action as a menu entry, or null when it cannot be shown.
 *
 * @param {unknown} entry The declared action.
 * @param {{key: string, text: (value: unknown) => string, navigate: (href: string) => void, dispatch: (action: object) => unknown, roots: object|null}} context The entry's key and the handlers.
 * @return {{key: string, label: string, icon: string, run: () => unknown}|null}
 */
function menuEntry(entry, context) {
	const label = entryLabel(entry, context.text)
	if (label === '') {
		return null
	}
	const shown = { key: context.key, label, icon: typeof entry.icon === 'string' ? entry.icon : '' }
	const run = entryRun(entry, { ...context, ...shown })
	return run ? { ...shown, run } : null
}

/**
 * The reader's label of a declared action, '' when it is not an action or has none.
 *
 * @param {unknown} entry The declared action.
 * @param {(value: unknown) => string} text Resolves a plain string or a language map.
 * @return {string}
 */
function entryLabel(entry, text) {
	if (!entry || typeof entry !== 'object') {
		return ''
	}
	return String(text(entry.label) || '').trim()
}

/**
 * What choosing the action does: open its link or dispatch its event; null when neither can run.
 *
 * @param {object} entry The declared action.
 * @param {{label: string, icon: string, navigate: (href: string) => void, dispatch: (action: object) => unknown, roots: object|null}} context Its label and icon, and the handlers.
 * @return {(() => unknown)|null}
 */
function entryRun(entry, context) {
	if (isFilled(entry.href)) {
		return linkRun(entry.href, context)
	}
	if (isFilled(entry.event)) {
		return eventRun({ label: context.label, icon: context.icon, event: entry.event, payload: entry.payload ?? null }, context.dispatch)
	}
	return null
}

/**
 * Opening a link, or null when the link is unsafe or leads into an app this reader lacks.
 *
 * @param {string} href The link.
 * @param {{navigate: (href: string) => void, roots: object|null}} context The handlers.
 * @return {(() => unknown)|null}
 * @spec openspec/changes/widget-menu-actions/specs/widgets/spec.md#requirement-a-placement-adds-its-own-actions-to-its-reader-menu
 */
function linkRun(href, context) {
	const link = typeof href === 'string' ? href.trim() : ''
	if (!safeHref(link) || !linkAvailable(link, context.roots)) {
		return null
	}
	return () => context.navigate(link)
}

/**
 * An event action resolved through nextcloud-vue's header-action resolver.
 *
 * @param {{label: string, icon: string, event: string, payload: unknown}} declared The action's label, icon, event and payload.
 * @param {(action: object) => unknown} dispatch Receives the event action.
 * @return {(() => unknown)|null}
 */
function eventRun(declared, dispatch) {
	const action = { type: 'event', event: declared.event, payload: declared.payload }
	const [resolved] = resolveWidgetHeaderActions(
		{ menuActions: [{ label: declared.label, icon: declared.icon, action }] },
		{ dispatch },
		'menuActions',
	)
	return resolved ? resolved.run : null
}

/**
 * Whether a value is a non-empty string.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isFilled(value) {
	return typeof value === 'string' && value !== ''
}
