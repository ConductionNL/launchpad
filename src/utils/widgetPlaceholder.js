/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { resolveWidgetPlaceholder } from '@conduction/nextcloud-vue'
import kinds from '../../lib/Service/first-paint-kinds.json'
import registry from '../../lib/Service/widget-placeholders.json'

/**
 * The registry entry the page has for a widget type, as far as its
 * placeholder goes: nextcloud-vue's declaration (the committed copy of
 * `widget-placeholders.json`, the file the server reads too), else the shape
 * of a type launchpad registers itself (`first-paint-kinds.json`). A
 * launcher tile (`tile-<id>`) is the `tile` type.
 *
 * @param {string|undefined} type The widget type (a placement's `widgetId`).
 * @return {{placeholder: object|string}|undefined} An entry with `placeholder`, or undefined.
 * @spec openspec/changes/archive/2026-11-28-widget-declared-placeholders/specs/first-paint-shell/spec.md#requirement-the-placeholder-shape-comes-from-the-widgets-declaration-req-fps-009
 */
export function placeholderRegistryEntry(type) {
	if (typeof type !== 'string' || type === '') {
		return undefined
	}
	// A launcher tile (`tile-<id>`, made by the tile endpoint) is the `tile` type, as on the server.
	if (type.startsWith('tile-')) {
		type = 'tile'
	}
	const declared = Object.hasOwn(registry, type) ? registry[type] : (Object.hasOwn(kinds.kinds, type) ? kinds.kinds[type] : undefined)
	return declared === undefined ? undefined : { placeholder: declared }
}

/**
 * The shape a placement's content asks for: the first matching rule of its
 * type in `first-paint-kinds.json` `byContent`. A rule matches when its
 * `field` equals `equals`, is one of `in`, or (neither given) is set and not
 * empty; a rule without `field` always matches. The same rules as
 * FirstPaintShell::contentShape on the server.
 *
 * @param {string|undefined} type The widget type.
 * @param {object|null|undefined} content The placement's content.
 * @return {string|null} The shape, or null when no rule matches.
 * @spec openspec/changes/skeletons-follow-the-loaded-layout/tasks.md#task-1
 */
export function contentPlaceholder(type, content) {
	const rules = typeof type === 'string' && Object.hasOwn(kinds.byContent ?? {}, type) ? kinds.byContent[type] : []
	const bag = content && typeof content === 'object' ? content : {}
	for (const rule of Array.isArray(rules) ? rules : []) {
		if (!rule || typeof rule.shape !== 'string') {
			continue
		}
		if (rule.field !== undefined) {
			const value = bag[rule.field]
			let match
			if (Object.hasOwn(rule, 'equals')) {
				match = value === rule.equals
			} else if (Array.isArray(rule.in)) {
				match = rule.in.includes(value)
			} else {
				match = value !== undefined && value !== null && value !== '' && value !== false && !(Array.isArray(value) && value.length === 0)
			}
			if (!match) {
				continue
			}
		}
		return rule.shape
	}
	return null
}

/**
 * The shape a placement waits in: the manifest's declaration on the
 * placement, the shape its content asks for, the registry's for its type, the Nextcloud widget's from the
 * catalogue, else rows. The same order as FirstPaintShell on the server, so
 * the shell and the mounted card draw the same shape.
 *
 * @param {object|null|undefined} placement The placement (its `placeholder` and `widgetId`).
 * @param {object|null|undefined} catalogueWidget The catalogue descriptor of a Nextcloud widget.
 * @return {{shape: string, count?: number}} The shape to draw.
 * @spec openspec/changes/archive/2026-11-28-widget-declared-placeholders/specs/first-paint-shell/spec.md#requirement-the-placeholder-shape-comes-from-the-widgets-declaration-req-fps-009
 */
export function placementPlaceholder(placement, catalogueWidget) {
	const type = typeof placement?.widgetId === 'string' && placement.widgetId.startsWith('tile-') ? 'tile' : placement?.widgetId
	const byContent = contentPlaceholder(type, placement?.content)
	// A shape the installed library does not know is skipped, so the type's own declaration decides.
	const known = byContent !== null && resolveWidgetPlaceholder({ placeholder: byContent }).shape === byContent
	// A list's own limit says how many rows it loads, so its card waits that tall (at most 6).
	const limit = Number(placement?.content?.limit)
	const count = Number.isInteger(limit) && limit > 0 ? Math.min(limit, 6) : undefined
	const entry = known ? { placeholder: count ? { shape: byContent, count } : byContent } : placeholderRegistryEntry(placement?.widgetId)
	return resolveWidgetPlaceholder(placement ?? {}, entry, catalogueWidget ?? undefined)
}
