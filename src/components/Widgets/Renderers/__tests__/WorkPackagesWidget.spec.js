/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WorkPackagesWidget and its form: the open work packages with status and due
 * date, and what the widget says without the integration or a connected
 * account (work-packages-widget REQ-WP-001..003).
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

import WorkPackagesWidget from '../WorkPackagesWidget.vue'
import WorkPackagesWidgetForm from '../WorkPackagesWidgetForm.vue'

const CnStatusList = {
	name: 'CnStatusList',
	props: ['items', 'loading', 'error', 'emptyLabel', 'badgePosition', 'dueFormat'],
	template: '<div class="list" />',
}

const WELSTAND = {
	id: 12,
	subject: 'Welstandsadvies verwerken',
	status: 'In uitvoering',
	project: 'Havenpark',
	assignee: 'Pieter Jansen',
	dueDate: '2026-10-05',
	url: 'https://op/work_packages/12',
}

/**
 * Mount the widget.
 *
 * @param {object} content The widget content.
 * @return {Promise<object>} The wrapper.
 */
async function mountWidget(content = {}) {
	const wrapper = mount(WorkPackagesWidget, {
		props: { content, placement: {} },
		global: { stubs: { CnStatusList } },
	})
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	loadWorkPackages
		.mockReset()
		.mockResolvedValue({ state: 'ok', workPackages: [WELSTAND], connectUrl: '' })
})

