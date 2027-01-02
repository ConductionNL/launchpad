/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The translation-domain lint guard, run against a throwaway tree: a mismatched
 * domain fails with the file and line, the shipped domain passes.
 *
 * @spec openspec/specs/i18n-translation-domain/spec.md#scenario-lint-guard-catches-a-mismatched-domain-literal
 */

import { spawnSync } from 'node:child_process'
import { copyFileSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'

const SCRIPT = resolve(__dirname, '../../scripts/lint-translation-domain.js')

let tree = ''

/**
 * Write a file under the throwaway tree's src/ folder.
 *
 * @param name Path below src/.
 * @param body The file content.
 */
function writeSource(name: string, body: string): void {
	const file = join(tree, 'src', name)
	mkdirSync(join(file, '..'), { recursive: true })
	writeFileSync(file, body)
}

/** Run the guard copied into the throwaway tree, so it scans that tree's src/. */
function runGuard() {
	return spawnSync(
		process.execPath,
		[join(tree, 'scripts', 'lint-translation-domain.js')],
		{ encoding: 'utf8' },
	)
}

beforeEach(() => {
	tree = mkdtempSync(join(tmpdir(), 'lint-domain-'))
	mkdirSync(join(tree, 'scripts'), { recursive: true })
	copyFileSync(SCRIPT, join(tree, 'scripts', 'lint-translation-domain.js'))
})

afterEach(() => {
	rmSync(tree, { recursive: true, force: true })
})

describe('lint-translation-domain', () => {
	it('fails with the file and line of a call under another domain', () => {
		writeSource(
			'views/Page.js',
			"const a = t('launchpad', 'Fine')\nconst b = t('mydash', 'New string')\n",
		)

		const result = runGuard()

		expect(result.status).toBe(1)
		expect(result.stderr).toContain('src/views/Page.js:2')
		expect(result.stderr).toContain("t/n('mydash'")
		expect(result.stderr).not.toContain('Page.js:1')
	})

	it('catches double-quoted and plural calls too', () => {
		writeSource('a.js', 'const x = n("mydash", "one", "many", 2)\n')

		const result = runGuard()

		expect(result.status).toBe(1)
		expect(result.stderr).toContain('src/a.js:1')
	})

	it('passes when every call uses the shipped domain', () => {
		writeSource('a.js', "t('launchpad', 'One')\nn('launchpad', 'a', 'b', 3)\n")

		const result = runGuard()

		expect(result.status).toBe(0)
		expect(result.stdout).toContain('OK')
	})

	it('leaves single-argument snippets, variable domains and test folders alone', () => {
		writeSource(
			'a.js',
			"// t('Save')\nt(app, 'Dynamic')\nsomething.t('mydash', 'Method call')\n",
		)
		writeSource('__tests__/a.spec.js', "t('mydash', 'In a test')\n")

		const result = runGuard()

		expect(result.status).toBe(0)
	})
})
