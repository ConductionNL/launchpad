/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3840: an app's dashboard icon in the empty state is a dark glyph; in dark
 * theme it is inverted with Nextcloud's --background-invert-if-dark, as
 * Nextcloud does for these icons, so it stays visible on the dark card.
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

const sfc = readFileSync(join(__dirname, '..', 'WidgetRenderer.vue'), 'utf8')

describe('WidgetRenderer empty-state icon in dark theme (#3840)', () => {
	it('inverts the app icon with --background-invert-if-dark', () => {
		const rule = sfc.match(/\.widget-renderer__empty-icon\s*\{([^}]*)\}/)
		expect(rule).not.toBeNull()
		expect(rule[1]).toMatch(/filter:\s*var\(--background-invert-if-dark\)/)
	})
})
