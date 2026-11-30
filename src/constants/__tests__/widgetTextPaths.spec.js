/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-WTL-008: LaunchPad's own widget types declare the same translatable
 * paths in the frontend registry as in `lib/widget-text-paths.json`, which the
 * server reads to resolve, fold, count and guard the widget texts per
 * language. The nextcloud-vue types are declared in that library and checked
 * by its own registry test; this suite runs against a stub of it.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-launchpads-own-widgets-declare-their-translatable-fields-req-wtl-008
 */

import { getTranslatablePaths } from '@conduction/nextcloud-vue'
import { beforeEach, describe, expect, it } from 'vitest'
import textPaths from '../../../lib/widget-text-paths.json'

beforeEach(() => {
	globalThis.t = (_app, key) => key
})

describe('widget text paths (REQ-WTL-008)', () => {
	it('every type declares the paths the server knows', async () => {
		await import('../widgetRegistry.js')
		const own = ['tabs', 'livetile', 'search', 'section-heading', 'iframe', 'attention', 'pie-chart', 'graph']
		const drift = Object.entries(textPaths.paths)
			.filter(([type]) => own.includes(type))
			.map(([type, paths]) => [type, getTranslatablePaths(type).filter((path) => path !== 'customTitle'), paths])
			.filter(([, client, server]) => JSON.stringify([...client].sort()) !== JSON.stringify([...server].sort()))
		expect(drift).toEqual([])
	})
})
