#!/usr/bin/env node
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// build-l10n-js.js: merge the strings of @conduction/nextcloud-vue into
// l10n/<locale>.js.
//
// Nextcloud serves l10n/<locale>.js for the reader's language only, so the
// library's strings travel there instead of in the app bundle. This app keeps
// its .js and .json catalogues side by side (the .js is not derived from the
// .json), so the script only adds the library keys the .js does not hold yet.
// The app's own entries, their order and the plural rule stay as they are, and
// the app's value wins on a shared key. l10n/<locale>.json (read by PHP) is
// never touched.
//
// Usage:
//   node scripts/build-l10n-js.js          (npm run l10n:build)
//   node scripts/build-l10n-js.js --check  exit 1 when a .js lacks library keys

'use strict'

const {
	libraryEntries,
} = require('@conduction/nextcloud-vue/scripts/library-l10n-entries.js')
const fs = require('fs')
const path = require('path')
const vm = require('vm')

const L10N_DIR = path.join(__dirname, '..', 'l10n')
const DEFAULT_PLURAL_FORM = 'nplurals=2; plural=(n != 1);'

/**
 * Read the entries and the plural rule out of an existing l10n/<locale>.js.
 *
 * @param {string} file - absolute path of the .js file
 * @return {{id: string|null, entries: object, pluralForm: string}} what the file registers
 */
function readCatalogue(file) {
	const parsed = { id: null, entries: {}, pluralForm: DEFAULT_PLURAL_FORM }
	if (!fs.existsSync(file)) {
		return parsed
	}
	const register = (id, entries, pluralForm) => {
		parsed.id = id
		parsed.entries = entries
		parsed.pluralForm = pluralForm || DEFAULT_PLURAL_FORM
	}
	vm.runInNewContext(fs.readFileSync(file, 'utf8'), { OC: { L10N: { register } } })
	return parsed
}

/**
 * Render one value; plural forms get a space after each comma, as in the file.
 *
 * @param {string|string[]} value - the translation
 * @return {string} the JSON text
 */
function renderValue(value) {
	return Array.isArray(value)
		? `[${value.map((v) => JSON.stringify(v)).join(', ')}]`
		: JSON.stringify(value)
}

/**
 * Render a catalogue as the OC.L10N.register call.
 *
 * @param {string} id - the app id
 * @param {object} entries - the entries to register
 * @param {string} pluralForm - the plural rule
 * @return {string} the file body
 */
function renderJs(id, entries, pluralForm) {
	const body = Object.keys(entries)
		.map((key) => `    ${JSON.stringify(key)} : ${renderValue(entries[key])}`)
		.join(',\n')
	return `OC.L10N.register(\n    ${JSON.stringify(id)},\n    {\n${body}\n},\n${JSON.stringify(pluralForm)}\n);\n`
}

/**
 * Add the library's missing keys to every locale's .js, or under --check list
 * the .js files that lack some.
 */
function main() {
	const check = process.argv.includes('--check')
	const stale = []
	const locales = fs
		.readdirSync(L10N_DIR)
		.filter((f) => f.endsWith('.js'))
		.map((f) => f.slice(0, -3))
		.sort()
	for (const locale of locales) {
		const jsFile = path.join(L10N_DIR, `${locale}.js`)
		const current = readCatalogue(jsFile)
		const missing = Object.entries(libraryEntries(locale)).filter(
			([key]) => !(key in current.entries),
		)
		if (missing.length === 0) {
			continue
		}
		if (check) {
			stale.push(`l10n/${locale}.js`)
		} else {
			const entries = { ...current.entries, ...Object.fromEntries(missing) }
			fs.writeFileSync(
				jsFile,
				renderJs(current.id, entries, current.pluralForm),
			)
		}
	}
	if (stale.length > 0) {
		console.error(`Browser catalogue lacks library strings: ${stale.join(', ')}`)
		console.error('Run `npm run l10n:build` and commit the result.')
		process.exit(1)
	}
}

main()
