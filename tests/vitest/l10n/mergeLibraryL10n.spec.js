import fs from 'fs'
import { createRequire } from 'module'
import os from 'os'
import path from 'path'
// SPDX-License-Identifier: EUPL-1.2
import { describe, expect, it } from 'vitest'

const require = createRequire(import.meta.url)
const { LIBRARY_MARKER, libraryEntries } = require('@conduction/nextcloud-vue/scripts/library-l10n-entries.js')

/**
 * Run the merge script against a throwaway app with one locale.
 *
 * @param {string} js - the locale's .js catalogue
 * @param {object} app - the locale's .json translations
 * @return {string} the merged .js text
 */
function mergeInFixture(js, app) {
	const root = fs.mkdtempSync(path.join(os.tmpdir(), 'lp-l10n-'))
	fs.mkdirSync(path.join(root, 'l10n'))
	fs.writeFileSync(path.join(root, 'l10n', 'nl.js'), js)
	fs.writeFileSync(path.join(root, 'l10n', 'nl.json'), JSON.stringify({ translations: app }))
	process.env.L10N_REPO_ROOT = root
	delete require.cache[require.resolve('../../../scripts/merge-library-l10n.js')]
	const { merged } = require('../../../scripts/merge-library-l10n.js')
	return merged('nl', js)
}

describe('merge-library-l10n', () => {
	const js = 'OC.L10N.register(\n    "launchpad",\n    {\n    "Mine" : "Van mij"\n},\n"nplurals=2; plural=(n != 1);"\n);\n'

	it('adds the library block and keeps the app entries byte for byte', () => {
		const out = mergeInFixture(js, { Mine: 'Van mij' })
		expect(out).toContain('    "Mine" : "Van mij",\n')
		expect(out).toContain(`"${LIBRARY_MARKER}" : "1"`)
		const key = Object.keys(libraryEntries('nl')).find((k) => k !== LIBRARY_MARKER)
		expect(out).toContain(JSON.stringify(key))
	})

	it('is idempotent', () => {
		const once = mergeInFixture(js, { Mine: 'Van mij' })
		expect(mergeInFixture(once, { Mine: 'Van mij' })).toBe(once)
	})

	it('lets the app win on a shared key', () => {
		const key = Object.keys(libraryEntries('nl')).find((k) => k !== LIBRARY_MARKER && !k.startsWith('_'))
		const own = `OC.L10N.register(\n    "launchpad",\n    {\n    ${JSON.stringify(key)} : "app"\n},\n"nplurals=2; plural=(n != 1);"\n);\n`
		const out = mergeInFixture(own, { [key]: 'app' })
		expect(out.split(JSON.stringify(key)).length - 1).toBe(1)
		expect(out).toContain(': "app"')
	})
})
