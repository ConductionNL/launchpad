/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board LpDashboardSettings: Details offers a compact row of common icons
 * with Custom image for the rest, and a Link line under Web address name.
 */

import { mdiCalendarToday } from '@mdi/js'
import { describe, expect, it } from 'vitest'
import DashboardConfigModal from '../DashboardConfigModal.vue'
import { appBase } from '../../utils/bootPath.js'

const { computed } = DashboardConfigModal

describe('DashboardConfigModal icon row', () => {
	it('offers seven preset icons as SVG paths, calendar first', () => {
		const presets = computed.iconPresets.call({})
		expect(presets).toHaveLength(7)
		expect(presets[0].path).toBe(mdiCalendarToday)
		presets.forEach((p) => expect(p.path).toMatch(/^M/))
	})

	it('marks an icon outside the presets as custom', () => {
		const iconPresets = computed.iconPresets.call({})
		expect(
			computed.iconIsCustom.call({
				form: { icon: mdiCalendarToday },
				iconPresets,
			}),
		).toBe(false)
		expect(
			computed.iconIsCustom.call({
				form: { icon: '/apps/launchpad/resource/x.png' },
				iconPresets,
			}),
		).toBe(true)
	})
})

describe('DashboardConfigModal link line', () => {
	it('is empty while the path is unknown or when creating', () => {
		expect(
			computed.dashboardLink.call({
				isCreate: false,
				dashboardPath: '',
				form: { slug: 'a' },
			}),
		).toBe('')
		expect(
			computed.dashboardLink.call({
				isCreate: true,
				dashboardPath: '/a',
				form: { slug: 'a' },
			}),
		).toBe('')
	})

	it('follows the web address name being typed in the last segment', () => {
		const link = computed.dashboardLink.call({
			isCreate: false,
			dashboardPath: '/project/havenpark',
			form: { slug: 'havenpark-planning' },
		})
		expect(link).toBe(
			window.location.origin + appBase() + '/project/havenpark-planning',
		)
	})

	it('keeps the saved path when the name is cleared', () => {
		const link = computed.dashboardLink.call({
			isCreate: false,
			dashboardPath: '/havenpark',
			form: { slug: '  ' },
		})
		expect(link).toBe(window.location.origin + appBase() + '/havenpark')
	})

	it('prints the link without its scheme', () => {
		expect(
			computed.dashboardLinkLabel.call({
				dashboardLink: 'https://werkplek.example/apps/launchpad/x',
			}),
		).toBe('werkplek.example/apps/launchpad/x')
	})
})
