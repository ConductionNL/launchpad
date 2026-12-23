/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `TemplateEditorModal.vue`: seeding the working copy
 * from the `template` prop on open, the create/edit title, and saving
 * through the create or update endpoint.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TemplateEditorModal from '../TemplateEditorModal.vue'
import { api } from '../../services/api.js'
import { logger } from '../../utils/logger.js'

vi.mock('@nextcloud/l10n', () => ({ t: (_app, key) => key }))
vi.mock('../../services/api.js', () => ({
	api: {
		createAdminTemplate: vi.fn(),
		updateAdminTemplate: vi.fn(),
		getAdminGroups: vi.fn(() =>
			Promise.resolve({ data: { active: ['sales'], inactive: ['hr', 'it'] } }),
		),
	},
}))
vi.mock('../../utils/logger.js', () => ({
	logger: { error: vi.fn() },
}))

const ButtonStub = {
	emits: ['click'],
	template: '<button class="btn" @click="$emit(\'click\')"><slot /></button>',
}

const stubs = {
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'size'],
		emits: ['closing', 'update:open'],
		template:
			'<div class="cn-dialog-stub" :data-name="name"><h2>{{ name }}</h2><slot /><div class="footer"><slot name="actions" /></div></div>',
	},
	NcButton: ButtonStub,
	NcTextField: true,
	NcSelect: true,
	NcCheckboxRadioSwitch: true,
}

function mountModal(props = {}) {
	return mount(TemplateEditorModal, {
		propsData: { open: true, template: null, ...props },
		stubs,
	})
}

/**
 * Click the button whose text is `label`.
 *
 * @param {object} wrapper the mounted modal.
 * @param {string} label the button text.
 */
async function click(wrapper, label) {
	const button = wrapper.findAll('button.btn').find((b) => b.text() === label)
	await button.trigger('click')
	await flushPromises()
}

beforeEach(() => {
	api.createAdminTemplate.mockReset().mockResolvedValue({})
	api.updateAdminTemplate.mockReset().mockResolvedValue({})
	logger.error.mockReset()
})

