/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

const nextcloud = require('@nextcloud/stylelint-config')

/**
 * Point the directory extend that @nextcloud/stylelint-config 3.2.2 names at
 * its index file: stylelint 18 resolves extends as ES module specifiers, which
 * cannot import a directory.
 *
 * @param {string} entry An entry of the shared config's `extends`.
 * @return {string} The entry, resolvable by stylelint 18.
 */
function resolvable(entry) {
	return entry === 'stylelint-config-recommended-vue/scss'
		? 'stylelint-config-recommended-vue/scss/index.js'
		: entry
}

module.exports = {
	...nextcloud,
	extends: [].concat(nextcloud.extends).map(resolvable),
	// The shared config's plugins live in its own node_modules.
	plugins: [].concat(nextcloud.plugins ?? []).map((plugin) =>
		require.resolve(plugin, {
			paths: [require.resolve('@nextcloud/stylelint-config')],
		}),
	),
	// Prettier owns whitespace and quote style here. `indentation` and
	// `string-quotes` both contradicted it, and running either fixer broke
	// the other check. stylelint removed both in 16 and errors on an unknown
	// rule even when it is set to null, so they are left out rather than
	// disabled.
	rules: {
		...nextcloud.rules,
	},
}
