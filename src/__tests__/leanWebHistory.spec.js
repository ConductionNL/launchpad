/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The workspace router uses nextcloud-vue's lean web history: vue-router's own
 * history reads the window scroll when the page is left, forcing a full
 * restyle of the dashboard before the next page can commit (nextcloud-vue#2453).
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

describe('the workspace router history', () => {
	const source = readFileSync(resolve(__dirname, '..', 'main.js'), 'utf8')

	it('imports createLeanWebHistory from the library', () => {
		expect(source).toMatch(
			/import\s*\{[^}]*\bcreateLeanWebHistory\b[^}]*\}\s*from\s*'@conduction\/nextcloud-vue'/,
		)
	})

	it('builds the router history with it', () => {
		expect(source).toMatch(
			/history:\s*createLeanWebHistory\(createWebHistory,\s*routerBase\(\)\)/,
		)
		expect(source).not.toMatch(/history:\s*createWebHistory\(/)
	})
})
