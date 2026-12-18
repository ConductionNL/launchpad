<!-- SPDX-License-Identifier: EUPL-1.2 -->

<template>
	<div class="runtime-shell-search">
		<div class="runtime-shell-search__field" role="search">
			<label :for="inputId" class="hidden-visually">
				{{ t('launchpad', 'Search dashboard tiles') }}
			</label>
			<MagnifyIcon
				:size="18"
				class="runtime-shell-search__icon"
				aria-hidden="true" />
			<input
				:id="inputId"
				ref="inputEl"
				type="text"
				class="runtime-shell-search__input"
				role="combobox"
				aria-autocomplete="list"
				aria-haspopup="listbox"
				:aria-expanded="hasResults"
				:aria-controls="ariaControls"
				:aria-activedescendant="activeOptionId"
				:placeholder="placeholderText"
				autocomplete="off"
				data-test="quick-search-input"
				:value="search.state.query"
				@input="onInput"
				@keydown="onInputKeydown" />
		</div>

		<!-- Ranked matches (REQ-QSEARCH-002/003). Non-matching tiles are dimmed
		     in the grid itself via the `filter` event — this listbox only
		     lists the current matches for keyboard/mouse selection. -->
		<ul
			v-if="hasResults"
			:id="listboxId"
			class="runtime-shell-search__results"
			role="listbox"
			:aria-label="listboxLabel">
			<li
				v-for="(result, index) in search.state.results"
				:id="optionId(index)"
				:key="result.id"
				role="option"
				:aria-selected="
					index === search.state.activeIndex ? 'true' : 'false'
				"
				class="runtime-shell-search__option"
				:class="{
					'runtime-shell-search__option--active':
						index === search.state.activeIndex,
				}"
				data-test="quick-search-option"
				@mousedown.prevent="onOptionMouseDown(index)">
				<!-- Active match is marked with an icon (not colour alone),
				     satisfying the WCAG "not by colour alone" requirement
				     alongside the background/font-weight styling below. -->
				<CheckIcon
					:size="16"
					class="runtime-shell-search__option-marker"
					:class="{
						'runtime-shell-search__option-marker--hidden':
							index !== search.state.activeIndex,
					}"
					aria-hidden="true" />
				<span>{{ resultLabel(result) }}</span>
			</li>
		</ul>

		<!-- Screen-reader-only live announcement of the result count / no-match
		     state (REQ-QSEARCH-003 WCAG AA requirement). -->
		<p
			class="hidden-visually"
			aria-live="polite"
			data-test="quick-search-status">
			{{ statusMessage }}
		</p>

		<!-- Visible no-results affordance (REQ-QSEARCH-004 "No fallback
		     configured" scenario). Mirrors the sr-only status above, so it is
		     marked aria-hidden to avoid a duplicate announcement. -->
		<p
			v-if="showNoResultsMessage"
			class="runtime-shell-search__empty"
			aria-hidden="true"
			data-test="quick-search-empty">
			{{ noResultsMessage }}
		</p>
	</div>
</template>

<script>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import MagnifyIcon from 'vue-material-design-icons/Magnify.vue'
import {
	isCtrlKFocusShortcut,
	isSlashFocusShortcut,
	useTileSearch,
} from '../composables/useTileSearch.js'
import { LIST_PROP, TEXT_PROP } from '../constants/propDefinitions.js'

let instanceCounter = 0

/**
 * Every mounted bar, in mount order (REQ-QSEARCH-006).
 *
 * While the bar was page chrome exactly one instance ever existed, so each
 * instance could act on `/` and `Ctrl+K` unconditionally. As a placeable
 * widget a dashboard may carry two or more, and every instance's window
 * listener fires on the same keypress — so without a guard the LAST-mounted
 * bar would win, DOM focus being single-valued. That is the arbitrary one
 * (registration order, not visual order). The guard in `onWindowKeydown`
 * gives the shortcut to `activeInstances[0]` instead.
 *
 * Module-level rather than a store: this is transient, render-lifetime
 * coordination between sibling instances that resets on every page load —
 * exactly what a module closure is for, and nothing outside this file has any
 * reason to observe it.
 *
 * @type {object[]}
 */
const activeInstances = []

/**
 * RuntimeShellSearch — the on-dashboard quick-search / launcher bar
 * (tile-quick-search: REQ-QSEARCH-001..004).
 *
 * A self-contained, WCAG AA combobox: labelled `role="search"` input,
 * `role="listbox"` results with `aria-activedescendant` tracking the
 * keyboard-selected match, and an `aria-live` count/no-match announcement.
 * All filter/rank/selection/fallback logic lives in the `useTileSearch`
 * composable — this component is the DOM + keyboard-event binding layer.
 *
 * The owning page (`WorkspaceApp.vue`) supplies the current dashboard's
 * searchable `items` and the `fallbackTarget` setting, and reacts to the
 * emitted events to dim non-matching tiles in the grid, activate the
 * chosen tile, and return focus to the grid on Esc — all of that is a DOM
 * concern outside this component's own tree, hence the event-based
 * contract rather than direct DOM reach-through.
 *
 * @spec openspec/specs/tile-quick-search/spec.md
 */
export default {
	name: 'RuntimeShellSearch',

	components: {
		MagnifyIcon,
		CheckIcon,
	},

	props: {
		/**
		 * The current dashboard's searchable items, `{id, label}` pairs.
		 * Re-filtered live whenever this changes (e.g. after a dashboard
		 * switch or a placement add/remove).
		 */
		items: LIST_PROP,

		/**
		 * The `quicksearch_fallback_target` setting value: `'none'`,
		 * `'unified-search'`, or a validated `https` URL template
		 * containing `{query}` (REQ-QSEARCH-004).
		 */
		fallbackTarget: {
			type: String,
			default: 'none',
		},

		/**
		 * Optional placeholder override supplied by the `search` widget's
		 * config form (REQ-QSEARCH-005). Empty string keeps the built-in
		 * text, which advertises both focus shortcuts.
		 */
		placeholder: TEXT_PROP,

		/**
		 * The admin's search shortcuts `{prefix, name, urlTemplate}` (REQ-SPX-002).
		 */
		shortcuts: {
			type: Array,
			default: () => [],
		},
	},

	emits: ['open', 'filter', 'fallback', 'clear'],

	data() {
		return {
			// One `useTileSearch()` instance per mounted bar. `onOpen` /
			// `onFallback` are thin `$emit` forwarders — this component owns
			// no filter/rank/fallback logic of its own (REQ-QSEARCH-002..004
			// all live in the composable).
			search: useTileSearch({
				onOpen: (item) => {
					this.$emit('open', item)
				},
				onFallback: (action) => {
					this.$emit('fallback', action)
				},
				getFallbackTarget: () => this.fallbackTarget,
				getShortcuts: () => this.shortcuts,
			}),

			instanceId: `runtime-shell-search-${(instanceCounter += 1)}`,
		}
	},

	computed: {
		/**
		 * The id the `<label for=…>` binds to, so the input carries a
		 * programmatically-associated accessible label. Instance-scoped so two
		 * search bars on one page never collide on the same id.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-001
		 * @return {string}
		 */
		inputId() {
			return `${this.instanceId}-input`
		},

		/**
		 * The results listbox id, referenced by the combobox's `aria-controls`
		 * and used as the stem of every `aria-activedescendant` option id.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-003
		 * @return {string}
		 */
		listboxId() {
			return `${this.instanceId}-listbox`
		},

		hasResults() {
			return this.search.state.results.length > 0
		},

		/**
		 * `aria-controls` is only meaningful while the listbox is rendered —
		 * pointing it at an absent element would name a node that is not in
		 * the accessibility tree, so it is dropped when there are no matches.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-003
		 * @return {string|null}
		 */
		/**
		 * Whether the results are shortcuts rather than tiles (REQ-SPX-002/003).
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md
		 */
		showsShortcuts() {
			return Boolean(this.search.state.results[0]?.kind)
		},

		/** @spec openspec/specs/tile-quick-search/spec.md */
		listboxLabel() {
			return this.showsShortcuts
				? this.t('launchpad', 'Search shortcuts')
				: this.t('launchpad', 'Matching tiles')
		},

		ariaControls() {
			return this.hasResults ? this.listboxId : null
		},

		/**
		 * REQ-QSEARCH-003 "Arrow keys move the selection": the active match is
		 * exposed to assistive technology via `aria-activedescendant` on the
		 * input rather than by moving DOM focus into the listbox.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-003
		 * @return {string|null}
		 */
		activeOptionId() {
			return this.search.state.activeIndex >= 0
				? this.optionId(this.search.state.activeIndex)
				: null
		},

		/**
		 * The placeholder advertises both focus shortcuts, so the keyboard
		 * affordance is discoverable without documentation. A `search` widget
		 * may override it with its own text (REQ-QSEARCH-005); the override is
		 * author-supplied and therefore already in the author's language, so
		 * it is used verbatim rather than passed through `t()`.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-001
		 * @return {string}
		 */
		placeholderText() {
			return (
				this.placeholder
				|| this.t('launchpad', 'Search tiles… (/ or Ctrl+K)')
			)
		},

		/**
		 * REQ-QSEARCH-003 WCAG AA requirement: the result count (or
		 * no-match state) is announced via `aria-live`.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-003
		 * @return {string}
		 */
		statusMessage() {
			const query = this.search.state.query
			if (!query) {
				return ''
			}
			const count = this.search.state.results.length
			if (count === 0) {
				return this.noResultsMessage
			}
			if (this.showsShortcuts) {
				return this.search.state.results
					.map((result) => this.resultLabel(result))
					.join(', ')
			}
			return this.n(
				'launchpad',
				'%n matching tile',
				'%n matching tiles',
				count,
			)
		},

		/**
		 * The accessible "no results" text required by the REQ-QSEARCH-004
		 * "No fallback configured" scenario, reused verbatim by the sr-only
		 * live region so both surfaces say the same thing.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-004
		 * @return {string}
		 */
		noResultsMessage() {
			return this.t('launchpad', 'No matching tiles for "{query}"', {
				query: this.search.state.query,
			})
		},

		/**
		 * Gates the visible no-results affordance: shown only once a query has
		 * actually been typed, so an empty bar is not permanently labelled "no
		 * results" (REQ-QSEARCH-004 "No fallback configured").
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-004
		 * @return {boolean}
		 */
		showNoResultsMessage() {
			return (
				this.search.state.query !== ''
				&& this.search.state.results.length === 0
			)
		},
	},

	watch: {
		/** @spec openspec/specs/tile-quick-search/spec.md */
		shortcuts() {
			this.search.setItems(this.items)
		},

		items: {
			immediate: true,
			/**
			 * Re-run the live filter against the new item set whenever the
			 * owning page swaps dashboards or adds/removes a placement, so the
			 * displayed matches never describe a grid that is no longer there.
			 *
			 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-002
			 * @param {Array} newItems the dashboard's searchable `{id,label}` pairs.
			 * @return {void}
			 */
			handler(newItems) {
				this.search.setItems(newItems)
			},
		},
	},

	/** @spec openspec/specs/tile-quick-search/spec.md */
	mounted() {
		// Mount order IS the claim order for the focus shortcut — see
		// `activeInstances` above and `onWindowKeydown` below.
		activeInstances.push(this)
		window.addEventListener('keydown', this.onWindowKeydown)
	},

	/** @spec openspec/specs/tile-quick-search/spec.md */
	beforeUnmount() {
		const index = activeInstances.indexOf(this)
		if (index !== -1) {
			activeInstances.splice(index, 1)
		}
		window.removeEventListener('keydown', this.onWindowKeydown)
	},

	methods: {
		t,
		n,

		/**
		 * The per-option id that `aria-activedescendant` points at. Derived
		 * from the index rather than the tile id so it stays stable against
		 * tile ids that are not valid HTML id tokens.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-003
		 * @param {number} index the option's index in `results`.
		 * @return {string}
		 */
		/**
		 * The visible text of a result: a tile's label, a listed shortcut,
		 * or where a shortcut will search (REQ-SPX-002/003).
		 *
		 * @param {object} result A result from the composable.
		 * @return {string} The text.
		 * @spec openspec/specs/tile-quick-search/spec.md
		 */
		resultLabel(result) {
			if (result.kind === 'shortcut') {
				return result.rest
					? this.t('launchpad', 'Search {name} for {query}', {
							name: result.shortcut.name,
							query: result.rest,
						})
					: this.t('launchpad', 'Type what to search for in {name}', {
							name: result.shortcut.name,
						})
			}
			return result.label
		},

		optionId(index) {
			return `${this.listboxId}-option-${index}`
		},

		/**
		 * Focus the search input from anywhere on the page (REQ-QSEARCH-001).
		 * `/` is ignored while the user is already typing elsewhere; `Ctrl+K`
		 * / `Cmd+K` always focuses and prevents the browser default.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-001
		 * @param {KeyboardEvent} event the window-level keydown event.
		 * @return {void}
		 */
		onWindowKeydown(event) {
			if (!isSlashFocusShortcut(event) && !isCtrlKFocusShortcut(event)) {
				return
			}
			// Only the first-still-mounted bar acts. Checked per keypress
			// rather than cached at mount, so removing the first search
			// widget promotes the next one automatically (REQ-QSEARCH-006).
			if (activeInstances[0] !== this) {
				return
			}
			event.preventDefault()
			this.focusInput()
		},

		/**
		 * Move DOM focus into the search input — the single implementation of
		 * "the quick-search input MUST receive focus" shared by both the `/`
		 * and the `Ctrl+K` shortcut.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-001
		 * @return {void}
		 */
		focusInput() {
			const el = this.$refs.inputEl
			if (el && typeof el.focus === 'function') {
				el.focus()
			}
		},

		/**
		 * REQ-QSEARCH-002 — live, client-side filtering as the user types.
		 * Also forwards the current match-id set so the owning page can dim
		 * non-matching tiles in the grid (`null` = no active query, i.e.
		 * every tile is undimmed).
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-002
		 * @param {InputEvent} event the native input event.
		 * @return {void}
		 */
		onInput(event) {
			this.search.setQuery(event.target.value)
			this.emitFilter()
		},

		/**
		 * Publish the current match-id set to the owning page so non-matching
		 * tiles are de-emphasised in place rather than removed from the grid
		 * layout. `null` means "no active query" — every tile undimmed.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-002
		 * @return {void}
		 */
		emitFilter() {
			const query = this.search.state.query
			// A shortcut query is not a tile filter: no tile is dimmed.
			if (!query || this.showsShortcuts) {
				this.$emit('filter', null)
				return
			}
			this.$emit(
				'filter',
				this.search.state.results.map((r) => r.id),
			)
		},

		/**
		 * REQ-QSEARCH-003 keyboard contract: ArrowUp/ArrowDown move the
		 * selection, Enter opens the active match (or dispatches the
		 * no-match fallback per REQ-QSEARCH-004), Escape clears.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-003
		 * @param {KeyboardEvent} event the input's keydown event.
		 * @return {void}
		 */
		onInputKeydown(event) {
			if (event.key === 'ArrowDown') {
				event.preventDefault()
				this.search.moveSelection(1)
				return
			}
			if (event.key === 'ArrowUp') {
				event.preventDefault()
				this.search.moveSelection(-1)
				return
			}
			if (event.key === 'Enter') {
				event.preventDefault()
				this.search.pressEnter()
				return
			}
			if (event.key === 'Escape') {
				event.preventDefault()
				this.onEscape()
			}
		},

		/**
		 * Mouse/touch selection of a listed match — jumps the active-
		 * selection cursor to the clicked option, then opens it exactly as
		 * Enter would (single code path for "activate a match").
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-003
		 * @param {number} index the clicked option's index in `results`.
		 * @return {void}
		 */
		onOptionMouseDown(index) {
			this.search.state.activeIndex = index
			this.search.pressEnter()
		},

		/**
		 * REQ-QSEARCH-003 "Escape clears and returns focus" scenario. Clears
		 * the composable state, tells the owning page to undim every tile,
		 * and asks it to move focus back to the grid — this component's own
		 * tree doesn't contain the grid, so focus-return is delegated via
		 * the `clear` event.
		 *
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-003
		 * @return {void}
		 */
		onEscape() {
			this.search.clear()
			this.$emit('filter', null)
			this.$emit('clear')
		},
	},
}
</script>

<style scoped>
.runtime-shell-search {
	position: relative;
	/* Fills its widget card at every width (#3774). */
	width: 100%;
}

.runtime-shell-search__field {
	position: relative;
	display: flex;
	align-items: center;
}

.runtime-shell-search__icon {
	position: absolute;
	left: 10px;
	color: var(--color-text-maxcontrast, #767676);
	pointer-events: none;
}

.runtime-shell-search__input {
	width: 100%;
	padding: 8px 12px 8px 36px;
	border: 1px solid var(--color-border, #ddd);
	border-radius: var(--border-radius-large, 20px);
	background: var(--color-main-background, #fff);
	color: var(--color-main-text, #222);
	font: inherit;
}

.runtime-shell-search__input:focus-visible {
	outline: 2px solid var(--color-primary-element, #0082c9);
	outline-offset: 2px;
}

.runtime-shell-search__results {
	position: absolute;
	top: calc(100% + 4px);
	left: 0;
	right: 0;
	z-index: 1000;
	margin: 0;
	padding: 4px;
	list-style: none;
	max-height: 320px;
	overflow-y: auto;
	background: var(--color-main-background, #fff);
	border: 1px solid var(--color-border, #ddd);
	border-radius: var(--border-radius-large, 12px);
	box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
}

.runtime-shell-search__option {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 8px 10px;
	border-radius: var(--border-radius, 6px);
	cursor: pointer;
	color: var(--color-main-text, #222);
}

.runtime-shell-search__option:hover {
	background: var(--color-background-hover, #f5f5f5);
}

/* Active match: background + bold text + the CheckIcon rendered in the
   template together satisfy "not indicated by colour alone" — an icon and
   a font-weight change carry the state independent of the background hue. */
.runtime-shell-search__option--active {
	background: var(--color-primary-element-light, #e4f0fa);
	font-weight: 600;
}

.runtime-shell-search__option-marker {
	flex: 0 0 auto;
	color: var(--color-primary-element, #0082c9);
}

.runtime-shell-search__option-marker--hidden {
	visibility: hidden;
}

.runtime-shell-search__empty {
	margin: 4px 0 0;
	padding: 0 4px;
	color: var(--color-text-maxcontrast, #767676);
	font-size: 0.9em;
}
</style>
