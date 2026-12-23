/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The build puts splitpanes' subject-less drag rule on `html`, so no element
 * but the root is a `:has()` subject (scripts/webpack/scope-splitpanes-drag.cjs).
 */

import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { describe, expect, it, vi } from 'vitest'

const require = createRequire(import.meta.url)
const loader = require('../../../scripts/webpack/scope-splitpanes-drag.cjs')

describe('scope-splitpanes-drag loader', () => {
	it('scopes the drag rule of the installed splitpanes stylesheet to html', () => {
		const source = readFileSync(
			require.resolve('splitpanes/dist/splitpanes.css'),
			'utf8',
		)
		expect(source).toMatch(/(^|[}\s,]):has\(\.splitpanes--dragging\)/)
		const scoped = loader.scopeSplitpanesDrag(source)
		expect(scoped).toContain('html:has(.splitpanes--dragging){')
		expect(scoped).not.toMatch(/(^|[}\s,]):has\(\.splitpanes--dragging\)/)
		expect(scoped.replace('html:has(', ':has(')).toBe(source)
	})

	it('leaves a rule with a subject alone', () => {
		const css = '.a:has(.splitpanes--dragging){color:red}'
		expect(loader.scopeSplitpanesDrag(css)).toBe(css)
	})

	it('warns when the stylesheet no longer carries the rule', () => {
		const emitWarning = vi.fn()
		expect(loader.call({ emitWarning }, '.x{}')).toBe('.x{}')
		expect(emitWarning).toHaveBeenCalledOnce()
	})
})
