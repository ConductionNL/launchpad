/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Add widget offers one widget for Markdown, Text; a Markdown widget placed
 * before still renders until the repair step turns it into Text (#3777).
 *
 * @spec openspec/specs/widgets/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	getWidgetTypeEntry,
	listWidgetTypes,
	RETIRED_TYPES,
} from '../widgetRegistry.js'

describe('the Markdown widget is retired (#3777)', () => {
	it('is not offered in Add widget, while Text is', () => {
		expect(RETIRED_TYPES).toContain('markdown')
		expect(listWidgetTypes()).not.toContain('markdown')
		expect(listWidgetTypes()).toContain('text')
	})

	it('still renders where it was placed', () => {
		expect(getWidgetTypeEntry('markdown')).not.toBeNull()
	})
})
