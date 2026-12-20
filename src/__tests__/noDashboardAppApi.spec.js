// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * Launchpad works with the Dashboard app disabled: no source file may call the
 * Dashboard app's OCS API. Widgets come from Launchpad's own `/api/widgets`
 * endpoints, which read core's widget registry.
 */

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = join(process.cwd(), 'src')

/**
 * Every non-test source file under a directory.
 *
 * @param {string} dir The directory.
 * @return {string[]} The file paths.
 */
function sources(dir) {
	return readdirSync(dir).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) {
			return name === '__tests__' ? [] : sources(path)
		}
		return /\.(js|vue|ts)$/.test(name) ? [path] : []
	})
}

describe('Dashboard app independence', () => {
	it('calls no endpoint of the Dashboard app', () => {
		const offenders = sources(ROOT).filter((file) =>
			/apps\/dashboard\/api/.test(readFileSync(file, 'utf8')),
		)
		expect(offenders).toEqual([])
	})
})
