/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The empty state of a widget from another app stays inside its card at any
 * window height, with the widget's icon or none (#3840).
 *
 * @spec openspec/specs/widgets/spec.md
 */

import { readFileSync as readRaw } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import { squash } from '../../test-helpers/squash.js'

const readFileSync = (...args) => squash(readRaw(...args))

const source = readFileSync(join(__dirname, '../WidgetRenderer.vue'), 'utf8')
const template = source.slice(
	source.indexOf('<template #empty-content>'),
	source.indexOf('</NcDashboardWidget>'),
)
const style = source.split('<style scoped>')[1]

describe('WidgetRenderer: empty state of a widget from another app (#3840)', () => {
	it('draws the icon URL, else the icon class, else no icon box', () => {
		expect(template).toContain(
			'<template v-if="widget.iconUrl || widget.iconClass" #icon>',
		)
		expect(template).toMatch(
			/<img\s+v-if="widget.iconUrl"\s+:src="widget.iconUrl"\s+alt=""/,
		)
		expect(template).toContain('<span v-else :class="widget.iconClass"')
	})

	it('replaces the 5vh top padding of NcDashboardWidget with a fixed gap', () => {
		const rule = style.match(
			/\.widget-renderer :deep\(\.dashboard-widget \.empty-content\),\s*\.widget-renderer :deep\(\.widget-renderer__empty\) \{([^}]*)\}/,
		)
		expect(rule).not.toBeNull()
		expect(rule[1]).toContain('padding-top: 8px')
		expect(rule[1]).not.toMatch(/vh/)
	})
})
