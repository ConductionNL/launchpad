/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The children of a well (container) or a tabs widget, by key (REQ-WDG-050):
 * a child's key is its `id`, else its `uuid` (the server keys every child as
 * it stores the content, `ContainerChildKeys`). An embed token names a child
 * as `<placement id>.<child key>`; Duplicate and Remove in a child's edit
 * menu change the content of the widget on the dashboard that holds it.
 *
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
 */

import { placeNewWidget } from '../composables/useNestedGridManager.js'
import { childUseKey, textOf } from './tileSort.js'

/** A key an embed subject may carry (the server's `splitSubject`). */
const EMBEDDABLE_KEY = /^[A-Za-z0-9_-]{1,64}$/

/**
 * The embed subject id of a child, or '' when it cannot be named yet.
 *
 * @param {number|string|null} ownerId The id of the widget on the dashboard that holds the child.
 * @param {object|null} child The child.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
 */
export function childSubjectId(ownerId, child) {
	const key = childUseKey(child)
	if (!/^[1-9][0-9]*$/.test(String(ownerId ?? '')) || !EMBEDDABLE_KEY.test(key)) {
		return ''
	}
	return `${ownerId}.${key}`
}

/**
 * Every child of a content at any depth, each with the path of titles to it.
 *
 * @param {object|null} content The content of a well or tabs widget.
 * @param {Array<string>} trail The titles above this content.
 * @return {Array<{child: object, trail: Array<string>}>}
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
 */
export function allChildren(content, trail = []) {
	if (!isContent(content)) {
		return []
	}
	return childLists(content).flatMap(({ list, title }) =>
		listChildren(list, title ? [...trail, title] : trail),
	)
}

/**
 * Every child of one list and of the content of each, with their trails.
 *
 * @param {Array<object>} list The children.
 * @param {Array<string>} trail The titles above the list.
 * @return {Array<{child: object, trail: Array<string>}>}
 */
function listChildren(list, trail) {
	return list
		.filter((child) => child && typeof child === 'object')
		.flatMap((child) => [
			{ child, trail },
			...allChildren(child.content, [...trail, childLabel(child)]),
		])
}

/**
 * A short name for a child: its title, else its type.
 *
 * @param {object} child The child.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
 */
export function childLabel(child) {
	// REQ-WTL-003: a title may arrive as a language map; name it in the reader's language.
	const candidates = [
		child?.customTitle,
		child?.content?.title,
		child?.content?.label,
		child?.tileTitle,
		child?.title,
	].map(textOf)
	const title = candidates.find((value) => value.trim() !== '')
	return title ? title.trim() : String(child?.type ?? '')
}

/**
 * The content with the child of this key copied: the copy follows the
 * original in the same list, without a key (the server gives it one), below
 * the other children on the inner grid. Null when there is no such child.
 *
 * @param {object} content The content of the widget on the dashboard.
 * @param {string} key The child's key.
 * @return {object|null}
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
 */
export function duplicateChildIn(content, key) {
	return changeChildIn(content, {
		key,
		change: (list, at) => {
			const copy = JSON.parse(JSON.stringify(list[at]))
			delete copy.id
			delete copy.uuid
			const bottom = list.reduce(
				(max, child) =>
					Math.max(
						max,
						(Number(child?.gridY) || 0)
							+ (Number(child?.gridHeight) || 0),
					),
				0,
			)
			if (copy.gridY !== undefined || copy.gridHeight !== undefined) {
				copy.gridY = bottom
			}
			return [...list.slice(0, at + 1), copy, ...list.slice(at + 1)]
		},
	})
}

/**
 * The content without the child of this key; null when there is no such child.
 *
 * @param {object} content The content of the widget on the dashboard.
 * @param {string} key The child's key.
 * @return {object|null}
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
 */
export function removeChildIn(content, key) {
	return changeChildIn(content, {
		key,
		change: (list, at) => [...list.slice(0, at), ...list.slice(at + 1)],
	})
}

/**
 * The child of this key at any depth, or null.
 *
 * @param {object|null} content The content of the widget on the dashboard.
 * @param {string} key The child's key.
 * @return {object|null}
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
 */
export function findChildIn(content, key) {
	return (
		allChildren(content).find(
			({ child }) => key !== '' && childUseKey(child) === key,
		)?.child ?? null
	)
}

/**
 * The content with the child of this key changed by a patch (Configure in
 * a child's edit menu); null when there is no such child.
 *
 * @param {object} content The content of the widget on the dashboard.
 * @param {{key: string, patch: object}} edit The child's key and its changed fields.
 * @return {object|null}
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
 */
export function patchChildIn(content, edit) {
	return changeChildIn(content, {
		key: edit.key,
		change: (list, at) =>
			list.map((child, i) => (i === at ? { ...child, ...edit.patch } : child)),
	})
}

/**
 * The child lists of a content: a well's placements and every tab's.
 *
 * @param {object} content The content.
 * @return {Array<{list: Array<object>, title: string, tab: (number|null)}>}
 */
function childLists(content) {
	const lists = []
	if (Array.isArray(content?.placements)) {
		lists.push({ list: content.placements, title: '', tab: null })
	}
	if (Array.isArray(content?.tabs)) {
		content.tabs.forEach((tab, index) => {
			if (tab && Array.isArray(tab.placements)) {
				lists.push({
					list: tab.placements,
					title: String(tab.title ?? ''),
					tab: index,
				})
			}
		})
	}
	return lists
}