describe('TemplateEditorModal', () => {
	it('renders nothing while closed', () => {
		expect(mountModal({ open: false }).find('.nc-modal-stub').exists()).toBe(
			false,
		)
	})

	it('opens a blank create form with the add-only permission', () => {
		const wrapper = mountModal()

		expect(wrapper.vm.form).toEqual({
			id: null,
			name: '',
			description: '',
			targetGroups: [],
			permissionLevel: { id: 'add_only', label: 'Add only' },
			isDefault: false,
		})
		expect(wrapper.vm.isEdit).toBe(false)
		expect(wrapper.find('h2').text()).toBe('Create template')
	})

	it('seeds an edit form from the template, mapping the permission id to its option', () => {
		const wrapper = mountModal({
			template: {
				id: 7,
				name: 'Sales',
				description: 'd',
				targetGroups: ['sales'],
				permissionLevel: 'full',
				isDefault: true,
			},
		})

		expect(wrapper.vm.form).toEqual({
			id: 7,
			name: 'Sales',
			description: 'd',
			targetGroups: ['sales'],
			permissionLevel: { id: 'full', label: 'Full customization' },
			isDefault: true,
		})
		expect(wrapper.vm.isEdit).toBe(true)
		expect(wrapper.find('h2').text()).toBe('Edit template')
		expect(wrapper.findComponent({ name: 'CnDialog' }).props('name')).toBe(
			'Edit template',
		)
	})

	it('falls back to add-only for an unknown permission level', () => {
		const wrapper = mountModal({
			template: { id: 1, name: 'x', permissionLevel: 'bogus' },
		})
		expect(wrapper.vm.form.permissionLevel).toEqual({
			id: 'add_only',
			label: 'Add only',
		})
	})

	it('re-seeds when reopened, dropping unsaved edits', async () => {
		const wrapper = mountModal({
			template: { id: 2, name: 'Original', permissionLevel: 'view_only' },
		})
		wrapper.vm.form.name = 'Edited but cancelled'

		await wrapper.setProps({ open: false })
		await wrapper.setProps({ open: true })

		expect(wrapper.vm.form.name).toBe('Original')
	})

	it('re-seeds when the template changes while open, but not while closed', async () => {
		const wrapper = mountModal({ template: { id: 2, name: 'A' } })
		await wrapper.setProps({ template: { id: 3, name: 'B' } })
		expect(wrapper.vm.form.name).toBe('B')

		await wrapper.setProps({ open: false })
		wrapper.vm.form.name = 'kept'
		await wrapper.setProps({ template: { id: 4, name: 'C' } })
		expect(wrapper.vm.form.name).toBe('kept')
	})

	it('creates a new template with the permission id and emits saved', async () => {
		const wrapper = mountModal()
		Object.assign(wrapper.vm.form, {
			name: 'New',
			description: 'desc',
			targetGroups: ['g'],
			isDefault: true,
		})

		await click(wrapper, 'Save')

		expect(api.createAdminTemplate).toHaveBeenCalledWith({
			name: 'New',
			description: 'desc',
			targetGroups: ['g'],
			permissionLevel: 'add_only',
			isDefault: true,
		})
		expect(api.updateAdminTemplate).not.toHaveBeenCalled()
		expect(wrapper.emitted('saved')).toHaveLength(1)
	})

	it('updates an existing template by id', async () => {
		const wrapper = mountModal({
			template: {
				id: 9,
				name: 'T',
				description: '',
				targetGroups: [],
				permissionLevel: 'view_only',
				isDefault: false,
			},
		})

		await click(wrapper, 'Save')

		expect(api.updateAdminTemplate).toHaveBeenCalledWith(9, {
			name: 'T',
			description: '',
			targetGroups: [],
			permissionLevel: 'view_only',
			isDefault: false,
		})
		expect(api.createAdminTemplate).not.toHaveBeenCalled()
		expect(wrapper.emitted('saved')).toHaveLength(1)
	})

	it('logs a failed save and does not emit saved', async () => {
		const failure = new Error('500')
		api.createAdminTemplate.mockRejectedValue(failure)
		const wrapper = mountModal()

		await click(wrapper, 'Save')

		expect(logger.error).toHaveBeenCalledWith(
			'Failed to save template:',
			failure,
		)
		expect(wrapper.emitted('saved')).toBeUndefined()
	})

	it('saves what the user enters in the form controls, and closes from the modal', async () => {
		const field = (name) => ({
			name,
			props: ['modelValue', 'label'],
			emits: ['update:modelValue'],
			template: '<div />',
		})
		const wrapper = mount(TemplateEditorModal, {
			propsData: { open: true, template: null },
			stubs: {
				...stubs,
				NcTextField: field('NcTextField'),
				NcSelect: field('NcSelect'),
				NcCheckboxRadioSwitch: field('NcCheckboxRadioSwitch'),
			},
		})

		const [name, description] = wrapper.findAllComponents({
			name: 'NcTextField',
		})
		name.vm.$emit('update:modelValue', 'Onboarding')
		description.vm.$emit('update:modelValue', 'For new staff')
		const [groups, permission] = wrapper.findAllComponents({ name: 'NcSelect' })
		groups.vm.$emit('update:modelValue', ['hr', 'it'])
		permission.vm.$emit('update:modelValue', {
			id: 'view_only',
			label: 'View only',
		})
		wrapper
			.findComponent({ name: 'NcCheckboxRadioSwitch' })
			.vm.$emit('update:modelValue', true)
		await click(wrapper, 'Save')

		expect(api.createAdminTemplate).toHaveBeenCalledWith({
			name: 'Onboarding',
			description: 'For new staff',
			targetGroups: ['hr', 'it'],
			permissionLevel: 'view_only',
			isDefault: true,
		})

		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('closing')
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it('runs in the dialog shell: one title, Cancel then Save in the footer, the testid on the dialog (REVIEW-LAUNCHPAD 37)', () => {
		const wrapper = mountModal()
		const shell = wrapper.findComponent({ name: 'CnDialog' })
		expect(shell.attributes('data-testid')).toBe('admin-template-editor')
		expect(wrapper.findAll('h2')).toHaveLength(1)
		const footer = wrapper.find('.footer').findAll('button.btn')
		expect(footer.map((b) => b.text())).toEqual(['Cancel', 'Save'])
		expect(footer[0].attributes()).toHaveProperty('data-cn-dialog-cancel')
	})

	it('closes when the shell reports itself closed, not when it stays open', () => {
		const wrapper = mountModal()
		const shell = wrapper.findComponent({ name: 'CnDialog' })
		shell.vm.$emit('update:open', true)
		expect(wrapper.emitted('close')).toBeUndefined()
		shell.vm.$emit('update:open', false)
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it('emits close from Cancel', async () => {
		const wrapper = mountModal()
		await click(wrapper, 'Cancel')
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it('offers every Nextcloud group id as a target group', async () => {
		const wrapper = mountModal()
		await flushPromises()
		expect(api.getAdminGroups).toHaveBeenCalled()
		expect(wrapper.vm.availableGroups).toEqual(['sales', 'hr', 'it'])
	})

	it('draws the target groups field over the full width, so a chosen group leaves room to click', async () => {
		const wrapper = mountModal()
		await flushPromises()
		const [groups] = wrapper.findAllComponents({ name: 'NcSelect' })
		expect(groups.classes()).toContain('launchpad-admin__target-groups')
	})
})
