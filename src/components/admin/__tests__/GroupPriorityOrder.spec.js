/*!
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `GroupPriorityOrder.vue`. Covers REQ-ASET-012,
 * REQ-ASET-013, REQ-ASET-014:
 *  - loads `{active, inactive, allKnown}` from `api.getAdminGroups()` on
 *    mount and renders both columns
 *  - stale IDs (in active but not in allKnown) render with the
 *    "(removed)" affix and remain in the active column
 *  - move-to-active / move-to-inactive arrow buttons rebuild the lists
 *    correctly and trigger a debounced auto-save (300ms)
 *  - Up moves a group one place up; with `saveButton` the card stores
 *    on its Save only
 *  - persist sends the full active list to the POST endpoint
 *
 * The `api` module is mocked at the import boundary so no HTTP traffic
 * is generated; `@nextcloud/dialogs` is similarly stubbed because its
 * default export wires DOM-bound toast helpers.
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import GroupPriorityOrder from '../GroupPriorityOrder.vue'
import { api } from '../../../services/api.js'

vi.mock('../../../services/api.js', () => ({
	api: {
		getAdminGroups: vi.fn(),
		updateAdminGroupOrder: vi.fn(),
	},
}))

vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

const ncButtonStub = {
	name: 'NcButton',
	props: ['type', 'ariaLabel'],
	emits: ['click'],
	template: '<button @click="$emit(\'click\')"><slot /></button>',
}

beforeEach(() => {
	globalThis.t = (_app, key) => key
	api.getAdminGroups.mockReset()
	api.updateAdminGroupOrder
		.mockReset()
		.mockResolvedValue({ data: { status: 'ok' } })
})

function mountWith(payload) {
	api.getAdminGroups.mockResolvedValue({ data: payload })
	return mount(GroupPriorityOrder, {
		stubs: {
			NcButton: ncButtonStub,
		},
	})
}

async function flush() {
	// Two ticks: one for the create() promise, one for the resulting
	// reactive update + re-render.
	await new Promise((resolve) => setTimeout(resolve, 0))
	await new Promise((resolve) => setTimeout(resolve, 0))
}

describe('GroupPriorityOrder', () => {
	it('REQ-ASET-013: loads {active, inactive, allKnown} on mount', async () => {
		const wrapper = mountWith({
			active: ['eng'],
			inactive: ['mkt'],
			allKnown: [
				{ id: 'eng', displayName: 'Engineering' },
				{ id: 'mkt', displayName: 'Marketing' },
			],
		})
		await flush()

		expect(api.getAdminGroups).toHaveBeenCalledOnce()
		expect(wrapper.vm.active).toEqual(['eng'])
		expect(wrapper.vm.inactive).toEqual(['mkt'])
	})

	it('REQ-ASET-012: each active group shows the name of the dashboard it gets', async () => {
		const wrapper = mountWith({
			active: ['kcc', 'eng'],
			inactive: [],
			allKnown: [
				{ id: 'kcc', displayName: 'KCC' },
				{ id: 'eng', displayName: 'Engineering' },
			],
			dashboards: { kcc: 'KCC-wachtrij' },
		})
		await flush()

		const rows = wrapper.findAll('[data-test="group-priority-active"] li')
		expect(rows[0].find('[data-test="group-priority-dashboard"]').text()).toBe(
			'KCC-wachtrij',
		)
		expect(rows[1].find('[data-test="group-priority-dashboard"]').exists()).toBe(
			false,
		)
	})

	it('REQ-ASET-013: stale active IDs render with "(removed)" affix', async () => {
		const wrapper = mountWith({
			active: ['deleted-group', 'eng'],
			inactive: [],
			allKnown: [{ id: 'eng', displayName: 'Engineering' }],
		})
		await flush()

		const staleItem = wrapper
			.findAll('[data-test="group-priority-active"] li')
			.find((li) => li.attributes('data-test-id') === 'deleted-group')
		expect(staleItem).toBeTruthy()
		expect(staleItem.text()).toContain('(removed)')
		expect(staleItem.classes()).toContain('group-priority__item--stale')
	})

	it('REQ-ASET-012: moveToActive moves an inactive id into active and queues save', async () => {
		vi.useFakeTimers()
		try {
			const wrapper = mountWith({
				active: ['eng'],
				inactive: ['mkt'],
				allKnown: [
					{ id: 'eng', displayName: 'Engineering' },
					{ id: 'mkt', displayName: 'Marketing' },
				],
			})
			// Drain the loadGroups() microtasks under fake timers.
			await vi.runAllTimersAsync()

			wrapper.vm.moveToActive('mkt')
			expect(wrapper.vm.active).toEqual(['eng', 'mkt'])
			expect(wrapper.vm.inactive).toEqual([])

			// Debounced — no save yet, until 300ms elapses.
			expect(api.updateAdminGroupOrder).not.toHaveBeenCalled()
			await vi.advanceTimersByTimeAsync(300)
			expect(api.updateAdminGroupOrder).toHaveBeenCalledWith(['eng', 'mkt'])
		} finally {
			vi.useRealTimers()
		}
	})

	it('REQ-ASET-012: moveToInactive removes from active and re-sorts inactive by name', async () => {
		const wrapper = mountWith({
			active: ['mkt'],
			inactive: ['eng'],
			allKnown: [
				{ id: 'eng', displayName: 'Engineering' },
				{ id: 'mkt', displayName: 'Marketing' },
			],
		})
		await flush()

		wrapper.vm.moveToInactive('mkt')
		// Engineering before Marketing alphabetically.
		expect(wrapper.vm.active).toEqual([])
		expect(wrapper.vm.inactive).toEqual(['eng', 'mkt'])
	})

	it('Up moves a group one place up; the first row has no Up', async () => {
		const wrapper = mountWith({
			active: ['a', 'b', 'c'],
			inactive: ['d'],
			allKnown: [
				{ id: 'a', displayName: 'KCC' },
				{ id: 'b', displayName: 'Teamleiders' },
				{ id: 'c', displayName: 'Communicatie' },
				{ id: 'd', displayName: 'Oud team' },
			],
		})
		await flush()

		wrapper.vm.moveUp(2)
		expect(wrapper.vm.active).toEqual(['a', 'c', 'b'])
		wrapper.vm.moveUp(0)
		expect(wrapper.vm.active).toEqual(['a', 'c', 'b'])
		await wrapper.vm.$nextTick()

		const rows = wrapper.findAll('[data-test="group-priority-active"] li')
		expect(
			rows.map((row) => row.find('.group-priority__position').text()),
		).toEqual(['1 ·', '2 ·', '3 ·'])
		expect(wrapper.find('.group-priority__divider').text()).toBe('Inactive')
		expect(
			wrapper
				.findAll('[data-test="group-priority-inactive"] li')
				.map((row) => row.attributes('data-test-id')),
		).toEqual(['d'])
	})

	it('with saveButton the order is stored on Save only', async () => {
		vi.useFakeTimers()
		try {
			api.getAdminGroups.mockResolvedValue({
				data: {
					active: ['a', 'b'],
					inactive: [],
					allKnown: [
						{ id: 'a', displayName: 'A' },
						{ id: 'b', displayName: 'B' },
					],
				},
			})
			const wrapper = mount(GroupPriorityOrder, {
				props: { saveButton: true },
				stubs: { NcButton: ncButtonStub },
			})
			await vi.runAllTimersAsync()

			expect(wrapper.vm.dirty).toBe(false)
			wrapper.vm.moveUp(1)
			await vi.advanceTimersByTimeAsync(1000)
			expect(api.updateAdminGroupOrder).not.toHaveBeenCalled()
			expect(wrapper.vm.dirty).toBe(true)

			await wrapper
				.find('[data-testid="group-priority-save"]')
				.trigger('click')
			await vi.runAllTimersAsync()
			expect(api.updateAdminGroupOrder).toHaveBeenCalledWith(['b', 'a'])
			expect(wrapper.vm.dirty).toBe(false)
		} finally {
			vi.useRealTimers()
		}
	})

	it('REQ-ASET-014: persist sends current active list as the wholesale payload', async () => {
		const wrapper = mountWith({
			active: ['a', 'b'],
			inactive: [],
			allKnown: [
				{ id: 'a', displayName: 'Alpha' },
				{ id: 'b', displayName: 'Bravo' },
			],
		})
		await flush()

		wrapper.vm.active = ['b', 'a']
		await wrapper.vm.persist()
		expect(api.updateAdminGroupOrder).toHaveBeenCalledWith(['b', 'a'])
	})

	it('REQ-ASET-013: stale ids never appear in displayNameMap (no display name available)', async () => {
		const wrapper = mountWith({
			active: ['stale'],
			inactive: [],
			allKnown: [],
		})
		await flush()
		expect(wrapper.vm.isStale('stale')).toBe(true)
		expect(wrapper.vm.displayName('stale')).toBe('stale')
	})

	it('#3458: no empty-list text while the groups load', async () => {
		api.getAdminGroups.mockReturnValue(new Promise(() => {}))
		const wrapper = mount(GroupPriorityOrder, {
			stubs: { NcButton: ncButtonStub },
		})
		await wrapper.vm.$nextTick()
		expect(wrapper.find('.group-priority__empty').exists()).toBe(false)
	})

	it('#3458: a long inactive list can be filtered by name', async () => {
		const ids = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'sales']
		const wrapper = mountWith({
			active: [],
			inactive: ids,
			allKnown: ids.map((id) => ({
				id,
				displayName: id === 'sales' ? 'Sales team' : `Group ${id}`,
			})),
		})
		await flush()
		expect(wrapper.vm.shownInactive).toHaveLength(9)
		wrapper.vm.filter = 'team'
		expect(wrapper.vm.shownInactive).toEqual(['sales'])
		wrapper.vm.filter = 'nothing'
		await wrapper.vm.$nextTick()
		expect(wrapper.text()).toContain('No group matches this filter.')
	})
})
