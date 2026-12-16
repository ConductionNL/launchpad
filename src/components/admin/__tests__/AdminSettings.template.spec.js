/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The template wiring of `AdminSettings.vue`: which component each tab slot
 * draws and with which props, which handler each General control calls,
 * and the wizard banner and group-default buttons. The admin shell is
 * replaced by a stand-in that renders every slot it is given, so the slot
 * contents are rendered here rather than only read as source text.
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import AdminSettings from '../AdminSettings.vue'
import { api } from '../../../services/api.js'

vi.mock('@nextcloud/router', async (importOriginal) => ({
	...(await importOriginal()),
	generateUrl: (path) => `/index.php${path}`,
}))
vi.mock('../../../services/api.js', () => ({
	api: {
		getAdminSettings: vi.fn(),
		updateAdminSettings: vi.fn(),
		listGroupDashboards: vi.fn(),
		getSetupWizardState: vi.fn(),
		setGroupDashboardDefault: vi.fn(),
	},
}))
vi.mock('../../../utils/logger.js', () => ({
	logger: { error: vi.fn(), warn: vi.fn() },
}))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn(), showError: vi.fn() }))

const t = (_app, text) => text

/** Renders every slot it receives, each in a section named after the slot. */
const ShellStub = {
	name: 'CnAdminSettingsShell',
	emits: ['tabChange'],
	render() {
		return h(
			'div',
			Object.entries(this.$slots).map(([name, slot]) =>
				h('section', { 'data-slot': name }, slot()),
			),
		)
	},
}

/** Renders its default slot so the cards' contents mount. */
const SectionStub = {
	name: 'CnSettingsSection',
	props: ['name'],
	render() {
		return h('div', { 'data-section': this.name }, this.$slots.default?.())
	},
}

const TABS = [
	'TemplatesPage',
	'OperationsTab',
	'RolesPermissionsTab',
	'VersioningAuditTab',
	'SharingTab',
	'KioskTab',
	'OrgMenuMovedNotice',
	'FooterSettings',
	'DemoDataTab',
	'GroupDashboardsTab',
	'AdminSecurityTab',
	'SearchShortcutsTab',
	'CommunitiesTab',
	'MetadataFieldsSettings',
	'ProfileFieldsTab',
	'SetupWizardModal',
]

const GROUP_ROWS = {
	default: [{ uuid: 'd1', name: 'Main', icon: 'Star', isDefault: 1 }],
	staff: [
		{ uuid: 's1', name: 'Staff A', icon: 'Star', isDefault: 1 },
		{ uuid: 's2', name: 'Staff B', icon: 'Star', isDefault: 0 },
	],
	empty: [],
}

async function mountPage(provide = {}) {
	const stubs = { CnAdminSettingsShell: ShellStub, CnSettingsSection: SectionStub }
	for (const name of TABS) {
		stubs[name] = {
			name,
			props: ['groups', 'configuredGroups'],
			render: () => h('div', { 'data-tab': name }),
		}
	}
	const wrapper = mount(AdminSettings, {
		global: {
			provide: {
				configuredGroups: ['staff', 'empty'],
				allGroups: ['admin', 'staff'],
				...provide,
			},
			mocks: { t },
			stubs,
		},
	})
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	vi.clearAllMocks()
	api.getAdminSettings.mockResolvedValue({
		data: { defaultPermissionLevel: 'full' },
	})
	api.updateAdminSettings.mockResolvedValue({})
	api.listGroupDashboards.mockImplementation(async (groupId) => ({
		data: GROUP_ROWS[groupId] ?? [],
	}))
	api.getSetupWizardState.mockResolvedValue({ data: { complete: false } })
	api.setGroupDashboardDefault.mockResolvedValue({})
})

