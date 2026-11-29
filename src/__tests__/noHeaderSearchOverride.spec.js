/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LaunchPad leaves the top bar's search field to Nextcloud
 * (nc-unified-search-integration REQ-SRCH-014, scenario "A dashboard page
 * carries no header code").
 *
 * The entry point mounts no header search, and no LaunchPad stylesheet rule
 * (a `.vue` style block or a file under src/styles) names core's search parts,
 * so the field looks and works on LaunchPad as on every other page.
 *
 * @spec openspec/changes/header-search-is-core/specs/nc-unified-search-integration/spec.md#requirement-req-srch-014-launchpad-leaves-the-top-bars-search-field-to-nextcloud
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const SRC = path.resolve(__dirname, '..')
const CORE_SEARCH_PARTS = ['.unified-search-input__button', '.unified-search-menu']

/**
 * Every file under a directory, recursively, that passes a filter.
 *
 * @param {string} dir the directory to walk.
 * @param {(file: string) => boolean} keep the filter on the file path.
 * @return {string[]} the absolute paths.
 */
function walk(dir, keep) {
	const out = []
	for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			if (entry.name !== 'node_modules') {
				out.push(...walk(full, keep))
			}
		} else if (keep(full)) {
			out.push(full)
		}
	}
	return out
}

/**
 * The stylesheet text of a file: the `<style>` blocks of a `.vue` file, or a
 * whole `.css` file.
 *
 * @param {string} file the absolute path.
 * @return {string} the CSS it ships.
 */
function stylesOf(file) {
	const text = fs.readFileSync(file, 'utf8')
	if (!file.endsWith('.vue')) {
		return text
	}
	return [...text.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)].map((m) => m[1]).join('\n')
}

describe('LaunchPad leaves the top bar search field to Nextcloud (REQ-SRCH-014)', () => {
	it('the entry point mounts no header search', () => {
		const main = fs.readFileSync(path.join(SRC, 'main.js'), 'utf8')
		expect(main).not.toMatch(/mountHeaderSearch/)
		expect(main).not.toMatch(/headerSearch(Mount|Field)/)
	})

	it('the header-search modules are gone', () => {
		for (const file of [
			'utils/headerSearchMount.js',
			'utils/headerSearchField.js',
			'components/HeaderSearchDropdown.vue',
			'services/headerSearch.js',
		]) {
			expect(fs.existsSync(path.join(SRC, file)), file).toBe(false)
		}
	})

	it('no .vue style block names core\'s search parts', () => {
		const files = walk(SRC, (f) => f.endsWith('.vue'))
		expect(files.length).toBeGreaterThan(0)
		const offenders = files.filter((f) => CORE_SEARCH_PARTS.some((part) => stylesOf(f).includes(part)))
		expect(offenders.map((f) => path.relative(SRC, f))).toEqual([])
	})

	it('no stylesheet under src/styles names core\'s search parts', () => {
		const files = walk(path.join(SRC, 'styles'), (f) => f.endsWith('.css'))
		const offenders = files.filter((f) => CORE_SEARCH_PARTS.some((part) => stylesOf(f).includes(part)))
		expect(offenders.map((f) => path.relative(SRC, f))).toEqual([])
	})

	it('no LaunchPad source adds the header-search host or field classes', () => {
		const files = walk(SRC, (f) => /\.(js|ts|vue)$/.test(f) && !f.includes('__tests__'))
		const offenders = files.filter((f) => /lp-header-search-(host|field)/.test(fs.readFileSync(f, 'utf8')))
		expect(offenders.map((f) => path.relative(SRC, f))).toEqual([])
	})
})
