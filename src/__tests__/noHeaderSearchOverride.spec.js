/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LaunchPad leaves the top bar's search field to Nextcloud: the entry point
 * mounts nothing in the header and no LaunchPad stylesheet targets core's
 * search parts.
 *
 * @spec openspec/changes/archive/2026-11-29-header-search-is-core/specs/nc-unified-search-integration/spec.md#requirement-req-srch-014-launchpad-leaves-the-top-bars-search-field-to-nextcloud
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const SRC = path.resolve(__dirname, '..')
const CORE_SEARCH_PARTS = /\.unified-search-(input__button|menu)\b/

/**
 * Every file under a directory, tests excluded.
 *
 * @param {string} dir The directory to walk.
 * @return {string[]} Absolute file paths.
 */
function walk(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			return entry.name === '__tests__' ? [] : walk(full)
		}
		return [full]
	})
}

/**
 * The style blocks of a single-file component.
 *
 * @param {string} source The component's source.
 * @return {string} Its style blocks, joined.
 */
function styleBlocks(source) {
	return [...source.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)]
		.map((m) => m[1])
		.join('\n')
}

describe('no header search override (REQ-SRCH-014)', () => {
	it('the entry point mounts no header search', () => {
		const main = fs.readFileSync(path.join(SRC, 'main.js'), 'utf8')
		expect(main).not.toMatch(/headerSearch/i)
		expect(fs.existsSync(path.join(SRC, 'utils/headerSearchMount.js'))).toBe(
			false,
		)
		expect(fs.existsSync(path.join(SRC, 'utils/headerSearchField.js'))).toBe(
			false,
		)
	})

	it("no component style matches core's search parts", () => {
		const offenders = walk(SRC)
			.filter((file) => file.endsWith('.vue'))
			.filter((file) =>
				CORE_SEARCH_PARTS.test(styleBlocks(fs.readFileSync(file, 'utf8'))),
			)
		expect(offenders).toEqual([])
	})

	it("no stylesheet matches core's search parts", () => {
		const dir = path.join(SRC, 'styles')
		const sheets = fs.existsSync(dir)
			? walk(dir).filter((file) => file.endsWith('.css'))
			: []
		const offenders = sheets.filter((file) =>
			CORE_SEARCH_PARTS.test(fs.readFileSync(file, 'utf8')),
		)
		expect(offenders).toEqual([])
	})
})
