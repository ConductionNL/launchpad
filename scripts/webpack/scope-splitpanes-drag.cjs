/**
 * Webpack loader for splitpanes/dist/splitpanes.css (imported by
 * @nextcloud/vue's NcAppContent): its drag rule `:has(.splitpanes--dragging)`
 * has no subject, so every element on the page is a `:has()` subject and every
 * DOM insertion re-checks all its ancestors. On `html` the rule does the same
 * while a split pane is dragged, because user-select and pointer-events inherit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

const UNSCOPED = /(^|[}\s,])(:has\(\.splitpanes--dragging\))/g

/**
 * Put the subject-less drag rule on `html`.
 *
 * @param {string} source The stylesheet.
 * @return {string} The stylesheet with the drag rule scoped to `html`.
 */
function scopeSplitpanesDrag(source) {
	return source.replace(UNSCOPED, '$1html$2')
}

module.exports = function loader(source) {
	const scoped = scopeSplitpanesDrag(source)
	if (scoped === source && typeof this?.emitWarning === 'function') {
		this.emitWarning(new Error('scope-splitpanes-drag: no subject-less :has(.splitpanes--dragging) rule found; the splitpanes stylesheet changed'))
	}
	return scoped
}
module.exports.scopeSplitpanesDrag = scopeSplitpanesDrag
