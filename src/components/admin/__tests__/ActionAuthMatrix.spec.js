/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `ActionAuthMatrix.vue` (ADR-023 action
 * authorization admin editor).
 *
 * REGRESSION GUARD: the matrix can only render columns for groups the
 * server can enumerate, and Nextcloud has no group that contains every
 * account. The shipped non-admin baseline is therefore expressed with the
 * synthetic `@all` sentinel — which means the editor MUST inject that
 * column itself. Without it the baseline is invisible: an admin cannot see
 * that ordinary users have access, and cannot revoke it.
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ActionAuthMatrix, { groupsWithRights } from '../ActionAuthMatrix.vue'
import { api } from '../../../services/api.js'

vi.mock('../../../services/api.js', () => ({
	api: {
		getActionMatrix: vi.fn(),
		updateActionMatrix: vi.fn(),
	},
}))

vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

const ncButtonStub = {
	name: 'NcButton',
	props: ['type', 'disabled'],
	emits: ['click'],
	template:
		'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
}

const checkboxStub = {
	name: 'NcCheckboxRadioSwitch',
	props: ['modelValue', 'disabled', 'ariaLabel', 'indeterminate'],
	emits: ['update:modelValue'],
	template: `
		<input
			type="checkbox"
			:checked="modelValue"
			:disabled="disabled"
			@change="$emit('update:modelValue', $event.target.checked)" />
	`,
}

beforeEach(() => {
	globalThis.t = (_app, key) => key
	api.getActionMatrix.mockReset()
	api.updateActionMatrix.mockReset().mockResolvedValue({ data: { matrix: {} } })
})

async function mountWith(payload) {
	api.getActionMatrix.mockResolvedValue({ data: payload })
	const wrapper = mount(ActionAuthMatrix, {
		stubs: {
			NcButton: ncButtonStub,
			NcCheckboxRadioSwitch: checkboxStub,
		},
	})
	// One tick for the mounted() promise, one for the re-render.
	await new Promise((resolve) => setTimeout(resolve, 0))
	await wrapper.vm.$nextTick()
	return wrapper
}

describe('ActionAuthMatrix group names', () => {
	it("heads a column with the group's display name, its id when unknown (REQ-ADM-037)", () => {
		const ctx = {
			t: (_app, key) => key,
			knownGroups: [{ id: 'kcc', displayName: 'Klantcontactcentrum' }],
		}
		expect(ActionAuthMatrix.methods.groupLabel.call(ctx, 'kcc')).toBe(
			'Klantcontactcentrum',
		)
		expect(ActionAuthMatrix.methods.groupLabel.call(ctx, 'ict')).toBe('ict')
		expect(ActionAuthMatrix.methods.groupLabel.call(ctx, '@all')).toBe(
			'All logged-in users',
		)
	})
})

