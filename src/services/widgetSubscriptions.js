// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * Widgets follow the data they show. A widget subscribes with the register
 * and schema pairs it reads; a write anywhere on the board (a task ticked in
 * a list, a ticket taken on) is announced on `cn:objects-changed`
 * (nextcloud-vue's `dispatchObjectsChanged`), and every subscribed widget
 * whose pairs match reads again. So ticking a task in "Mijn taken" also takes
 * it out of "Vandaag eerst" and recounts the banner, without a page reload.
 *
 * Cached tile counts of the changed pair are forgotten first, so the reread
 * asks the server instead of reusing an answer from before the write.
 *
 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md
 */

import { forgetTileCounts } from './tileCount.js'

/**
 * The window event nextcloud-vue announces a change on
 * (`OBJECTS_CHANGED_EVENT` in its utils/objectSignals.js, not exported from
 * the package barrel).
 */
export const OBJECTS_CHANGED_EVENT = 'cn:objects-changed'

/**
 * A pair as a comparable value: register and schema as strings, '' for none.
 *
 * @param {unknown} source Anything with `register` and `schema`.
 * @return {{register: string, schema: string}} The pair.
 */
function pairOf(source) {
	const value = (field) => {
		const raw = source && typeof source === 'object' ? source[field] : null
		return raw === undefined || raw === null ? '' : String(raw)
	}
	return { register: value('register'), schema: value('schema') }
}

/**
 * Whether a change concerns a source. A part the change leaves out (null)
 * matches every source, as `dispatchObjectsChanged` documents; a source
 * without a schema reads nothing a change can name.
 *
 * @param {{register: string|null, schema: string|null}|null} change The event's detail.
 * @param {unknown} source A source the widget reads.
 * @return {boolean}
 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-a-widget-reads-again-when-a-source-it-shows-changes
 */
export function changeMatches(change, source) {
	const pair = pairOf(source)
	if (pair.schema === '') {
		return false
	}
	const asked = pairOf(change)
	return (
		(asked.register === '' || asked.register === pair.register)
		&& (asked.schema === '' || asked.schema === pair.schema)
	)
}

/**
 * Whether a change concerns any source the widget reads now.
 *
 * @param {function(): Array<object>} sources The pairs the widget reads now.
 * @param {object} change The event's detail.
 * @return {boolean}
 */
function readsAny(sources, change) {
	const read = typeof sources === 'function' ? sources() : []
	return Array.isArray(read) && read.some((s) => changeMatches(change, s))
}

/**
 * Subscribe to changes of the sources a widget reads.
 *
 * `sources` is called on every change, so a widget can hand in what it
 * currently reads (its own content, plus what its last load named). The
 * listener runs once per matching change; a change that arrives while the
 * previous call has not settled is folded into one more call after it, so a
 * burst of writes never queues a reread per write.
 *
 * @param {function(): Array<object>} sources The register and schema pairs the widget reads now.
 * @param {function(object): (Promise<void>|void)} listener Reads again; gets the change.
 * @return {function(): void} Unsubscribe; call it when the widget unmounts.
 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-a-widget-reads-again-when-a-source-it-shows-changes
 */
export function subscribeToSources(sources, listener) {
	if (typeof window === 'undefined') {
		return () => {}
	}
	let running = null
	let again = null
	const run = (change) => {
		running = Promise.resolve()
			.then(() => listener(change))
			.catch(() => {})
			.finally(() => {
				running = null
				if (again) {
					const next = again
					again = null
					run(next)
				}
			})
	}
	const onChange = (event) => {
		const change = event?.detail || {}
		if (!readsAny(sources, change)) {
			return
		}
		forgetTileCounts(change)
		if (running) {
			again = change
			return
		}
		run(change)
	}
	window.addEventListener(OBJECTS_CHANGED_EVENT, onChange)
	return () => window.removeEventListener(OBJECTS_CHANGED_EVENT, onChange)
}
