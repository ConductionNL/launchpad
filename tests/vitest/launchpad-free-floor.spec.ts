/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Workspace floor blocks launchpad's own bundles on the floor page only.
 *
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-first-paint-is-measured-against-the-speed-rule-req-fps-007
 */

import { describe, expect, it } from 'vitest'
import { blockedFor, FLOOR_MARKER, LAUNCHPAD_ASSETS } from '../e2e/support/launchpadFreeFloor.ts'
import budget from '../performance/budget.json'

describe('launchpad-free Workspace floor', () => {
	it('blocks launchpad scripts, styles and translations on the floor page', () => {
		expect(blockedFor('/index.php/apps/launchpad/?' + FLOOR_MARKER)).toEqual(LAUNCHPAD_ASSETS)
	})

	it('blocks nothing on the Workspace page itself or any other page', () => {
		expect(blockedFor('/index.php/apps/launchpad/')).toEqual([])
		expect(blockedFor('/index.php/settings/admin/sharing')).toEqual([])
	})

	it('is the floor budget.json names for the Workspace page', () => {
		const workspace = budget.pages.find((page) => page.name === 'Workspace')
		expect(workspace?.floor).toBe(workspace?.path + '?' + FLOOR_MARKER)
	})
})