describe('AdminSettings tab slots', () => {
	it('draws each tab component in its own slot', async () => {
		const wrapper = await mountPage()
		// REQ-ADM-032: Groepsdashboards also holds the communities.
		expect(
			wrapper
				.find('[data-slot="tab-controls"] [data-tab="OperationsTab"]')
				.exists(),
		).toBe(true)
		expect(
			wrapper
				.find(
					'[data-slot="tab-group-dashboards"] [data-tab="GroupDashboardsTab"]',
				)
				.exists(),
		).toBe(true)
		// Algemeen's cards hold the search shortcuts; the embeds are on Security (REQ-ADM-039).
		expect(
			wrapper
				.find('[data-slot="tab-general"] [data-section="Embeds"]')
				.exists(),
		).toBe(false)
		expect(
			wrapper
				.find(
					'[data-slot="tab-general"] [data-section="Search shortcuts"] [data-tab="SearchShortcutsTab"]',
				)
				.exists(),
		).toBe(true)
		const expected = {
			'tab-templates': 'TemplatesPage',
			'tab-controls': 'OperationsTab',
			'tab-security': 'AdminSecurityTab',
			'tab-roles-permissions': 'RolesPermissionsTab',
			'tab-versions-analytics': 'VersioningAuditTab',
			'tab-sharing': 'SharingTab',
			'tab-kiosk': 'KioskTab',
			'tab-demo-data': 'DemoDataTab',
			'tab-group-dashboards': 'CommunitiesTab',
			'tab-detail-fields': 'MetadataFieldsSettings',
			'tab-profile-fields': 'ProfileFieldsTab',
		}
		for (const [slot, tab] of Object.entries(expected)) {
			const section = wrapper.find(`[data-slot="${slot}"]`)
			expect(section.exists()).toBe(true)
			expect(section.find(`[data-tab="${tab}"]`).exists()).toBe(true)
		}
	})

	it('draws the LpAdmin version card and single column of cards', async () => {
		// @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/tasks.md (live check against LpAdmin)
		const wrapper = await mountPage({ version: '1.2.3' })
		const attrs = wrapper.findComponent({ name: 'CnAdminSettingsShell' }).vm
			.$attrs
		const card = wrapper.findComponent({ name: 'CnVersionInfoCard' })

		// Board: "Ingestelde versie 2.4.0, bijgewerkt", no Application name row, one column.
		// The card is General's own, inside its tabpanel (D8), not the shell's.
		expect(attrs.showVersionCard).toBe(false)
		expect(
			wrapper
				.find('[data-slot="tab-general"] [data-testid="admin-version-card"]')
				.exists(),
		).toBe(true)
		expect(card.props('appVersion')).toBe('1.2.3')
		expect(card.props('configuredVersion')).toBe('1.2.3')
		expect(card.props('isUpToDate')).toBe(true)
		expect(card.props('inlineUpToDate')).not.toBe(false)
		expect(card.props('showAppName')).toBe(false)
		expect(card.props('compact')).not.toBe(false)
		expect(
			wrapper.find('[data-testid="admin-version-support"]').text(),
		).toContain('support@conduction.nl')
		expect(attrs.sectionColumns).toBe(1)
	})

	it('hands the injected groups to the sharing tab', async () => {
		const wrapper = await mountPage()

		const sharing = wrapper.findComponent({ name: 'SharingTab' })
		expect(sharing.props('groups')).toEqual(['admin', 'staff'])
		expect(sharing.props('configuredGroups')).toEqual(['staff', 'empty'])
	})

	/** @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-6 */
	it('keeps the Footer card and the line where the organisation menu went on General', async () => {
		const wrapper = await mountPage()

		const section = wrapper.find(
			'[data-slot="tab-general"] [data-admin-section="org-navigation"]',
		)
		expect(section.find('[data-tab="OrgMenuMovedNotice"]').exists()).toBe(true)
		expect(section.find('[data-tab="FooterSettings"]').exists()).toBe(true)
		// #3469: Footer is a settings card like the other General sections.
		expect(
			section
				.find('[data-section="Footer"] [data-tab="FooterSettings"]')
				.exists(),
		).toBe(true)
		expect(wrapper.find('[data-slot="tab-org-navigation"]').exists()).toBe(false)
	})

	it("follows the tab the shell reports, General's cards living in General's panel", async () => {
		const wrapper = await mountPage()
		expect(
			wrapper
				.find('[data-slot="tab-general"] [data-section="Default settings"]')
				.exists(),
		).toBe(true)
		expect(wrapper.find('[data-slot="default"]').exists()).toBe(false)

		wrapper
			.findComponent({ name: 'CnAdminSettingsShell' })
			.vm.$emit('tabChange', 'kiosk')
		await flushPromises()

		expect(wrapper.vm.activeTab).toBe('kiosk')
	})
})

describe('AdminSettings setup wizard banner', () => {
	it('opens the wizard from the banner while setup is not complete', async () => {
		const wrapper = await mountPage()
		await wrapper.find('[data-test="setup-wizard-open"]').trigger('click')

		expect(wrapper.find('[data-tab="SetupWizardModal"]').exists()).toBe(true)
	})

	it("re-runs from the version card's Restart setup once setup is complete", async () => {
		api.getSetupWizardState.mockResolvedValue({ data: { complete: true } })
		const wrapper = await mountPage()
		expect(wrapper.find('[data-test="setup-wizard-banner"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-test="setup-wizard-rerun"]').exists()).toBe(false)

		await wrapper
			.find('[data-testid="admin-version-restart-setup"]')
			.trigger('click')

		expect(wrapper.vm.showWizard).toBe(true)
	})

	it('shows neither without a wizard state', async () => {
		api.getSetupWizardState.mockRejectedValue(new Error('down'))
		const wrapper = await mountPage()

		expect(wrapper.find('[data-test="setup-wizard-banner"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-test="setup-wizard-rerun"]').exists()).toBe(false)
	})
})

