/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * When a widget's content counts as loaded (first-paint-skeleton REQ-FPS-004,
 * task 6): a renderer that declares the `loaded` event in its `emits` is
 * waited for (nextcloud-vue's fetching renderers emit it once their first
 * load has settled, error included); any other renderer counts as loaded
 * after its first render. Until then the card waits in its placeholder.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
 */

/** The event a renderer emits once its first content has settled. */
export const LOADED_EVENT = 'loaded'

/**
 * Whether one options object names the `loaded` event in its own `emits`.
 *
 * @param {unknown} emits The `emits` option.
 * @return {boolean}
 */
function emitsNamesLoaded(emits) {
	if (Array.isArray(emits)) {
		return emits.includes(LOADED_EVENT)
	}
	return (
		emits !== null
		&& typeof emits === 'object'
		&& Object.hasOwn(emits, LOADED_EVENT)
	)
}

/**
 * Whether a renderer component declares the `loaded` event, so the card
 * waits for it instead of counting the first render. The declaration may sit
 * on a mixin or an `extends` base: nextcloud-vue's fetching renderers get it
 * from its `widgetLoaded` mixin, not from their own `emits`.
 *
 * @param {object|null|undefined} component The renderer component (an options object, or a constructor with `options`).
 * @param {number} [depth] How deep the mixin chain has been followed (guards a cycle).
 * @return {boolean}
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
 */
export function rendererEmitsLoaded(component, depth = 0) {
	const options =
		component?.options && !component?.emits && !component?.mixins
			? component.options
			: component
	if (
		!options
		|| (typeof options !== 'object' && typeof options !== 'function')
		|| depth > 8
	) {
		return false
	}
	if (emitsNamesLoaded(options.emits)) {
		return true
	}
	const bases = [
		...(Array.isArray(options.mixins) ? options.mixins : []),
		options.extends,
	].filter(Boolean)
	return bases.some((base) => rendererEmitsLoaded(base, depth + 1))
}

/**
 * The lazy handle of a renderer loaded on demand (nextcloud-vue's
 * `lazyComponent`), or null for a renderer that is there already.
 *
 * @param {object|null|undefined} component The renderer component.
 * @return {{resolved: {value: object|null}, load: () => Promise<object|null>}|null}
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
 */
function lazyHandle(component) {
	const lazy = component?.__cnLazy
	return lazy && typeof lazy.load === 'function' ? lazy : null
}

/**
 * How a mounted renderer settles (first-paint-skeleton REQ-FPS-004, task 6):
 * calls `settle` once its first content is on screen, unless the renderer
 * itself says so with `loaded`.
 *
 * A renderer loaded on demand draws nothing until its chunk is there, so its
 * first render is not its content: the card keeps its placeholder until the
 * chunk has come and the real renderer has rendered (or, when it declares
 * `loaded`, until it emits it). A chunk that fails to load counts as settled,
 * like any other failure. A renderer whose chunk is already there (fetched
 * with the first screen, `preloadFirstViewportRenderers`) or that is not
 * lazy settles after this render: a widget whose data comes with the page
 * shows filled when the page takes over.
 *
 * @param {object|null|undefined} component The registry renderer.
 * @param {() => void} settle Says the content has settled; called at most once here.
 * @param {(cb: () => void) => void} nextTick Runs after the next render.
 * @return {Promise<void>} Resolves once it is decided (for tests).
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
 */
export function settleWhenRendered(component, settle, nextTick) {
	const lazy = lazyHandle(component)
	if (!lazy || lazy.resolved?.value) {
		const real = lazy ? lazy.resolved.value : component
		if (!rendererEmitsLoaded(real)) {
			nextTick(settle)
		}
		return Promise.resolve()
	}
	return Promise.resolve(lazy.load()).then(
		(real) => {
			if (!real) {
				settle()
			} else if (!rendererEmitsLoaded(real)) {
				nextTick(settle)
			}
		},
		() => settle(),
	)
}
