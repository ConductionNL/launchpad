/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * content.cellEndTrim is written on the title's grid item as
 * --lp-cell-end-trim, where a theme drawing a ground under the title reads it.
 *
 * @spec openspec/changes/archive/2026-12-04-title-cell-end-trim/specs/dashboard-title-widget/spec.md
 */

import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { computed, nextTick } from 'vue'
import TitleWidget from '../TitleWidget.vue'

vi.mock('../../../../services/tileCount.js', () => ({ resolveTileCount: vi.fn() }))

vi.mock('@nextcloud/auth', async (importOriginal) => ({
	...(await importOriginal()),
	getCurrentUser: () => ({ uid: 'pieter', displayName: 'Pieter Jansen' }),
}))

let item = null

function mountInItem(content) {
	item = document.createElement('div')
	item.className = 'grid-stack-item'
	const host = document.createElement('div')
	item.appendChild(host)
	document.body.appendChild(item)
	return mount(TitleWidget, {
		attachTo: host,
		props: {
			content,
			placement: { widgetId: 'title', gridHeight: 4 },
			now: new Date(2026, 10, 24, 9, 10),
		},
		global: {
			provide: {
				dashboardTitleContext: computed(() => ({
					dashboard: { name: 'Vandaag' },
					source: 'group',
					isDefault: true,
					permissionLevel: 'full',
				})),
			},
		},
	})
}

afterEach(() => {
	item?.remove()
	item = null
})

describe('TitleWidget cell end trim', () => {
	it('writes the trim on the grid item', () => {
		mountInItem({ cellEndTrim: 19.4 })
		expect(item.style.getPropertyValue('--lp-cell-end-trim')).toBe('19.4px')
	})

	it('writes nothing when left out or out of range', () => {
		mountInItem({})
		expect(item.style.getPropertyValue('--lp-cell-end-trim')).toBe('')
		item.remove()
		mountInItem({ cellEndTrim: 80 })
		expect(item.style.getPropertyValue('--lp-cell-end-trim')).toBe('')
		item.remove()
		mountInItem({ cellEndTrim: 'x' })
		expect(item.style.getPropertyValue('--lp-cell-end-trim')).toBe('')
	})

	it('follows a change and clears it on unmount', async () => {
		const wrapper = mountInItem({ cellEndTrim: 10 })
		await wrapper.setProps({ content: { cellEndTrim: 12 } })
		await nextTick()
		expect(item.style.getPropertyValue('--lp-cell-end-trim')).toBe('12px')
		await wrapper.setProps({ content: {} })
		await nextTick()
		expect(item.style.getPropertyValue('--lp-cell-end-trim')).toBe('')
		await wrapper.setProps({ content: { cellEndTrim: 8 } })
		wrapper.unmount()
		expect(item.style.getPropertyValue('--lp-cell-end-trim')).toBe('')
	})
})