describe('AdminSettings General controls', () => {
	const savedPayload = () => api.updateAdminSettings.mock.calls.at(-1)[0]

	it('keeps a picked value until Save, then stores the card (board LpAdminGeneral)', async () => {
		const wrapper = await mountPage()
		const [permission, columns] = wrapper.findAllComponents({ name: 'NcSelect' })

		permission.vm.$emit('update:modelValue', {
			id: 'view_only',
			label: 'View only',
		})
		columns.vm.$emit('update:modelValue', 8)
		await flushPromises()
		expect(api.updateAdminSettings).not.toHaveBeenCalled()

		await wrapper
			.find('[data-testid="admin-default-settings-save"]')
			.trigger('click')
		await flushPromises()
		expect(savedPayload()).toMatchObject({
			defaultPermLevel: 'view_only',
			defaultGridCols: 8,
		})
		expect(savedPayload()).not.toHaveProperty('defaultAppEnabled')
		expect(showSuccess).toHaveBeenCalled()
	})

	it('saves each switch under its own setting on Save', async () => {
		const wrapper = await mountPage()
		const [allowUser, allowMultiple] = wrapper.findAllComponents({
			name: 'NcCheckboxRadioSwitch',
		})

		allowUser.vm.$emit('update:modelValue', true)
		allowMultiple.vm.$emit('update:modelValue', false)
		await flushPromises()
		expect(api.updateAdminSettings).not.toHaveBeenCalled()

		await wrapper.vm.saveDefaults()
		expect(savedPayload()).toMatchObject({
			allowUserDash: true,
			allowMultiDash: false,
		})
		expect(savedPayload()).not.toHaveProperty('startPageWithoutNavigation')
	})

	it('clamps each quota field at once and stores it on Save', async () => {
		const wrapper = await mountPage()
		const [dashboards, widgets] = wrapper.findAllComponents({
			name: 'NcTextField',
		})

		dashboards.vm.$emit('update:modelValue', '25')
		widgets.vm.$emit('update:modelValue', '99999')
		await flushPromises()
		expect(wrapper.vm.settings.maxWidgetsPerDashboard).toBe(10000)
		expect(api.updateAdminSettings).not.toHaveBeenCalled()

		await wrapper.vm.saveDefaults()
		expect(savedPayload()).toMatchObject({
			maxDashboardsPerUser: 25,
			maxWidgetsPerDashboard: 10000,
		})
	})

	it('saves the default-app switch from its own card only', async () => {
		const wrapper = await mountPage()
		const card = wrapper.find('[data-section="Launchpad as default app"]')
		expect(card.exists()).toBe(true)
		card.findComponent({ name: 'NcCheckboxRadioSwitch' }).vm.$emit(
			'update:modelValue',
			false,
		)
		await flushPromises()
		expect(api.updateAdminSettings).not.toHaveBeenCalled()

		await card.find('[data-testid="admin-default-app-save"]').trigger('click')
		await flushPromises()
		expect(savedPayload()).toEqual({ defaultAppEnabled: false })
	})

	it('says so when a card cannot be saved', async () => {
		api.updateAdminSettings.mockRejectedValue(new Error('x'))
		const wrapper = await mountPage()
		await wrapper.vm.saveDefaults()
		await wrapper.vm.saveDefaultApp()
		expect(showError).toHaveBeenCalledTimes(2)
		expect(wrapper.vm.savingDefaults).toBe(false)
		expect(wrapper.vm.savingDefaultApp).toBe(false)
	})
})

describe('AdminSettings group-shared dashboards card', () => {
	it('lists each group, marks its default and notes an empty group', async () => {
		const wrapper = await mountPage()
		const card = wrapper.find('[data-section="Group-shared dashboards"]')

		expect(card.findAll('h4').map((h4) => h4.text())).toEqual([
			'default',
			'staff',
			'empty',
		])
		expect(card.findAll('[data-test="group-default-badge"]')).toHaveLength(2)
		expect(card.findAll('[data-test="set-group-default"]')).toHaveLength(1)
		expect(card.text()).toContain(
			'No group-shared dashboards in this group yet.',
		)
	})

	it('promotes a dashboard from its button', async () => {
		const wrapper = await mountPage()

		await wrapper.find('[data-test="set-group-default"]').trigger('click')
		await flushPromises()

		expect(api.setGroupDashboardDefault).toHaveBeenCalledWith('staff', 's2')
		expect(
			wrapper.vm.groupSharedDashboards.staff.map((d) => d.isDefault),
		).toEqual([0, 1])
	})
})
