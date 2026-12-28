/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The default-dashboard pill on a More menu row: its tooltip, its
 * aria-label and that its colours come from theme variables only.
 */

import { mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import LaunchpadMoreMenuItem from '../LaunchpadMoreMenuItem.vue'

const PILL = '[data-testid="launchpad-more-menu-default-pill"]'

function item(extra = {}) {
	return {
		id: 'dashboard-a',
		label: 'Dashboard A',
		...extra,
	}
}

describe('LaunchpadMoreMenuItem default pill', () => {
	it('renders the pill with its tooltip and aria-label when the item has one', () => {
		const wrapper = mount(LaunchpadMoreMenuItem, {
			propsData: {
				item: item({
					pill: {
						label: 'Default',
						title: 'Opens automatically',
						ariaLabel: 'Default dashboard',
					},
				}),
			},
		})
		const pill = wrapper.find(PILL)
		expect(pill.exists()).toBe(true)
		expect(pill.text()).toBe('Default')
		expect(pill.attributes('title')).toBe('Opens automatically')
		expect(pill.attributes('aria-label')).toBe('Default dashboard')
	})

	it('renders no pill on a row that is not the effective default', () => {
		const wrapper = mount(LaunchpadMoreMenuItem, {
			propsData: { item: item() },
		})
		expect(wrapper.find(PILL).exists()).toBe(false)
	})

	it('draws the pill from Nextcloud theme variables, never a bare colour', () => {
		const source = readFileSync(
			resolve(
				process.cwd(),
				'src/components/Workspace/LaunchpadMoreMenuItem.vue',
			),
			'utf8',
		)
		const block = source.match(/\.lp-more-menu__pill\s*{([^}]*)}/s)[1]
		const colours = block
			.split('\n')
			.filter((line) => /^\s*(color|background|border)\b/.test(line))
			.join('\n')
		expect(colours).toContain('var(--color-primary-element')
		expect(colours).toContain('var(--color-main-background')
		// Every hex value sits inside a var() fallback, not on its own.
		const bare = colours.replace(/var\([^)]*\)/g, '')
		expect(bare).not.toMatch(/#[0-9a-fA-F]{3,8}/)
	})
})
