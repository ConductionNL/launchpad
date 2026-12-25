#!/usr/bin/env node
/**
 * l10n translation-PARITY gate.
 *
 * Guards that every REQUIRED locale carries a real translation for every
 * English source key. Without this, a new English string ships and the other
 * languages silently fall back to English with a green pipeline — the app
 * slowly stops "fully supporting" those languages.
 *
 * The required set is the official language of every European country plus
 * Russian and Turkish (ISO 639-1). Override with L10N_REQUIRED_LOCALES.
 *
 * For BOTH translation sets that exist in the app:
 *   • frontend  l10n/en.json + l10n/en.js         -> l10n/<locale>.js
 *   • backend   l10n/en.json ({ translations })  -> l10n/<locale>.json
 *
 * l10n/en.js carries only the entries whose English differs from its key
 * (renamed message ids and plurals): an identity entry costs bytes on every
 * page and changes nothing, because a missing key already reads as the key.
 * So the English source of the frontend set is l10n/en.json, which holds every
 * English string, completed by those few en.js entries.
 * it asserts, for every required locale:
 *   1. the locale file exists,
 *   2. it contains every key present in the English source (no MISSING keys),
 *   3. no value is empty / whitespace-only (no UNTRANSLATED placeholders);
 *      for plural arrays, no element may be empty.
 *   4. every plural form keeps the count (%n or {count}) where English has it:
 *      form 0 against the English singular, and any form the locale's own
 *      plural rule picks for a count of 2 or more against the English plural.
 *      A Russian "Каждую минуту" in form 0 renders for 21 minutes as well, and
 *      a singular without %n in a locale whose form 0 is only n=1 still drops
 *      the number the English shows.
 *
 * Values identical to English are allowed (cognates / proper nouns / acronyms
 * are legitimately the same) and are NOT reported. This used to say they were
 * "counted"; nothing counts them. So an English copy standing in for a missing
 * translation passes silently, and it can only be found by its key. Name any
 * such copy in the commit that adds it.
 *
 * Sparse override locales (en, en_US and any other regional en_*) are skipped.
 *
 * Dependency-free pure Node so CI can run it in a bare node container:
 *   node tests/l10n/check-l10n-parity.js
 *
 * Exit codes:
 *   0  every required locale is at full parity for every existing source set
 *   1  one or more locales are missing keys, missing files, empty values,
 *      or plural forms that drop the count
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

'use strict'

const fs = require('fs')
const path = require('path')
const vm = require('vm')

const ROOT = process.cwd()
const L10N_DIR = path.join(ROOT, 'l10n')

// Official language of every European country (ISO 639-1) + Russian + Turkish.
// nl/de/fr/es/it lead (the original supported set); then the EU-24 remainder,
// wider-Europe national languages, and micro-state / co-official nationals.
const EUROPEAN = [
	'nl', 'de', 'fr', 'es', 'it',
	'bg', 'hr', 'cs', 'da', 'et', 'fi', 'el', 'hu', 'ga', 'lv', 'lt', 'mt',
	'pl', 'pt', 'ro', 'sk', 'sl', 'sv',
	'sq', 'is', 'nb', 'sr', 'bs', 'mk', 'uk', 'be', 'ru', 'tr',
	'ca', 'lb', 'rm',
].join(',')

function readJson (p) {
	return JSON.parse(fs.readFileSync(p, 'utf8'))
}

const appId = process.env.L10N_APP_ID
	|| (fs.existsSync(path.join(ROOT, 'package.json'))
		? readJson(path.join(ROOT, 'package.json')).name
		: null)

const REQUIRED = (process.env.L10N_REQUIRED_LOCALES || EUROPEAN)
	.split(',').map((s) => s.trim()).filter(Boolean)

if (!fs.existsSync(L10N_DIR)) {
	console.error(`l10n-parity: no l10n/ directory at ${L10N_DIR}`)
	process.exit(2)
}

// Plural header per loaded .js file; the .json set uses its locale's .js header.
const pluralHeaders = new Map()

/** Load an OC.L10N.register(...) .js file into its translations object. */
function loadJs (file) {
	const code = fs.readFileSync(file, 'utf8')
	let captured = null
	let header = null
	const sandbox = { OC: { L10N: { register: (id, obj, pluralForm) => { captured = obj; header = pluralForm } } } }
	vm.createContext(sandbox)
	vm.runInContext(code, sandbox, { filename: file, timeout: 5000 })
	const out = captured || {}
	pluralHeaders.set(file, header)
	return out
}


/** Load an l10n .json file into its translations object. */
function loadJsonSet (file) {
	return readJson(file).translations || {}
}

/** Count placeholders a plural form must carry: %n and {count}. */
function countTokens (s) {
	return String(s).match(/%n|\{count\}/g) || []
}

/**
 * For a locale's plural header ("nplurals=3; plural=(...);"), the set of form
 * indexes that render for some count of 2 or more. Null when there is no header.
 */
function formsForMany (header) {
	const m = /plural\s*=\s*(.+?);?\s*$/.exec(header || '')
	if (!m) {
		return null
	}
	const pick = vm.runInNewContext(`(n) => +(${m[1]})`, {}, { timeout: 1000 })
	const forms = new Set()
	for (let n = 2; n <= 1000; n++) {
		forms.add(pick(n))
	}
	return forms
}

/** Plural forms that drop a count token the English reference form carries. */
function droppedCounts (enForms, forms, many) {
	const bad = []
	forms.forEach((form, i) => {
		const refs = []
		if (i === 0) {
			refs.push(enForms[0])
		}
		if (i > 0 || (many && many.has(i))) {
			refs.push(enForms[1])
		}
		const missing = refs.flatMap(countTokens).filter((tok) => !String(form).includes(tok))
		if (missing.length) {
			bad.push({ index: i, form, token: missing[0] })
		}
	})
	return bad
}

