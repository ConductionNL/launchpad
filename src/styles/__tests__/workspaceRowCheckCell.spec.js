/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The row check of a list widget (Mijn taken) must not draw a stray "…" beside
 * its box. Launchpad clips list cells with an ellipsis; the check cell is
 * exempt, and its padding reset must outrank every board-look cell padding
 * rule nextcloud-vue ships, or the 44px button is squeezed and the ellipsis
 * comes back (cloud Vandaag, 1.2.0-beta.15).
 */

import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { dirname, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const stripComments = (text) => text.replace(/\/\*[\s\S]*?\*\//g, '')

const workspace = stripComments(
	readFileSync(resolve(__dirname, '../workspace.css'), 'utf8'),
)

const require = createRequire(import.meta.url)
const libraryCss = stripComments(
	readFileSync(
		resolve(
			dirname(require.resolve('@conduction/nextcloud-vue/package.json')),
			'dist/nextcloud-vue.css',
		),
		'utf8',
	),
)

/**
 * The [ids, classes, elements] specificity of one simple selector list entry.
 * Handles the forms these stylesheets use: classes, ids, attributes, pseudo
 * classes and :not()/:is()/:has() (counted by their argument).
 *
 * @param {string} selector One complex selector.
 * @return {number[]}
 */
function specificity(selector) {
	let rest = selector
	const spec = [0, 0, 0]
	// :not(x) / :is(x) / :has(x) count as their (single) argument.
	rest = rest.replace(/:(?:not|is|has)\(([^()]*)\)/g, (match, inner) => {
		const innerSpec = specificity(inner)
		spec[0] += innerSpec[0]
		spec[1] += innerSpec[1]
		spec[2] += innerSpec[2]
		return ' '
	})
	rest = rest.replace(/::[\w-]+/g, () => {
		spec[2]++
		return ' '
	})
	rest = rest.replace(/#[\w-]+/g, () => {
		spec[0]++
		return ' '
	})
	rest = rest.replace(/(\.[\w-]+|\[[^\]]*\]|:[\w-]+)/g, () => {
		spec[1]++
		return ' '
	})
	rest.replace(/(^|[\s>+~])([a-zA-Z][\w-]*)/g, () => {
		spec[2]++
		return ''
	})
	return spec
}

function outranks(a, b) {
	for (let i = 0; i < 3; i++) {
		if (a[i] !== b[i]) {
			return a[i] > b[i]
		}
	}
	return true
}

describe('workspace.css and the row check cell', () => {
	const rule = workspace
		.match(/[^{}]*\{[^}]*\}/g)
		?.find(
			(block) =>
				block.includes('td.cn-table-col--check')
				&& block.includes('.cn-object-list-widget'),
		)

	it('exempts the check cell from the ellipsis and its padding', () => {
		expect(rule).toBeDefined()
		expect(rule).toMatch(/text-overflow:\s*clip/)
		expect(rule).toMatch(/padding:\s*0\s*;/)
	})

	it('outranks every cell padding rule of the library', () => {
		const ours = rule
			.slice(0, rule.indexOf('{'))
			.split(',')
			.map((s) => s.replace(/\s+/g, ' ').trim())
			.find((s) => s.includes('td.cn-table-col--check'))
		const ourSpec = specificity(ours)
		const padders = (libraryCss.match(/[^{}]*\{[^}]*\}/g) || [])
			.filter((block) =>
				/padding(-inline|-block)?\s*:/.test(block.slice(block.indexOf('{'))),
			)
			.flatMap((block) => block.slice(0, block.indexOf('{')).split(','))
			.map((s) => s.trim())
			// Cell rules a dashboard row-check cell can match: a bare `td`,
			// not one narrowed to another column, to the stacked/narrow
			// layouts or to a detail page (no dashboard widget is on one).
			.filter((s) => !s.includes('.cn-detail-page'))
			.filter(
				(s) =>
					/\.cn-data-table td$/.test(s)
					|| /\.cn-data-table td\.cn-table-col--check$/.test(s),
			)
		expect(padders.length).toBeGreaterThan(0)
		for (const selector of padders) {
			expect(
				outranks(ourSpec, specificity(selector)),
				`${ours} must outrank ${selector}`,
			).toBe(true)
		}
	})
})
