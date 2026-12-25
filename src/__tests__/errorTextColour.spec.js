/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3857: since Nextcloud 34 `--color-error` is the pale error BACKGROUND
 * (#FFE7E7 light, #552121 dark); text painted in it reads at 1.2-1.4:1, as
 * the right-click menu's Remove did. Text uses `--color-error-text`.
 *
 * @spec openspec/specs/widgets/spec.md
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const SRC = path.resolve(__dirname, '..')

/**
 * Every .vue and .css file under a folder.
 *
 * @param {string} dir The folder.
 * @return {string[]} File paths.
 */
function sources(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			return entry.name === '__tests__' ? [] : sources(full)
		}
		return /\.(vue|css|scss)$/.test(entry.name) ? [full] : []
	})
}

describe('error colour as text', () => {
	it('no text colour is the error background colour', () => {
		const offenders = []
		for (const file of sources(SRC)) {
			fs.readFileSync(file, 'utf8')
				.split('\n')
				.forEach((line, i) => {
					if (/^\s*color:\s*var\(--color-error\s*[,)]/.test(line)) {
						offenders.push(`${path.relative(SRC, file)}:${i + 1}`)
					}
				})
		}
		expect(offenders).toEqual([])
	})
})
