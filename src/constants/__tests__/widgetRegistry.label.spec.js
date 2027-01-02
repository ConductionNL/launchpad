/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit test for the label widget's registry scenarios: the defaults a
 * newly added label starts from, and the label being offered as its own type.
 *
 * @spec openspec/specs/label-widget/spec.md#scenario-newly-added-label-uses-registry-defaults
 * @spec openspec/specs/label-widget/spec.md#scenario-registry-exposes-label-as-a-selectable-widget-type
 */

import { beforeEach, describe, expect, it } from 'vitest'

beforeEach(() => {
	globalThis.t = (_app, key) => key
})

describe('label widget in the registry', () => {
	it('starts a new label from the bold, centred, 16px defaults', async () => {
		const { getDefaultContent } = await import('../widgetRegistry.js')
		const content = getDefaultContent('label')

		expect(content.fontSize).toBe('16px')
		expect(content.fontWeight).toBe('bold')
		expect(content.textAlign).toBe('center')
		expect(content.text).toBe('')
		expect(content.color).toBe('')
		expect(content.backgroundColor).toBe('')
	})

	it('hands out a fresh copy of the defaults each time', async () => {
		const { getDefaultContent } = await import('../widgetRegistry.js')
		const first = getDefaultContent('label')
		first.fontSize = '99px'

		expect(getDefaultContent('label').fontSize).toBe('16px')
	})

	it('offers label as a selectable type, distinct from text', async () => {
		const { listWidgetTypes, getWidgetTypeEntry } =
			await import('../widgetRegistry.js')
		const types = listWidgetTypes()

		expect(types).toContain('label')
		expect(types).toContain('text')
		expect(getWidgetTypeEntry('label')).not.toBe(getWidgetTypeEntry('text'))
		expect(getWidgetTypeEntry('label').renderer).not.toBe(
			getWidgetTypeEntry('text').renderer,
		)
	})

	it('gives label a form of its own', async () => {
		const { getWidgetTypeEntry } = await import('../widgetRegistry.js')

		expect(getWidgetTypeEntry('label').form).toBeTruthy()
		expect(getWidgetTypeEntry('label').form).not.toBe(
			getWidgetTypeEntry('text').form,
		)
	})
})