/**
 * The content with the list holding the child of this key changed, at any
 * depth; nothing else is touched. Null when no child has the key.
 *
 * @param {object} content The content.
 * @param {{key: string, change: function(Array<object>, number): Array<object>}} edit The child's key and how its list changes.
 * @return {object|null}
 */
function changeChildIn(content, edit) {
	if (!isContent(content) || edit.key === '') {
		return null
	}
	for (const entry of childLists(content)) {
		const list = changeList(entry.list, edit)
		if (list !== null) {
			return withList(content, { tab: entry.tab, list })
		}
	}
	return null
}

/**
 * One list changed: the child of the key here, or inside one of the children.
 *
 * @param {Array<object>} list The children.
 * @param {{key: string, change: function(Array<object>, number): Array<object>}} edit The child's key and how its list changes.
 * @return {Array<object>|null}
 */
function changeList(list, edit) {
	const at = list.findIndex((child) => childUseKey(child) === edit.key)
	if (at !== -1) {
		return edit.change(list, at)
	}
	for (let index = 0; index < list.length; index++) {
		const inner = changeChildIn(list[index]?.content, edit)
		if (inner !== null) {
			return list.map((child, i) =>
				i === index ? { ...child, content: inner } : child,
			)
		}
	}
	return null
}

/**
 * The content with one child list replaced.
 *
 * @param {object} content The content.
 * @param {{tab: (number|null), list: Array<object>}} entry The tab the list belongs to (null: the well's own list) and the new list.
 * @return {object}
 */
function withList(content, entry) {
	if (entry.tab === null) {
		return { ...content, placements: entry.list }
	}
	return {
		...content,
		tabs: content.tabs.map((t, i) =>
			i === entry.tab ? { ...t, placements: entry.list } : t,
		),
	}
}

/**
 * Whether this is a content object (a well's or a tab's holder).
 *
 * @param {object|null|undefined} content The value.
 * @return {boolean}
 */
function isContent(content) {
	return content !== null && typeof content === 'object'
}

/**
 * REQ-CONT-010 / REQ-TABS-006: the content with a new child added: to the
 * container's own placements, or to the placements of the tab with `tabKey`.
 * The child lands at the inner grid's first free spot (REQ-CONT-002) and no
 * other child moves. Null when the tab is not there.
 *
 * @param {object|null} content The holder's content.
 * @param {{child: object, tabKey?: (string|null), size?: {w: number, h: number}}} add The child, the tab, the size.
 * @return {object|null}
 * @spec openspec/specs/container-widget/spec.md#requirement-req-cont-010-add-widget-here
 */
export function addChildIn(content, add) {
	const holder = isContent(content) ? content : {}
	const tabKey = add.tabKey ?? null
	let tab = null
	let list = Array.isArray(holder.placements) ? holder.placements : []
	if (tabKey !== null) {
		tab = Array.isArray(holder.tabs)
			? holder.tabs.findIndex(
					(entry) => entry && String(entry.id) === String(tabKey),
				)
			: -1
		if (tab === -1) {
			return null
		}
		list = Array.isArray(holder.tabs[tab].placements)
			? holder.tabs[tab].placements
			: []
	}
	const spot = placeNewWidget(add.size ?? {}, list)
	const child = {
		...add.child,
		gridX: spot.x,
		gridY: spot.y,
		gridWidth: spot.w,
		gridHeight: spot.h,
	}
	const next = [...list, child]
	if (tab === null) {
		return { ...holder, placements: next }
	}
	return {
		...holder,
		tabs: holder.tabs.map((entry, i) =>
			i === tab ? { ...entry, placements: next } : entry,
		),
	}
}

/** The grid fields a child carries inside a well's or tab's own grid. */
const GEOMETRY = ['gridX', 'gridY', 'gridWidth', 'gridHeight']

/**
 * The stored children with the places a renderer reports after a move or
 * resize in the inner grid (REQ-CONT-005). Only the grid fields are taken
 * over, by index, so the renderer's reader-language content never replaces
 * the stored text. A tabs widget reports its tabs, a well its placements.
 *
 * @param {object} stored The stored content of the widget that holds the children.
 * @param {object} reported The content the renderer reported.
 * @return {object|null} the new content, or null when no child moved.
 * @spec openspec/specs/container-widget/spec.md
 */
export function withChildGeometry(stored, reported) {
	const moved = (children, next) => {
		if (!Array.isArray(children) || !Array.isArray(next)) {
			return null
		}
		let changed = false
		const list = children.map((child, index) => {
			const report = next[index]
			if (
				!child
				|| !report
				|| GEOMETRY.every(
					(field) =>
						report[field] === undefined
						|| report[field] === child[field],
				)
			) {
				return child
			}
			changed = true
			const place = { ...child }
			for (const field of GEOMETRY) {
				if (Number.isFinite(report[field])) {
					place[field] = report[field]
				}
			}
			return place
		})
		return changed ? list : null
	}

	const content = stored ?? {}
	if (Array.isArray(reported?.tabs) && Array.isArray(content.tabs)) {
		let changed = false
		const tabs = content.tabs.map((tab, index) => {
			const list = moved(tab?.placements, reported.tabs[index]?.placements)
			if (list === null) {
				return tab
			}
			changed = true
			return { ...tab, placements: list }
		})
		return changed ? { ...content, tabs } : null
	}
	const list = moved(content.placements, reported?.placements)
	return list === null ? null : { ...content, placements: list }
}
