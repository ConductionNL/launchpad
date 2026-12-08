/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Add widget runs on the shared nextcloud-vue picker parts
 * (adopt-shared-widget-gallery REQ-WDG-071): launchpad's own picker window,
 * drop outline, miniature and placement helpers are gone, and no source imports them.
 *
 * @spec openspec/changes/adopt-shared-widget-gallery/specs/widgets/spec.md
 */

import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

const SRC = join(__dirname, '../..')

const GONE = [
	'modals/WidgetPickerModal.vue',
	'modals/widgetPickerIcons.js',
	'components/Workspace/DropOutline.vue',
	'utils/addAtChoices.js',
	'utils/dropSpot.js',
	'components/WidgetMiniature.vue',
]

/**
 * Every .vue and .js file under a folder, tests left out.
 *
 * @param {string} dir The folder.
 * @return {string[]}
 */
function sources(dir) {
	return readdirSync(dir).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) {
			return name === '__tests__' ? [] : sources(path)
		}
		return /\.(vue|js)$/.test(name) ? [path] : []
	})
}

describe('the replaced picker parts', () => {
	it.each(GONE)('%s is deleted', (file) => {
		expect(existsSync(join(SRC, file))).toBe(false)
	})

	it('no source imports them', () => {
		const pattern = /(WidgetPickerModal|widgetPickerIcons|Workspace\/DropOutline|addAtChoices|dropSpot|components\/WidgetMiniature)(\.vue|\.js)?['"]/
		const importers = sources(SRC).filter((file) => pattern.test(readFileSync(file, 'utf8')))
		expect(importers).toEqual([])
	})
})
