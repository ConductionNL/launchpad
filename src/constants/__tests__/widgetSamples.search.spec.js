/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { describe, expect, it } from 'vitest'
import { SAMPLE_CONTENT } from '../widgetSamples.js'

// @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-005
describe('the Search widget sample (#3773)', () => {
	it('sets no placeholder, so the preview shows the widget’s own text', () => {
		expect(SAMPLE_CONTENT.search.placeholder).toBe('')
	})

	it('promises nothing the widget does not search', () => {
		expect(JSON.stringify(SAMPLE_CONTENT.search)).not.toMatch(/files|people/i)
	})
})
