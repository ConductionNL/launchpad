/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `SetupWizardModal.vue`. Covers REQ-WIZ-002
 * (six-step shell; the storage step was retired by decision 131),
 * REQ-WIZ-008 (state load on mount), and REQ-WIZ-009 (Finish triggers
 * `completeSetupWizard`).
 *
 * The `api` module is mocked at the import boundary so no HTTP traffic
 * is generated. The embedded `GroupPriorityOrder` is stubbed to avoid
 * pulling its mount-time API call into the wizard test scope.
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import SetupWizardModal from '../SetupWizardModal.vue'
import { api } from '../../services/api.js'

// The real wizard shell from the library source, so Next, Back, Skip and
// Finish run through CnWizardDialog as in the app.
vi.mock('@conduction/nextcloud-vue', async (importOriginal) => ({
	...(await importOriginal()),
	CnWizardDialog: (
		await import('@conduction/nextcloud-vue/src/components/CnWizardDialog/CnWizardDialog.vue')
	).default,
}))

vi.mock('../../services/api.js', () => ({
	api: {
		getSetupWizardState: vi.fn(),
		completeSetupWizard: vi.fn(),
		listDemoShowcases: vi.fn(),
		installDemoShowcase: vi.fn(),
		getAdminGroups: vi.fn(),
		assignAdminRoleToGroup: vi.fn(),
		listAdminRoles: vi.fn(),
		updateAdminGroupOrder: vi.fn(),
	},
}))

// `emits: ['click']` is required under Vue 3: listeners arrive in `$attrs`
// as `onClick` and are auto-applied to the root `<button>`, so without the
// declaration the parent's `@click` handler runs twice per click — once
// natively and once via `$emit`. Declaring the event removes `onClick`
// from `$attrs`, leaving `$emit` as the only path.
const ncButtonStub = {
	name: 'NcButton',
	props: ['type', 'disabled'],
	emits: ['click'],
	template:
		'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
}
// The wizard shell is the real CnWizardDialog; only its dialog frame is a stub.
const cnDialogStub = {
	name: 'CnDialog',
	props: ['name', 'eyebrow'],
	template:
		'<div class="cn-dialog-stub"><p data-testid="cn-dialog-eyebrow">{{ eyebrow }}</p><h2 data-testid="cn-dialog-title">{{ name }}</h2><slot /><slot name="actions" /></div>',
}
const STEPS = ['welcome', 'groups', 'samples', 'roles', 'done']
const groupPriorityStub = {
	name: 'GroupPriorityOrder',
	template: '<div class="group-priority-stub" />',
}

beforeEach(() => {
	api.getSetupWizardState.mockReset().mockResolvedValue({
		data: {
			complete: false,
			currentRecommendedStep: 1,
			stepStatuses: { 1: 'done', 2: 'pending' },
		},
	})
	api.completeSetupWizard
		.mockReset()
		.mockResolvedValue({ data: { complete: true } })
	api.listDemoShowcases.mockReset().mockResolvedValue({
		data: [
			{
				id: 'engineering',
				name: 'Engineering',
				language: 'en',
				description: '',
				wizardSample: true,
				dashboardCount: 1,
				widgetCount: 2,
				isInstalled: false,
			},
			{
				id: 'sales',
				name: 'Sales',
				language: 'en',
				description: '',
				wizardSample: false,
				dashboardCount: 1,
				widgetCount: 3,
				isInstalled: true,
			},
		],
	})
	api.installDemoShowcase.mockReset().mockResolvedValue({ data: {} })
	api.getAdminGroups.mockReset().mockResolvedValue({
		data: { active: ['engineering'], inactive: ['sales', 'marketing'] },
	})
	api.assignAdminRoleToGroup.mockReset().mockResolvedValue({ data: {} })
	api.listAdminRoles.mockReset().mockResolvedValue({ data: [] })
})

function mountWizard() {
	return mount(SetupWizardModal, {
		global: {
			stubs: {
				NcButton: ncButtonStub,
				CnDialog: cnDialogStub,
				GroupPriorityOrder: groupPriorityStub,
			},
		},
	})
}

/**
 * @param {object} wrapper The mounted wizard.
 * @return {number} The step shown, counted from 1.
 */
function currentStep(wrapper) {
	return wrapper.findComponent({ name: 'CnWizardDialog' }).vm.currentIndex + 1
}

/**
 * @param {object} wrapper The mounted wizard.
 * @param {number} step The step to show, counted from 1.
 * @return {Promise<void>}
 */
async function goTo(wrapper, step) {
	wrapper.findComponent({ name: 'CnWizardDialog' }).vm.jumpTo(STEPS[step - 1])
	await flush()
}

async function flush() {
	await new Promise((resolve) => setTimeout(resolve, 0))
	await new Promise((resolve) => setTimeout(resolve, 0))
}

