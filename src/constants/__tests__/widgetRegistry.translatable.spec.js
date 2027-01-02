/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The widget registry completeness test also lists every translatable path:
 * each registered type declares `translatable` (an empty array when it has
 * only the title), and a type that declares paths has a form that edits them
 * through the shared translatable field.
 *
 * @spec openspec/specs/widget-texts-per-language/spec.md#requirement-launchpads-own-widgets-declare-their-translatable-fields-req-wtl-008
 */

import { getTranslatablePaths } from '@conduction/nextcloud-vue'
import { beforeEach, describe, expect, it } from 'vitest'

beforeEach(() => {
	globalThis.t = (_app, key) => key
})

describe('widget registry translatable paths', () => {
	it('lists a translatable array for every registered type', async () => {
		const { widgetRegistry } = await import('../widgetRegistry.js')
		const missing = Object.keys(widgetRegistry).filter(
			(type) => !Array.isArray(getTranslatablePaths(type)),
		)
		expect(missing).toEqual([])
	})

	it('gives every type that declares a path a form', async () => {
		const { widgetRegistry } = await import('../widgetRegistry.js')
		const formless = Object.keys(widgetRegistry).filter(
			(type) =>
				getTranslatablePaths(type).some((path) => path !== 'customTitle')
				&& !widgetRegistry[type].form,
		)
		expect(formless).toEqual([])
	})
})
