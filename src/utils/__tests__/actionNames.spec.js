/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { actionName, actionNames } from '../actionNames.js'

const seed = JSON.parse(
	readFileSync(resolve(__dirname, '../../../lib/actions.seed.json'), 'utf8'),
)

describe('actionNames (#3467)', () => {
	it('names every action the seed declares', () => {
		const names = actionNames()
		const missing = Object.keys(seed.actions).filter((id) => !names[id])
		expect(missing).toEqual([])
	})

	it('names no action the seed does not declare', () => {
		const stale = Object.keys(actionNames()).filter(
			(id) => !(id in seed.actions),
		)
		expect(stale).toEqual([])
	})

	it('falls back to the id for an unknown action', () => {
		expect(actionName('future.thing')).toBe('future.thing')
		expect(actionName('dashboard.create')).toBe('Create dashboard')
	})
})