describe('SetupWizardModal', () => {
	it('REQ-WIZ-008: loads wizard state on mount', async () => {
		mountWizard()
		await flush()

		expect(api.getSetupWizardState).toHaveBeenCalledOnce()
	})

	it('REQ-WIZ-012: starts at step 1 with the counter rendered', async () => {
		const wrapper = mountWizard()
		await flush()

		expect(currentStep(wrapper)).toBe(1)
		// The Vue mixin's t() stub returns the bare key; we just assert the
		// counter element is present and tied to the wizard's step state.
		expect(wrapper.find('[data-testid="cn-dialog-eyebrow"]').text()).toBe(
			'Set up Launchpad, step 1 of 5',
		)
		expect(wrapper.find('[data-testid="cn-dialog-title"]').text()).toBe(
			'Welcome',
		)
		expect(wrapper.vm.steps).toHaveLength(5)
	})

	it('REQ-WIZ-002: Next advances; Back returns; counter updates', async () => {
		const wrapper = mountWizard()
		await flush()

		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		expect(currentStep(wrapper)).toBe(2)

		await wrapper.find('[data-testid="cn-wizard-back"]').trigger('click')
		expect(currentStep(wrapper)).toBe(1)
	})

	it('decision 131: Step 2 is the group order and no storage step renders', async () => {
		const wrapper = mountWizard()
		await flush()

		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		expect(currentStep(wrapper)).toBe(2)
		expect(wrapper.find('.group-priority-stub').exists()).toBe(true)
		expect(wrapper.find('[data-test="storage-database"]').exists()).toBe(false)
		expect(wrapper.find('[data-test="storage-groupfolder"]').exists()).toBe(
			false,
		)
	})

	it('REQ-WIZ-012: Step 5 Next is labelled Finish and calls completeSetupWizard', async () => {
		const wrapper = mountWizard()
		await flush()

		// Jump straight to step 5 to keep the test focused.
		await goTo(wrapper, 5)

		// The Vue mixin's t() stub returns the bare key; the component
		// branches on `isFinalStep` to swap "Next" → "Finish".
		expect(wrapper.find('[data-testid="cn-wizard-next"]').text()).toBe('Finish')
		expect(wrapper.find('[data-testid="cn-wizard-skip"]').exists()).toBe(false)

		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		expect(api.completeSetupWizard).toHaveBeenCalledOnce()
		expect(wrapper.emitted('completed')).toBeTruthy()
		expect(wrapper.emitted('close')).toBeTruthy()
	})

	it('REQ-WIZ-002: Skip advances without committing on optional steps', async () => {
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 4)

		await wrapper.find('[data-testid="cn-wizard-skip"]').trigger('click')
		expect(currentStep(wrapper)).toBe(5)
		expect(api.completeSetupWizard).not.toHaveBeenCalled()
	})

	it('REQ-WIZ-012: no step shows the footer editor', async () => {
		const wrapper = mountWizard()
		await flush()

		for (let step = 1; step <= 5; step++) {
			await goTo(wrapper, step)
			expect(wrapper.find('[data-test="footer-stub"]').exists()).toBe(false)
			expect(wrapper.text()).not.toContain('Footer configuration')
		}
	})

	it('REQ-WIZ-012: the welcome step names groups, example dashboards and roles', async () => {
		const wrapper = mountWizard()
		await flush()

		expect(wrapper.text()).toContain(
			'This setup sets the groups, the example dashboards and the roles, in five steps. Existing dashboards stay as they are.',
		)
	})

	it('REQ-WIZ-012: a recommended step past five opens the last step', async () => {
		api.getSetupWizardState.mockResolvedValueOnce({
			data: { complete: false, currentRecommendedStep: 6 },
		})
		const wrapper = mountWizard()
		await flush()

		expect(currentStep(wrapper)).toBe(5)
	})
	it('REQ-WIZ-005: Step 3 shows the sample cards, not the Demo data panel', async () => {
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 3)
		expect(wrapper.find('[data-test="wizard-samples-step"]').exists()).toBe(true)
		expect(wrapper.find('[data-test="demo-data-panel"]').exists()).toBe(false)
		expect(wrapper.find('input[type="checkbox"]').exists()).toBe(false)
	})

	it('REQ-WIZ-005: Next on Step 3 installs nothing and advances', async () => {
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 3)
		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		expect(api.installDemoShowcase).not.toHaveBeenCalled()
		expect(currentStep(wrapper)).toBe(4)
	})

	it('REQ-WIZ-005: Skip step on Step 3 installs nothing and advances', async () => {
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 3)
		await wrapper.find('[data-testid="cn-wizard-skip"]').trigger('click')
		await flush()
		expect(api.installDemoShowcase).not.toHaveBeenCalled()
		expect(currentStep(wrapper)).toBe(4)
	})

	it('REQ-WIZ-005: a sample loaded on Step 3 still shows Loaded after Back', async () => {
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 3)
		await wrapper.find('[data-test="wizard-sample-load"]').trigger('click')
		await flush()
		expect(api.installDemoShowcase).toHaveBeenCalledWith('engineering')
		// The server now reports it installed; Back re-reads the list.
		api.listDemoShowcases.mockResolvedValue({
			data: [
				{
					id: 'engineering',
					name: 'Engineering',
					description: '',
					wizardSample: true,
					dashboardCount: 1,
					widgetCount: 2,
					isInstalled: true,
				},
			],
		})
		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		await wrapper.find('[data-testid="cn-wizard-back"]').trigger('click')
		await flush()
		expect(currentStep(wrapper)).toBe(3)
		expect(wrapper.find('[data-test="wizard-sample-loaded"]').exists()).toBe(
			true,
		)
		expect(api.installDemoShowcase).toHaveBeenCalledTimes(1)
	})

	it('REQ-WIZ-006: Step 4 offers every group and gives the chosen one the admin role on Next', async () => {
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 4)
		expect(wrapper.vm.roleGroups).toEqual(['engineering', 'sales', 'marketing'])

		wrapper.vm.roleSelection = ['sales']
		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		expect(api.assignAdminRoleToGroup).toHaveBeenCalledOnce()
		expect(api.assignAdminRoleToGroup).toHaveBeenCalledWith('sales')
		expect(currentStep(wrapper)).toBe(5)
	})

	it('REQ-WIZ-006: Next on Step 4 without a group assigns nothing', async () => {
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 4)
		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		expect(api.assignAdminRoleToGroup).not.toHaveBeenCalled()
		expect(currentStep(wrapper)).toBe(5)
	})

	it('REQ-WIZ-006: a group that already has the role still moves on', async () => {
		api.assignAdminRoleToGroup.mockRejectedValueOnce({
			response: { status: 409 },
		})
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 4)
		wrapper.vm.roleSelection = ['sales']
		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		expect(currentStep(wrapper)).toBe(5)
	})

	it('REQ-WIZ-006: a failed role assignment keeps Step 4 open and says so', async () => {
		api.assignAdminRoleToGroup.mockRejectedValueOnce({
			response: { status: 500 },
		})
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 4)
		wrapper.vm.roleSelection = ['sales']
		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		expect(currentStep(wrapper)).toBe(4)
		expect(wrapper.text()).toContain(
			'The admin role could not be given to this group. Try again.',
		)
	})

	it('#3460: Step 4 shows the group that already has the admin role', async () => {
		api.listAdminRoles.mockResolvedValue({
			data: [{ id: 3, groupId: 'sales', userId: null, role: 'admin' }],
		})
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 4)
		expect(wrapper.vm.roleSelection).toEqual(['sales'])
	})

	it('Step 4 is a multi-select: every chosen group gets the admin role on Next', async () => {
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 4)
		wrapper.vm.roleSelection = ['sales', 'marketing']
		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		expect(api.assignAdminRoleToGroup).toHaveBeenCalledTimes(2)
		expect(api.assignAdminRoleToGroup).toHaveBeenNthCalledWith(1, 'sales')
		expect(api.assignAdminRoleToGroup).toHaveBeenNthCalledWith(2, 'marketing')
		expect(wrapper.vm.roleAssigned).toEqual(['sales', 'marketing'])
		expect(currentStep(wrapper)).toBe(5)
	})

	it('Step 4 preselects admin when no group holds the role yet', async () => {
		api.getAdminGroups.mockResolvedValue({
			data: { active: ['admin', 'sales'], inactive: [] },
		})
		api.listAdminRoles.mockResolvedValue({ data: [] })
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 4)
		expect(wrapper.vm.roleSelection).toEqual(['admin'])
	})

	it('Step 4 preselects every group that already holds the role, not admin', async () => {
		api.getAdminGroups.mockResolvedValue({
			data: { active: ['admin', 'sales', 'marketing'], inactive: [] },
		})
		api.listAdminRoles.mockResolvedValue({
			data: [
				{ id: 3, groupId: 'sales', userId: null, role: 'admin' },
				{ id: 4, groupId: 'marketing', userId: null, role: 'admin' },
			],
		})
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 4)
		expect(wrapper.vm.roleSelection).toEqual(['sales', 'marketing'])
		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		expect(api.assignAdminRoleToGroup).not.toHaveBeenCalled()
	})

	it('#3460: a failed role read still offers the groups', async () => {
		api.listAdminRoles.mockRejectedValue(new Error('x'))
		const wrapper = mountWizard()
		await flush()
		await goTo(wrapper, 4)
		expect(wrapper.vm.roleGroups).toEqual(['engineering', 'sales', 'marketing'])
		expect(wrapper.vm.roleSelection).toEqual([])
	})

	it('#3460: the last step sums up what the setup did', async () => {
		const wrapper = mountWizard()
		await flush()
		wrapper.vm.onSampleInstalled('engineering')
		wrapper.vm.onSampleInstalled('engineering')
		await goTo(wrapper, 4)
		wrapper.vm.roleSelection = ['sales']
		await wrapper.find('[data-testid="cn-wizard-next"]').trigger('click')
		await flush()
		expect(currentStep(wrapper)).toBe(5)
		const summary = wrapper.find('[data-test="setup-wizard-summary"]').text()
		expect(summary).toContain('Group order: not changed.')
		expect(summary).toContain('Samples loaded:')
		expect(wrapper.vm.samplesLoaded).toEqual(['engineering'])
		expect(wrapper.vm.roleAssigned).toEqual(['sales'])
		expect(summary).not.toContain('no group given')
	})
})