/** True when a translation value is empty (string) or has an empty plural. */
function isEmpty (v) {
	if ((v === null || v === undefined)) {
		return true
	}
	if (Array.isArray(v)) {
		return v.length === 0 || v.some((e) => typeof e !== 'string' || e.trim() === '')
	}
	return typeof v !== 'string' || v.trim() === ''
}

/**
 * The app's own English source: en.json completed by the en.js entries that
 * are the app's. The library block that scripts/merge-library-l10n.js adds to
 * every .js is the library's, not the app's, so it is not required of locales.
 *
 * @return {object} key -> English value
 */
function appSource() {
	const json = loadJsonSet(path.join(L10N_DIR, 'en.json'))
	const { LIBRARY_MARKER, libraryEntries } = require('@conduction/nextcloud-vue/scripts/library-l10n-entries.js')
	const library = libraryEntries('en')
	const own = {}
	for (const [key, value] of Object.entries(loadJs(path.join(L10N_DIR, 'en.js')))) {
		if (key !== LIBRARY_MARKER && !(key in library && !(key in json))) {
			own[key] = value
		}
	}
	return { ...json, ...own }
}

const sets = [
	{
		kind: 'frontend (.js)',
		enFile: path.join(L10N_DIR, 'en.js'),
		file: (loc) => path.join(L10N_DIR, `${loc}.js`),
		load: loadJs,
		source: appSource,
	},
	{
		kind: 'backend (.json)',
		enFile: path.join(L10N_DIR, 'en.json'),
		file: (loc) => path.join(L10N_DIR, `${loc}.json`),
		load: loadJsonSet,
	},
]

const failures = []
let checkedSets = 0

for (const set of sets) {
	if (!fs.existsSync(set.enFile)) {
		continue // this app does not ship this translation set
	}
	checkedSets++
	const enObj = set.source ? set.source() : set.load(set.enFile)
	const enKeys = Object.keys(enObj)
	const pluralKeys = enKeys.filter((k) => Array.isArray(enObj[k]) && enObj[k].length >= 2)
	for (const loc of REQUIRED) {
		const locFile = set.file(loc)
		if (!fs.existsSync(locFile)) {
			failures.push({ set: set.kind, loc, kind: 'MISSING FILE', detail: path.relative(ROOT, locFile) })
			continue
		}
		let locObj
		try {
			locObj = set.load(locFile)
		} catch (e) {
			failures.push({ set: set.kind, loc, kind: 'UNPARSEABLE', detail: e.message })
			continue
		}
		const missing = enKeys.filter((k) => !Object.hasOwn(locObj, k))
		const empty = enKeys.filter((k) => Object.hasOwn(locObj, k) && isEmpty(locObj[k]))
		if (missing.length || empty.length) {
			failures.push({ set: set.kind, loc, kind: 'INCOMPLETE', missing, empty, total: enKeys.length })
		}
		const jsFile = path.join(L10N_DIR, `${loc}.js`)
		if (!pluralHeaders.has(jsFile) && fs.existsSync(jsFile)) {
			loadJs(jsFile)
		}
		const many = formsForMany(pluralHeaders.get(jsFile))
		const dropped = []
		for (const k of pluralKeys) {
			if (Array.isArray(locObj[k])) {
				for (const d of droppedCounts(enObj[k], locObj[k], many)) {
					dropped.push({ key: k, ...d })
				}
			}
		}
		if (dropped.length) {
			failures.push({ set: set.kind, loc, kind: 'PLURAL COUNT', dropped })
		}
	}
}

const label = appId ? `[${appId}]` : ''
console.log(`l10n-parity ${label}: ${REQUIRED.length} required locales; checked ${checkedSets} translation set(s)`)

if (checkedSets === 0) {
	console.log('l10n-parity: no en.js / en.json source set found — nothing to check')
	process.exit(0)
}

if (failures.length === 0) {
	console.log('l10n-parity: OK — every required locale is at full parity (no missing keys, no empty values, every plural keeps its count)')
	process.exit(0)
}

console.error('\nl10n-parity: FAIL — required language support is incomplete:')
for (const f of failures) {
	if (f.kind === 'MISSING FILE') {
		console.error(`  • ${f.set} ${f.loc}: locale file missing (${f.detail})`)
	} else if (f.kind === 'UNPARSEABLE') {
		console.error(`  • ${f.set} ${f.loc}: cannot parse (${f.detail})`)
	} else if (f.kind === 'PLURAL COUNT') {
		console.error(`  • ${f.set} ${f.loc}: ${f.dropped.length} plural form(s) drop the count the English shows`)
		for (const d of f.dropped.slice(0, 8)) {
			console.error(`      form ${d.index} lacks ${d.token}: ${JSON.stringify(d.key)} => ${JSON.stringify(d.form)}`)
		}
	} else {
		console.error(`  • ${f.set} ${f.loc}: ${f.missing.length} missing key(s), `
			+ `${f.empty.length} empty value(s) of ${f.total}`)
		for (const k of f.missing.slice(0, 8)) {
			console.error(`      missing: ${JSON.stringify(k)}`)
		}
		if (f.missing.length > 8) {
			console.error(`      … +${f.missing.length - 8} more missing`)
		}
		for (const k of f.empty.slice(0, 4)) {
			console.error(`      empty:   ${JSON.stringify(k)}`)
		}
	}
}
console.error('\nEvery required locale must translate every English source key. '
	+ 'Add the missing/empty translations to the locale file(s) above. '
	+ 'A plural form that renders a count must keep %n or {count}.')
process.exit(1)