describe('WorkPackagesWidget', () => {
	it("lists the person's own work packages as links with project, due date and status", async () => {
		const wrapper = await mountWidget()
		expect(loadWorkPackages).toHaveBeenCalledWith({
			scope: 'mine',
			project: '',
			limit: 4,
		})
		const list = wrapper.getComponent(CnStatusList)
		expect(list.props('items')).toEqual([
			{
				id: '12',
				title: 'Welstandsadvies verwerken',
				href: 'https://op/work_packages/12',
				external: true,
				meta: 'Havenpark',
				due: '2026-10-05',
				status: { label: 'In uitvoering', variant: 'info' },
			},
		])
		expect(list.props('emptyLabel')).toBe('You have no open work packages')
	})

	it('names the assignee on a project list', async () => {
		const wrapper = await mountWidget({
			scope: 'project',
			project: 'havenpark',
			limit: 6,
		})
		expect(loadWorkPackages).toHaveBeenCalledWith({
			scope: 'project',
			project: 'havenpark',
			limit: 6,
		})
		expect(wrapper.getComponent(CnStatusList).props('items')[0].meta).toBe(
			'Pieter Jansen',
		)
	})

	it('names the project on a project list row nobody is assigned to', async () => {
		loadWorkPackages.mockResolvedValue({
			state: 'ok',
			workPackages: [{ ...WELSTAND, assignee: '' }],
			connectUrl: '',
		})
		const wrapper = await mountWidget({ scope: 'project', project: 'havenpark' })
		expect(wrapper.getComponent(CnStatusList).props('items')[0].meta).toBe(
			'Havenpark',
		)
	})

	it('colours a status by name from content.statusVariants, info otherwise', async () => {
		loadWorkPackages.mockResolvedValue({
			state: 'ok',
			workPackages: [
				{ ...WELSTAND, id: 1, status: 'New' },
				{ ...WELSTAND, id: 2, status: 'In progress' },
				{ ...WELSTAND, id: 3, status: 'On hold' },
				{ ...WELSTAND, id: 4, status: 'Closed' },
			],
			connectUrl: '',
		})
		const wrapper = await mountWidget({
			statusVariants: {
				New: 'default',
				'On hold': 'warning',
				Closed: 'rainbow',
			},
		})
		expect(
			wrapper
				.getComponent(CnStatusList)
				.props('items')
				.map((item) => item.status.variant),
		).toEqual(['default', 'info', 'warning', 'info'])
	})

	it('keeps every status info when statusVariants is absent or not a map', async () => {
		for (const content of [
			{},
			{ statusVariants: ['default'] },
			{ statusVariants: 'default' },
		]) {
			expect(
				(await mountWidget(content))
					.getComponent(CnStatusList)
					.props('items')[0].status.variant,
			).toBe('info')
		}
	})

	it('asks the person to connect OpenProject when their account is not connected', async () => {
		loadWorkPackages.mockResolvedValue({
			state: 'not-connected',
			workPackages: [],
			connectUrl: '/index.php/settings/user/openproject',
		})
		const wrapper = await mountWidget()
		const notice = wrapper.get('[data-testid="work-packages-not-connected"]')
		expect(notice.text()).toContain('Connect your OpenProject account')
		expect(notice.get('a').attributes('href')).toBe(
			'/index.php/settings/user/openproject',
		)
	})

	it('says the integration is needed without it, and shows an error when reading fails', async () => {
		loadWorkPackages.mockResolvedValue({
			state: 'not-installed',
			workPackages: [],
			connectUrl: '',
		})
		expect(
			(await mountWidget())
				.find('[data-testid="work-packages-not-installed"]')
				.exists(),
		).toBe(true)
		loadWorkPackages.mockResolvedValue({
			state: 'error',
			workPackages: [],
			connectUrl: '',
		})
		expect((await mountWidget()).getComponent(CnStatusList).props('error')).toBe(
			'The work packages could not be loaded. Try again later.',
		)
	})

	it('reports the number listed as the header note after headerNote with noteOpenCount (REQ-WP-006)', async () => {
		loadWorkPackages.mockResolvedValue({
			state: 'ok',
			workPackages: [WELSTAND, { ...WELSTAND, id: 13 }],
			connectUrl: '',
		})
		const wrapper = await mountWidget({
			noteOpenCount: true,
			headerNote: 'OpenProject',
		})
		expect(wrapper.emitted('header')).toEqual([
			[{ note: 'OpenProject · 2 open' }],
		])
	})

	it('reports the count alone without a headerNote', async () => {
		const wrapper = await mountWidget({ noteOpenCount: true })
		expect(wrapper.emitted('header')).toEqual([[{ note: '1 open' }]])
	})

	it('reports nothing without noteOpenCount, or when the read did not succeed', async () => {
		expect(
			(await mountWidget({ headerNote: 'OpenProject' })).emitted('header'),
		).toBeUndefined()
		loadWorkPackages.mockResolvedValue({
			state: 'error',
			workPackages: [],
			connectUrl: '',
		})
		expect(
			(await mountWidget({ noteOpenCount: true })).emitted('header'),
		).toBeUndefined()
	})

	it('reports a foot link to the list in OpenProject with listLink, beside the note (REQ-WP-008)', async () => {
		loadWorkPackages.mockResolvedValue({
			state: 'ok',
			workPackages: [WELSTAND],
			connectUrl: '',
			listUrl: 'https://op/work_packages',
		})
		const wrapper = await mountWidget({
			noteOpenCount: true,
			headerNote: 'OpenProject',
			listLink: 'Everything in OpenProject',
		})
		expect(wrapper.emitted('header')).toEqual([
			[
				{
					note: 'OpenProject · 1 open',
					link: {
						label: 'Everything in OpenProject',
						href: 'https://op/work_packages',
					},
				},
			],
		])
	})

	it('reports no link without listLink, without an OpenProject address, or after a failed read', async () => {
		loadWorkPackages.mockResolvedValue({
			state: 'ok',
			workPackages: [WELSTAND],
			connectUrl: '',
			listUrl: 'https://op/work_packages',
		})
		expect((await mountWidget({})).emitted('header')).toBeUndefined()
		expect(
			(await mountWidget({ listLink: '  ' })).emitted('header'),
		).toBeUndefined()
		loadWorkPackages.mockResolvedValue({
			state: 'ok',
			workPackages: [WELSTAND],
			connectUrl: '',
			listUrl: '',
		})
		expect(
			(await mountWidget({ listLink: 'Everything in OpenProject' })).emitted(
				'header',
			),
		).toBeUndefined()
		loadWorkPackages.mockResolvedValue({
			state: 'error',
			workPackages: [],
			connectUrl: '',
			listUrl: 'https://op/work_packages',
		})
		expect(
			(await mountWidget({ listLink: 'Everything in OpenProject' })).emitted(
				'header',
			),
		).toBeUndefined()
	})

	it('passes badgePosition below and dueFormat relative to the list (REQ-WP-007)', async () => {
		const list = (
			await mountWidget({ badgePosition: 'below', dueFormat: 'relative' })
		).getComponent(CnStatusList)
		expect(list.props('badgePosition')).toBe('below')
		expect(list.props('dueFormat')).toBe('relative')
	})

	it('keeps the list defaults without the options or with an unknown value', async () => {
		for (const content of [{}, { badgePosition: 'left', dueFormat: 'iso' }]) {
			const list = (await mountWidget(content)).getComponent(CnStatusList)
			expect(list.props('badgePosition')).toBe('end')
			expect(list.props('dueFormat')).toBe('label')
		}
	})
})

describe('WorkPackagesWidgetForm', () => {
	it('needs a project for a project list and 1 to 25 work packages', () => {
		const wrapper = mount(WorkPackagesWidgetForm, {
			global: { stubs: { NcCheckboxRadioSwitch: true, NcTextField: true } },
		})
		expect(wrapper.vm.validate()).toEqual([])
		wrapper.vm.update({ scope: 'project' })
		expect(wrapper.vm.validate()).toEqual(['Name the project'])
		wrapper.vm.update({ project: ' havenpark ', limit: 30 })
		expect(wrapper.vm.validate()).toEqual(['Show 1 to 25 work packages'])
		expect(wrapper.emitted('update:content').at(-1)[0]).toEqual({
			scope: 'project',
			project: 'havenpark',
			limit: 30,
		})
	})
})
