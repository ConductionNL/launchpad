#!/usr/bin/env node
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// merge-library-l10n.js: put the @conduction/nextcloud-vue strings into the
// browser catalogue l10n/<locale>.js, so Nextcloud serves only the reader's
// language and the library bundles no catalogue of its own.
//
// l10n/<locale>.js is the Transifex layout and is not generated from the
// .json here, so this script rewrites only the library block: it keeps every
// other entry as it is, drops library entries that are no longer in the
// library, and adds the current ones. The app wins on a shared key (a key in
// l10n/<locale>.json). The .json is never touched (it serves PHP).
//
// Usage:
//   node scripts/merge-library-l10n.js          (npm run l10n:merge-library)
//   node scripts/merge-library-l10n.js --check  exit 1 when a .js is stale

'use strict'

const {
	LIBRARY_MARKER,
	libraryEntries,
} = require('@conduction/nextcloud-vue/scripts/library-l10n-entries.js')
const fs = require('fs')
const path = require('path')

// L10N_REPO_ROOT lets the test suite run this script against a fixture app.
const ROOT = process.env.L10N_REPO_ROOT
	? path.resolve(process.env.L10N_REPO_ROOT)
	: path.resolve(__dirname, '..')
const L10N_DIR = path.join(ROOT, 'l10n')

/**
 * The key of one catalogue body line (`    "key" : value,`).
 *
 * @param {string} line - a body line
 * @return {string} the key
 */
function lineKey(line) {
	const match = line.match(/^\s*("(?:[^"\\]|\\.)*")\s*:/)
	if (match === null) {
		throw new Error(`unreadable catalogue line: ${line}`)
	}
	return JSON.parse(match[1])
}

/**
 * The text the .js should hold once the library block is current. Only
 * library lines are removed or added; every other line stays byte for byte.
 *
 * @param {string} locale - the locale code
 * @param {string} source - the current .js text
 * @return {string} the merged .js text
 */
function merged(locale, source) {
	const app = JSON.parse(
		fs.readFileSync(path.join(L10N_DIR, `${locale}.json`), 'utf8'),
	).translations
	const library = libraryEntries(locale)
	const rows = source.split('\n')
	const open = rows.indexOf('    {')
	const close = rows.indexOf('},', open)
	if (open < 0 || close < 0) {
		throw new Error(`l10n/${locale}.js has an unexpected layout`)
	}
	const body = rows.slice(open + 1, close).map((line) => line.replace(/,$/, ''))
	const kept = body.filter((line) => {
		const key = lineKey(line)
		return key !== LIBRARY_MARKER && !(key in library && !(key in app))
	})
	const present = new Set(kept.map(lineKey))
	for (const key of Object.keys(library)) {
		if (!(key in app) && !present.has(key)) {
			kept.push(`    ${JSON.stringify(key)} : ${JSON.stringify(library[key])}`)
		}
	}
	return [...rows.slice(0, open + 1), kept.join(',\n'), ...rows.slice(close)].join(
		'\n',
	)
}

/** Merge into every locale, or under --check report the stale ones. */
function main() {
	const check = process.argv.includes('--check')
	const stale = []
	for (const file of fs
		.readdirSync(L10N_DIR)
		.filter((f) => f.endsWith('.js'))
		.sort()) {
		const locale = file.slice(0, -3)
		const full = path.join(L10N_DIR, file)
		const current = fs.readFileSync(full, 'utf8')
		const next = merged(locale, current)
		if (next === current) {
			continue
		}
		if (check) {
			stale.push(`l10n/${file}`)
		} else {
			fs.writeFileSync(full, next)
		}
	}
	if (stale.length > 0) {
		console.error(
			`Stale library block: ${stale.join(', ')}\nRun \`npm run l10n:merge-library\` and commit the result.`,
		)
		process.exit(1)
	}
}

if (require.main === module) {
	main()
}

module.exports = { merged }
