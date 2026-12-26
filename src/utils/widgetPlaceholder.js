/*!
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
	const declared = Object.hasOwn(registry, type)
		? registry[type]
		: Object.hasOwn(kinds.kinds, type)
			? kinds.kinds[type]
			: undefined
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
 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-1
 */
export function contentPlaceholder(type, content) {
	const bag = content && typeof content === 'object' ? content : {}
	const rule = contentRules(type).find((candidate) =>
		contentRuleMatches(candidate, bag),
	)
	return rule === undefined ? null : rule.shape
}

/**
 * The `byContent` rules of a widget type, an empty list when it has none.
 *
 * @param {string|undefined} type The widget type.
 * @return {Array} The type's rules, in order.
 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-1
 */
function contentRules(type) {
	const byContent = kinds.byContent ?? {}
	const rules =
		typeof type === 'string' && Object.hasOwn(byContent, type)
			? byContent[type]
			: []
	return Array.isArray(rules) ? rules : []
}

/**
 * Whether one `byContent` rule matches a placement's content: a rule needs a
 * string `shape`; without `field` it always matches.
 *
 * @param {object|null} rule The rule.
 * @param {object} bag The placement's content.
 * @return {boolean} True when the rule applies.
 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-1
 */
function contentRuleMatches(rule, bag) {
	if (!rule || typeof rule.shape !== 'string') {
		return false
	}
	return rule.field === undefined || contentFieldMatches(rule, bag[rule.field])
}

/**
 * Whether a content value meets a rule's condition: `equals`, else `in`,
 * else set and not empty.
 *
 * @param {object} rule The rule.
 * @param {unknown} value The content field's value.
 * @return {boolean} True when the value meets the condition.
 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-1
 */
function contentFieldMatches(rule, value) {
	if (Object.hasOwn(rule, 'equals')) {
		return value === rule.equals
	}
	if (Array.isArray(rule.in)) {
		return rule.in.includes(value)
	}
	return isFilled(value)
}

/**
 * Whether a content value is set and not empty.
 *
 * @param {unknown} value The value.
 * @return {boolean} False for undefined, null, '', false and an empty list.
 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-1
 */
function isFilled(value) {
	if ([undefined, null, '', false].includes(value)) {
		return false
	}
	return !(Array.isArray(value) && value.length === 0)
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
	const byContent = contentPlaceholder(
		placementType(placement?.widgetId),
		placement?.content,
	)
	// A shape the installed library does not know is skipped, so the type's own declaration decides.
	const known =
		byContent !== null
		&& resolveWidgetPlaceholder({ placeholder: byContent }).shape === byContent
	const count = loadingCount(placement?.content)
	const entry = known
		? { placeholder: count ? { shape: byContent, count } : byContent }
		: placeholderRegistryEntry(placement?.widgetId)
	return resolveWidgetPlaceholder(
		placement ?? {},
		entry,
		catalogueWidget ?? undefined,
	)
}

/**
 * The widget type of a placement's widget id: `tile` for a launcher tile
 * (`tile-<id>`), the id itself otherwise.
 *
 * @param {string|undefined} widgetId The placement's widget id.
 * @return {string|undefined} The widget type.
 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-1
 */
function placementType(widgetId) {
	return typeof widgetId === 'string' && widgetId.startsWith('tile-')
		? 'tile'
		: widgetId
}

/**
 * How many rows a list waits in: its own limit, at most 6, so its card waits
 * as tall as what it loads. Undefined when the content names no limit.
 *
 * @param {object|null|undefined} content The placement's content.
 * @return {number|undefined} The row count.
 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-1
 */
function loadingCount(content) {
	const limit = Number(content?.limit)
	return Number.isInteger(limit) && limit > 0 ? Math.min(limit, 6) : undefined
}
