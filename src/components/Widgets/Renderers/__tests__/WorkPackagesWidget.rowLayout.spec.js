/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-WP-007 rendered through nextcloud-vue's real CnStatusList: a placement
 * with badgePosition "below" and dueFormat "relative" draws each status pill
 * on the line under its title and a due date of today as "today".
 *
 * @spec openspec/specs/work-packages-widget/spec.md#requirement-a-placement-chooses-the-row-layout-and-due-date-wording-req-wp-007
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	translate: (_app, text) => text,
	translatePlural: (_app, one, more, count) =>
		(count === 1 ? one : more).replace('%n', String(count)),
}))

const loadWorkPackages = vi.fn()
vi.mock('../../../../services/workPackages.js', () => ({
	loadWorkPackages: (...args) => loadWorkPackages(...args),
}))

// The package entry is a stub under vitest (vitest.config.js); the scenario is about what the real list draws.
import CnStatusList from '@conduction/nextcloud-vue/src/components/CnStatusList/CnStatusList.vue'
import WorkPackagesWidget from '../WorkPackagesWidget.vue'

/**
 * Mount the widget over the real CnStatusList.
 *
 * @param {object} content The placement content.
 * @return {Promise<import('@vue/test-utils').VueWrapper>}
 */
async function mountWidget(content) {
	const wrapper = mount(WorkPackagesWidget, {
		props: { content, placement: {} },
		global: { stubs: { CnStatusList } },
	})
	await flushPromises()
	return wrapper
}

/**
 * Today as the list reads it, `YYYY-MM-DD` in local time.
 *
 * @return {string}
 */
function isoToday() {
	const now = new Date()
	const pad = (n) => String(n).padStart(2, '0')
	return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`
}

beforeEach(() => {
	loadWorkPackages.mockReset().mockResolvedValue({
		state: 'ok',
		workPackages: [
			{
				id: 12,
				subject: 'Welstandsadvies verwerken',
				status: 'In uitvoering',
				project: 'Havenpark',
				assignee: 'Pieter Jansen',
				dueDate: isoToday(),
				url: 'https://op/work_packages/12',
			},
		],
		connectUrl: '',
	})
})

describe('WorkPackagesWidget row layout (REQ-WP-007)', () => {
	it('puts each status pill under its title and writes a due date of today as "today"', async () => {
		const wrapper = await mountWidget({
			badgePosition: 'below',
			dueFormat: 'relative',
		})

		const row = wrapper.find('.cn-status-list__item')
		expect(row.exists()).toBe(true)
		const lines = row.findAll('.cn-status-list__line')
		expect(lines).toHaveLength(2)
		expect(lines[0].find('.cn-status-list__title').text()).toBe(
			'Welstandsadvies verwerken',
		)
		expect(lines[0].find('.cn-status-list__badge').exists()).toBe(false)
		expect(lines[1].find('.cn-status-list__badge').text()).toContain(
			'In uitvoering',
		)
		expect(lines[0].find('.cn-status-list__due').text().toLowerCase()).toBe(
			'today',
		)
	})

	it('keeps the pill at the end of a one-block row and the due date as a label without the options', async () => {
		const wrapper = await mountWidget({})

		const row = wrapper.find('.cn-status-list__item')
		expect(row.findAll('.cn-status-list__line')).toHaveLength(0)
		expect(row.find('.cn-status-list__main').exists()).toBe(true)
		expect(row.find('.cn-status-list__due').text().toLowerCase()).not.toBe(
			'today',
		)
	})
})
