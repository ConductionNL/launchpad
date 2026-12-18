/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Actions → Documentation on a widget opens a page that exists, at the
 * widget's own section when there is one (#3732).
 *
 * @spec openspec/specs/widgets/spec.md
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import {
	DOCUMENTED_WIDGET_TYPES,
	WIDGET_DOCS_URL,
	widgetDocsAnchor,
} from '../widgetDocs.js'

const root = join(__dirname, '../../..')

describe('widget documentation link (#3732)', () => {
	it('points at the widget page the docs site builds from docs/features/widgets.md', () => {
		expect(WIDGET_DOCS_URL).toBe(
			'https://launchpad.conduction.nl/docs/features/widgets',
		)
		const page = readFileSync(join(root, 'docs/features/widgets.md'), 'utf8')
		expect(page.startsWith('---\nslug:')).toBe(false)
		const config = readFileSync(join(root, 'docs/docusaurus.config.js'), 'utf8')
		expect(config).toContain("url: 'https://launchpad.conduction.nl'")
		expect(config).not.toContain('routeBasePath')
	})

	it('anchors exactly the types the page has a section for', () => {
		const page = readFileSync(join(root, 'docs/features/widgets.md'), 'utf8')
		const sections = [...page.matchAll(/^## ([a-z][a-z0-9-]*)$/gm)].map(
			(m) => m[1],
		)
		expect([...DOCUMENTED_WIDGET_TYPES].sort()).toEqual([...sections].sort())
		expect(widgetDocsAnchor('chart')).toBe('chart')
		expect(widgetDocsAnchor('notepad')).toBe('')
		expect(widgetDocsAnchor(undefined)).toBe('')
	})

	it('is handed to the card by WidgetWrapper', () => {
		const wrapper = readFileSync(
			join(root, 'src/components/WidgetWrapper.vue'),
			'utf8',
		)
		expect(wrapper).toContain(':documentationUrl="widgetDocsUrl"')
		expect(wrapper).toContain(
			':docsAnchor="widgetDocsAnchor(placement && placement.widgetId)"',
		)
	})
})