describe('ActionAuthMatrix', () => {
	const payload = {
		actions: ['dashboard.list', 'analytics.instance-summary'],
		groups: ['admin', 'editors'],
		matrix: {
			'dashboard.list': ['admin', '@all'],
			'analytics.instance-summary': ['admin'],
		},
	}

	it('renders an "@all" column even though the server never lists it as a group', async () => {
		const wrapper = await mountWith(payload)

		// #3473: editors holds no right here, so it has no column until added.
		expect(wrapper.vm.displayGroups).toEqual(['admin', '@all'])
	})

	it('labels the sentinel column readably instead of showing "@all" raw', async () => {
		const wrapper = await mountWith(payload)

		const headings = wrapper
			.findAll('.launchpad-admin__matrix-group')
			.map((th) => th.text())
		expect(headings).toEqual(['admin', 'All logged-in users'])
	})

	it('shows the sentinel as ticked for a baseline action and unticked for an admin-only one', async () => {
		const wrapper = await mountWith(payload)

		expect(wrapper.vm.isChecked('dashboard.list', '@all')).toBe(true)
		expect(wrapper.vm.isChecked('analytics.instance-summary', '@all')).toBe(
			false,
		)
	})

	it('lets an admin revoke the baseline grant', async () => {
		const wrapper = await mountWith(payload)

		wrapper.vm.toggle('dashboard.list', '@all', false)

		expect(wrapper.vm.matrix['dashboard.list']).toEqual(['admin'])
	})

	it('persists the sentinel through a save round-trip', async () => {
		const wrapper = await mountWith(payload)

		await wrapper.vm.save()

		const sent = api.updateActionMatrix.mock.calls[0][0]
		expect(sent['dashboard.list']).toEqual(['admin', '@all'])
		expect(sent['analytics.instance-summary']).toEqual(['admin'])
	})

	// openspec/specs/action-authorization: an administrator opens the publish action to a group
	it('sends the ticked group with admin, redraws from the saved matrix and says it is saved', async () => {
		const { showSuccess } = await import('@nextcloud/dialogs')
		const wrapper = await mountWith({
			actions: ['dashboard.publish'],
			groups: ['admin', 'redactie'],
			matrix: { 'dashboard.publish': ['admin'] },
		})
		api.updateActionMatrix.mockResolvedValue({
			data: {
				matrix: { 'dashboard.publish': ['admin', 'redactie', 'ict'] },
			},
		})

		wrapper.vm.addGroup({ id: 'redactie' })
		wrapper.vm.toggle('dashboard.publish', 'redactie', true)
		await wrapper
			.get('[data-testid="admin-action-matrix-save"]')
			.trigger('click')
		await wrapper.vm.$nextTick()

		expect(api.updateActionMatrix).toHaveBeenCalledWith({
			'dashboard.publish': ['admin', 'redactie'],
		})
		expect(wrapper.vm.matrix['dashboard.publish']).toEqual([
			'admin',
			'redactie',
			'ict',
		])
		expect(showSuccess).toHaveBeenCalledWith('Action matrix saved.')
	})

	it('does not duplicate the sentinel column if the server ever reports it', async () => {
		const wrapper = await mountWith({
			...payload,
			groups: ['admin', '@all', 'editors'],
		})

		// #3473: editors holds no right here, so it has no column until added.
		expect(wrapper.vm.displayGroups).toEqual(['admin', '@all'])
	})

	describe('drawn label rows (REQ-ACT-003, board LpAdminRoles)', () => {
		const labelled = {
			actions: [
				'dashboard.create',
				'widget.add-widget',
				'widget.add-tile',
				'tile.create',
				'dashboard.list',
			],
			groups: ['admin', 'editors'],
			matrix: {
				'dashboard.create': ['admin', '@all'],
				'widget.add-widget': ['admin', 'editors'],
				'widget.add-tile': ['admin'],
				'tile.create': ['admin'],
				'dashboard.list': ['admin', '@all'],
			},
		}

		it('shows the labels first and folds the per-id grid away', async () => {
			const wrapper = await mountWith(labelled)

			expect(
				wrapper
					.find('[data-testid="admin-action-label-create-dashboard"]')
					.exists(),
			).toBe(true)
			expect(
				wrapper.find('[data-testid="admin-action-matrix-every"]').exists(),
			).toBe(false)
			await wrapper
				.find('[data-testid="admin-action-matrix-fold"]')
				.trigger('click')
			expect(
				wrapper.find('[data-testid="admin-action-matrix-every"]').exists(),
			).toBe(true)
			expect(
				wrapper.find('[data-testid="admin-action-matrix-every"]').text(),
			).toContain('dashboard.list')
		})

		it('names every action in words, with its id below (#3467)', async () => {
			const wrapper = await mountWith(labelled)
			await wrapper
				.find('[data-testid="admin-action-matrix-fold"]')
				.trigger('click')
			const every = wrapper.find('[data-testid="admin-action-matrix-every"]')

			const names = every
				.findAll('.launchpad-admin__matrix-action-name')
				.map((n) => n.text())
			expect(names).toContain('Add a widget to a dashboard')
			expect(names).toContain('View own dashboards')
			expect(names).not.toContain('widget.add-widget')
			expect(
				every
					.findAll('.launchpad-admin__matrix-action-id')
					.map((n) => n.text()),
			).toContain('widget.add-widget')
		})

		it('half-ticks a label whose ids a group holds only partly', async () => {
			const wrapper = await mountWith(labelled)
			const row = wrapper.vm.labelRows.find((r) => r.key === 'add-widgets')

			expect(wrapper.vm.labelChecked(row, 'editors')).toBe(false)
			expect(wrapper.vm.labelPartial(row, 'editors')).toBe(true)
			expect(wrapper.vm.labelChecked(row, 'admin')).toBe(true)
		})

		it('ticks every id of a label together and saves them', async () => {
			const wrapper = await mountWith(labelled)
			const row = wrapper.vm.labelRows.find((r) => r.key === 'add-widgets')

			wrapper.vm.toggleLabel(row, 'editors', true)
			await wrapper.vm.save()

			const sent = api.updateActionMatrix.mock.calls[0][0]
			expect(sent['widget.add-widget']).toEqual(['admin', 'editors'])
			expect(sent['widget.add-tile']).toEqual(['admin', 'editors'])
			expect(sent['tile.create']).toEqual(['admin'])
			expect(sent['dashboard.list']).toEqual(['admin', '@all'])
		})

		it('names the tab for a label the grid does not hold', async () => {
			const wrapper = await mountWith(labelled)

			expect(
				wrapper
					.find('[data-testid="admin-action-label-share-dashboard"]')
					.text(),
			).toContain('Set on the Sharing tab')
			expect(
				wrapper
					.find('[data-testid="admin-action-label-manage-templates"]')
					.text(),
			).toContain('Set on the Templates tab')
		})
	})
})

describe('ActionAuthMatrix with many groups (#3473)', () => {
	const many = {
		actions: ['dashboard.create', 'dashboard.list'],
		groups: [
			'admin',
			...Array.from({ length: 130 }, (_, i) => `g${i}`),
			'editors',
		],
		matrix: {
			'dashboard.create': ['admin', 'editors'],
			'dashboard.list': ['admin', '@all', 'g7'],
		},
	}

	it("makes a column only for the groups with a right, in the server's order", async () => {
		const wrapper = await mountWith(many)
		expect(wrapper.vm.displayGroups).toEqual(['admin', '@all', 'g7', 'editors'])
		expect(wrapper.vm.addableGroups).toHaveLength(129)
		expect(wrapper.vm.addableGroups[0]).toEqual({ id: 'g0', label: 'g0' })
	})

	it('gives a chosen group a column, and keeps a column whose last right is unticked', async () => {
		const wrapper = await mountWith(many)
		wrapper.vm.addGroup({ id: 'g3' })
		wrapper.vm.addGroup({ id: 'g3' })
		wrapper.vm.addGroup(null)
		expect(wrapper.vm.displayGroups).toEqual([
			'admin',
			'@all',
			'g3',
			'g7',
			'editors',
		])
		expect(wrapper.vm.addableGroups.map((g) => g.id)).not.toContain('g3')
		wrapper.vm.toggle('dashboard.list', 'g7', false)
		expect(wrapper.vm.displayGroups).toContain('g7')
	})

	it('reads the groups with a right from the grid', () => {
		expect(groupsWithRights({ a: ['admin', 'x'], b: ['x', 'y'] })).toEqual([
			'admin',
			'x',
			'y',
		])
		expect(groupsWithRights(null)).toEqual([])
	})
})
