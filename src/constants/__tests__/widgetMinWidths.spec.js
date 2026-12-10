/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3436: the first paint (FirstPaintShell::minWidthOf) reads each widget
 * type's minimum width from `lib/Service/widget-min-widths.json`; the page
 * takes it from the widget registry. They must list the same types, or the
 * first paint lays a row out differently from the page.
 *
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */

import { dashboardWidgetRegistry } from '@conduction/nextcloud-vue'
import { readdirSync, readFileSync } from 'node:fs'
import { join, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import minWidths from '../../../lib/Service/widget-min-widths.json'

const LIBRARY = resolve(__dirname, '../../../node_modules/@conduction/nextcloud-vue/dist/esm/components')

/**
 * The minimum widths the installed library's own registrations declare.
 * Vitest stubs the library, so its registrations are read from its files.
 *
 * @return {Record<string, number>}
 */
function libraryMinWidths() {
	const found = {}
	for (const dir of readdirSync(LIBRARY)) {
		let source
		try {
			source = readFileSync(join(LIBRARY, dir, 'index.js'), 'utf8')
		} catch {
			continue
		}
		const types = [...source.matchAll(/registerDashboardWidget\(\s*'([\w-]+)'/g)].map((m) => m[1])
		const widths = [...source.matchAll(/^\s*minWidth:\s*(\d+)/gm)].map((m) => Number(m[1]))
		if (widths.length > 0) {
			// One registration per file is what this reads; anything else needs a closer look.
			expect(types, `${dir}/index.js`).toHaveLength(1)
			found[types[0]] = widths[0]
		}
	}
	return found
}

describe('widget minimum widths (#3436)', () => {
	it('lists every type that declares a minimum width, the library\'s and LaunchPad\'s own', async () => {
		await import('../widgetRegistry.js')
		const own = Object.fromEntries(Object.entries(dashboardWidgetRegistry)
			.filter(([, entry]) => Number.isFinite(entry?.minWidth))
			.map(([type, entry]) => [type, entry.minWidth]))
		expect(minWidths.types).toEqual({ ...libraryMinWidths(), ...own })
	})

	it('gives every other widget the grid\'s own minimum of two columns', () => {
		expect(minWidths.default).toBe(2)
	})
})
