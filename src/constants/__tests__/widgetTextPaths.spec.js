/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-WTL-008: the frontend registry declares the same translatable paths per
 * widget type as `lib/widget-text-paths.json`, which the server reads to
 * resolve, fold, count and guard the widget texts per language.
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
		const drift = Object.entries(textPaths.paths)
			.map(([type, paths]) => [type, getTranslatablePaths(type).filter((path) => path !== 'customTitle'), paths])
			.filter(([, client, server]) => JSON.stringify([...client].sort()) !== JSON.stringify([...server].sort()))
		expect(drift).toEqual([])
	})
})
