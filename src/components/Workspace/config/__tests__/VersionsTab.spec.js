/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * VersionsTab, the Versions tab of the dashboard settings: lists versions newest first, saves a named version
 * and restores after confirmation (dashboard-versioning REQ-VERSUI-001..003).
 * Response shapes are DashboardVersionApiController's: `{versions,
 * modeSupported}` for the list, `{version}` (201) for a save, `{version,
 * snapshot}` for a restore; each version is DashboardVersion::jsonSerialize.
 */

import { showSuccess, showUndo } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import VersionsTab from '../VersionsTab.vue'
import { api } from '../../../../services/api.js'

vi.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'en-GB',
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) => vars[k] ?? `{${k}}`),
}))

vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: vi.fn(),
	showError: vi.fn(),
	showUndo: vi.fn(),
}))

vi.mock('../../../../stores/widgets.js', () => ({
	useWidgetStore: () => ({ availableWidgets: [] }),
}))

vi.mock('../../../../services/api.js', () => ({
	api: {
		listVersions: vi.fn(),
		createVersion: vi.fn(),
		restoreVersion: vi.fn(),
		fetchVersion: vi.fn(),
	},
}))

vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'kicker', 'open'],
		emits: ['update:open'],
		template: '<div class="dialog"><slot /><slot name="actions" /></div>',
	},
	NcButton: {
		name: 'NcButton',
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		template:
			'<input :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">',
	},
	NcLoadingIcon: { name: 'NcLoadingIcon', template: '<span class="loading" />' },
}))

function v(n, note = null, createdBy = 'sanne') {
	return {
		id: n,
		dashboardUuid: 'dash-uuid',
		versionNumber: n,
		createdBy,
		createdAt: `2026-09-2${n} 10:00:00`,
		note,
		sizeBytes: 120,
	}
}

function mountModal(dashboard = null, unsavedChanges = 0) {
	return mount(VersionsTab, {
		props: { dashboardUuid: 'dash-uuid', dashboard, unsavedChanges },
	})
}

beforeEach(() => {
	vi.clearAllMocks()
})

describe('VersionsTab', () => {
	it('REQ-VERSUI-001: lists versions newest first with author and note', async () => {
		api.listVersions.mockResolvedValue({
			data: {
				versions: [v(2), v(4, 'before the reorganisation'), v(1), v(3)],
				modeSupported: true,
			},
		})
		const wrapper = mountModal()
		await flushPromises()
		expect(api.listVersions).toHaveBeenCalledWith('dash-uuid')
		const rows = wrapper.findAll('[data-testid="version-row"]')
		expect(rows).toHaveLength(4)
		expect(rows[0].text()).toContain('4')
		expect(rows[0].text()).toContain('before the reorganisation')
		expect(rows[0].text()).toContain('sanne')
		expect(rows[3].text()).toContain('1')
	})

	// @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-the-owner-sees-the-version-history-req-versui-001
	it('REQ-VERSUI-001: draws the columns When, By, What changed and Status; Status marks the draft and the published version', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [v(1), v(2), v(3)], modeSupported: true },
		})
		const wrapper = mountModal({
			publishedVersion: { versionNumber: 2 },
			scheduledVersion: null,
		})
		await flushPromises()
		const headings = wrapper.findAll('thead th').map((th) => th.text())
		expect(headings).toEqual(['When', 'By', 'What changed', 'Status'])
		const rows = wrapper.findAll('[data-testid="version-row"]')
		expect(rows[0].find('[data-testid="version-draft"]').exists()).toBe(true)
		expect(rows[1].find('[data-testid="version-published"]').exists()).toBe(true)
		expect(rows[2].find('[data-testid="version-status"]').text()).toBe('')
	})

	// @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-the-owner-sees-the-version-history-req-versui-001
	it('REQ-VERSUI-001: a scheduled draft reads Draft and Goes live; the server state wins', async () => {
		api.listVersions.mockResolvedValue({
			data: {
				versions: [
					v(3),
					{ ...v(2), state: 'history' },
					{ ...v(1), state: 'published' },
				],
				modeSupported: true,
			},
		})
		const wrapper = mountModal({
			publishedVersion: { versionNumber: 2 },
			scheduledVersion: { versionNumber: 3, publishAt: '2026-10-12 06:00:00' },
		})
		await flushPromises()
		const rows = wrapper.findAll('[data-testid="version-row"]')
		expect(rows[0].find('[data-testid="version-draft"]').exists()).toBe(true)
		expect(rows[0].find('[data-testid="version-goes-live"]').text()).toMatch(
			/^Goes live .*12 October, \d\d:00$/,
		)
		expect(rows[1].find('[data-testid="version-status"]').text()).toBe('')
		expect(rows[2].find('[data-testid="version-published"]').exists()).toBe(true)
	})

	// @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-a-template-update-is-noted-as-such-req-versui-005
	it('REQ-VERSUI-005: names a template author by the template', async () => {
		api.listVersions.mockResolvedValue({
			data: {
				versions: [
					{
						...v(3, 'Updated from the template', 'admin'),
						createdByName: 'Template Intranet',
					},
				],
				modeSupported: true,
			},
		})
		const wrapper = mountModal()
		await flushPromises()
		const row = wrapper.find('[data-testid="version-row"]')
		expect(row.text()).toContain('Template Intranet')
		expect(row.text()).not.toContain('admin')
	})

	it('REQ-VERSUI-002: saves a named version and puts it on top', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [v(1)], modeSupported: true },
		})
		api.createVersion.mockResolvedValue({
			data: { version: v(2, 'before the reorganisation') },
		})
		const wrapper = mountModal()
		await flushPromises()
		await wrapper.find('input').setValue('before the reorganisation')
		await wrapper.find('[data-testid="version-save"]').trigger('click')
		await flushPromises()
		expect(api.createVersion).toHaveBeenCalledWith(
			'dash-uuid',
			'before the reorganisation',
		)
		const rows = wrapper.findAll('[data-testid="version-row"]')
		expect(rows).toHaveLength(2)
		expect(rows[0].text()).toContain('before the reorganisation')
	})

	it('REQ-VERSUI-003: restore asks first, restores, reloads the list and tells the page', async () => {
		api.listVersions.mockResolvedValueOnce({
			data: { versions: [v(2), v(1)], modeSupported: true },
		})
		api.restoreVersion.mockResolvedValue({
			data: { version: v(1), snapshot: '{}' },
		})
		api.listVersions.mockResolvedValueOnce({
			data: {
				versions: [v(3, 'pre-restore'), v(2), v(1)],
				modeSupported: true,
			},
		})
		const wrapper = mountModal()
		await flushPromises()
		await wrapper.findAll('[data-testid="version-row"]')[1].trigger('click')
		await wrapper.find('[data-testid="version-restore"]').trigger('click')
		expect(api.restoreVersion).not.toHaveBeenCalled()
		await wrapper
			.find('[data-testid="restore-version-confirm"]')
			.trigger('click')
		await flushPromises()
		expect(api.restoreVersion).toHaveBeenCalledWith('dash-uuid', 1)
		expect(showSuccess).toHaveBeenCalledWith(
			'Version 1 restored as a draft. Publish the draft to show it to colleagues.',
		)
		expect(wrapper.emitted('restored')).toHaveLength(1)
		expect(wrapper.findAll('[data-testid="version-row"]')[0].text()).toContain(
			'3',
		)
	})

	it('board LpRestoreVersion: the question lists what changes, names the version the current state stays as, and the message offers Undo', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [v(2), v(1)], modeSupported: true },
		})
		api.fetchVersion.mockResolvedValue({
			data: {
				version: v(1),
				snapshot: JSON.stringify({
					placements: [
						{
							id: 1,
							widgetId: 'notes',
							customTitle: 'Spending',
							gridWidth: 4,
						},
						{
							id: 2,
							widgetId: 'chart',
							customTitle: 'Requests',
							gridWidth: 6,
						},
					],
				}),
				restore: {
					keptAs: 3,
					placements: [
						{
							id: 7,
							widgetId: 'chart',
							customTitle: 'Requests',
							gridWidth: 12,
						},
						{
							id: 8,
							widgetId: 'notes',
							customTitle: 'Compliance',
							gridWidth: 4,
						},
					],
				},
			},
		})
		api.restoreVersion.mockResolvedValue({
			data: { version: v(1), snapshot: '{}' },
		})
		const wrapper = mountModal()
		await flushPromises()
		await wrapper.findAll('[data-testid="version-row"]')[1].trigger('click')
		await wrapper.find('[data-testid="version-restore"]').trigger('click')
		await flushPromises()

		expect(api.fetchVersion).toHaveBeenCalledWith('dash-uuid', 1)
		expect(
			wrapper
				.findAll('[data-testid="restore-version-change"]')
				.map((li) => li.text()),
		).toEqual([
			'Widget Spending comes back',
			'Widget Compliance disappears',
			'Requests is 6 wide again',
		])
		expect(
			wrapper.find('[data-testid="restore-version-note"]').text(),
		).toContain('The current state stays as version 3')

		await wrapper
			.find('[data-testid="restore-version-confirm"]')
			.trigger('click')
		await flushPromises()
		expect(showUndo).toHaveBeenCalledTimes(1)
		expect(showUndo.mock.calls[0][0]).toBe(
			'Version 1 restored as a draft. The previous layout is version 3; publish the draft to show it to colleagues.',
		)

		await showUndo.mock.calls[0][1]()
		await flushPromises()
		expect(api.restoreVersion).toHaveBeenLastCalledWith('dash-uuid', 3)
		expect(wrapper.emitted('restored')).toHaveLength(2)
	})

	it('board LpRestoreVersion, draft variant: with unsaved changes Save first is the main action', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [v(2), v(1)], modeSupported: true },
		})
		api.fetchVersion.mockRejectedValue(new Error('offline'))
		const wrapper = mountModal(null, 2)
		await flushPromises()
		await wrapper.findAll('[data-testid="version-row"]')[1].trigger('click')
		await wrapper.find('[data-testid="version-restore"]').trigger('click')
		await flushPromises()

		expect(
			wrapper.find('[data-testid="restore-version-confirm"]').exists(),
		).toBe(false)
		expect(
			wrapper.find('[data-testid="restore-version-message"]').text(),
		).toContain('The changes you have not saved yet will be lost.')
		expect(wrapper.find('[data-testid="restore-version-note"]').text()).toBe(
			'Save first if you want to keep them. You can still restore afterwards.',
		)
		await wrapper
			.find('[data-testid="restore-version-save-first"]')
			.trigger('click')
		expect(wrapper.emitted('saveFirst')).toHaveLength(1)
		expect(wrapper.vm.restoreTarget).toBeNull()
		expect(api.restoreVersion).not.toHaveBeenCalled()

		await wrapper.find('[data-testid="version-restore"]').trigger('click')
		await flushPromises()
		await wrapper
			.find('[data-testid="restore-version-without-saving"]')
			.trigger('click')
		await flushPromises()
		expect(api.restoreVersion).toHaveBeenCalledWith('dash-uuid', 1)
	})

	it('cancelling the confirmation restores nothing', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [v(2), v(1)], modeSupported: true },
		})
		const wrapper = mountModal()
		await flushPromises()

		await wrapper.findAll('[data-testid="version-row"]')[1].trigger('click')
		await wrapper.find('[data-testid="version-restore"]').trigger('click')
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('update:open', false)
		await flushPromises()
		expect(wrapper.vm.restoreTarget).toBeNull()
		await wrapper.vm.confirmRestore()
		expect(api.restoreVersion).not.toHaveBeenCalled()
	})

	it('saves a blank note as none, and keeps the list when the answer has no version', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [v(1)], modeSupported: true },
		})
		api.createVersion.mockResolvedValue({ data: {} })
		const wrapper = mountModal()
		await flushPromises()

		await wrapper.find('input').setValue('   ')
		await wrapper.find('[data-testid="version-save"]').trigger('click')
		await flushPromises()

		expect(api.createVersion).toHaveBeenCalledWith('dash-uuid', null)
		expect(wrapper.findAll('[data-testid="version-row"]')).toHaveLength(1)
		expect(wrapper.vm.error).toBe('')
	})

	it('says so when a version cannot be saved, keeping the note', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [], modeSupported: true },
		})
		api.createVersion.mockRejectedValue(new Error('500'))
		const wrapper = mountModal()
		await flushPromises()

		await wrapper.find('input').setValue('before the move')
		await wrapper.find('[data-testid="version-save"]').trigger('click')
		await flushPromises()

		expect(wrapper.vm.error).toBe('The version could not be saved.')
		expect(wrapper.vm.note).toBe('before the move')
		expect(wrapper.vm.saving).toBe(false)
	})

	it('says so when a restore fails, without telling the page or reloading', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [v(2), v(1)], modeSupported: true },
		})
		api.restoreVersion.mockRejectedValue(new Error('409'))
		const wrapper = mountModal()
		await flushPromises()

		await wrapper.findAll('[data-testid="version-row"]')[1].trigger('click')
		await wrapper.find('[data-testid="version-restore"]').trigger('click')
		await wrapper
			.find('[data-testid="restore-version-confirm"]')
			.trigger('click')
		await flushPromises()

		expect(api.restoreVersion).toHaveBeenCalledWith('dash-uuid', 1)
		expect(wrapper.vm.error).toBe('The version could not be restored.')
		expect(wrapper.emitted('restored')).toBeUndefined()
		expect(api.listVersions).toHaveBeenCalledTimes(1)
	})

	it('formats no date as empty and an unreadable one as itself', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [], modeSupported: true },
		})
		const wrapper = mountModal()
		await flushPromises()

		expect(wrapper.vm.formatDate('')).toBe('')
		expect(wrapper.vm.formatDate(null)).toBe('')
		expect(wrapper.vm.formatDate('yesterday')).toBe('yesterday')
		expect(wrapper.vm.formatDate('2026-09-21 10:00:00')).not.toBe(
			'2026-09-21 10:00:00',
		)
	})

	it('says so when versioning is not supported for the dashboard', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [], modeSupported: false },
		})
		const wrapper = mountModal()
		await flushPromises()
		expect(wrapper.find('[data-testid="version-unsupported"]').exists()).toBe(
			true,
		)
		expect(wrapper.find('[data-testid="version-save"]').exists()).toBe(false)
	})

	it('shows the error when the list cannot be read', async () => {
		api.listVersions.mockRejectedValue(
			Object.assign(new Error('x'), {
				response: { status: 403, data: { error: 'forbidden' } },
			}),
		)
		const wrapper = mountModal()
		await flushPromises()
		expect(wrapper.find('[data-testid="version-error"]').exists()).toBe(true)
	})

	it('reads the list again for another dashboard', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [], modeSupported: true },
		})
		const wrapper = mountModal()
		await flushPromises()
		await wrapper.setProps({ dashboardUuid: 'other-uuid' })
		await flushPromises()
		expect(api.listVersions).toHaveBeenLastCalledWith('other-uuid')
	})

	it('without versions offers only Save this version now, as a button, and Close (#3495)', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [], modeSupported: true },
		})
		const wrapper = mount(VersionsTab, {
			props: { dashboardUuid: 'dash-uuid', canView: true },
		})
		await flushPromises()
		expect(wrapper.text()).toContain('No versions saved yet.')
		expect(wrapper.find('[data-testid="version-view-selected"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="version-restore"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="version-save"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="version-close"]').exists()).toBe(true)
		expect(
			wrapper.find('[data-testid="version-save"]').attributes('variant'),
		).toBe('secondary')
	})

	it('previews a chosen older one and offers no restore for the newest (LpVersions)', async () => {
		api.listVersions.mockResolvedValue({
			data: {
				versions: [
					v(2, 'Widget News moved'),
					{ ...v(1), createdByName: 'Sanne de Vries' },
				],
				modeSupported: true,
			},
		})
		const wrapper = mountModal()
		await flushPromises()

		const rows = wrapper.findAll('[data-testid="version-row"]')
		expect(rows[1].text()).toContain('Sanne de Vries')
		expect(
			wrapper.find('[data-testid="version-restore"]').attributes('disabled'),
		).toBeDefined()
		expect(wrapper.find('[data-testid="version-preview"]').exists()).toBe(false)

		await rows[1].trigger('click')
		expect(wrapper.find('[data-testid="version-preview"]').exists()).toBe(true)
		expect(
			wrapper.find('[data-testid="version-restore"]').attributes('disabled'),
		).toBeUndefined()

		await wrapper.find('[data-testid="version-close"]').trigger('click')
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	// @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
	it('REQ-VERSUI-006: View per row and View this version ask the page to show that version', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [v(2), v(1)], modeSupported: true },
		})
		const wrapper = mount(VersionsTab, {
			props: { dashboardUuid: 'dash-uuid', canView: true },
		})
		await flushPromises()
		const rows = wrapper.findAll('[data-testid="version-row"]')
		await rows[1].find('[data-testid="version-view"]').trigger('click')
		expect(wrapper.emitted('view')[0]).toEqual([1])
		await rows[0].trigger('click')
		await wrapper.find('[data-testid="version-view-selected"]').trigger('click')
		expect(wrapper.emitted('view')[1]).toEqual([2])
		expect(mountModal().find('[data-testid="version-view"]').exists()).toBe(
			false,
		)
	})

	// Board LpVersions: Close, View this version and Restore this version are the dialog's footer.
	it('with actionsInFooter leaves the buttons to the host footer and tells it what to show', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [v(2), v(1)], modeSupported: true },
		})
		const wrapper = mount(VersionsTab, {
			props: {
				dashboardUuid: 'dash-uuid',
				canView: true,
				actionsInFooter: true,
			},
		})
		await flushPromises()
		expect(wrapper.find('.launchpad-versions__actions').exists()).toBe(false)
		expect(wrapper.find('[data-testid="version-close"]').exists()).toBe(false)
		expect(wrapper.emitted('footer').at(-1)).toEqual([
			{ count: 2, canViewSelected: false, canRestore: false },
		])

		const rows = wrapper.findAll('[data-testid="version-row"]')
		await rows[0].trigger('click')
		expect(wrapper.emitted('footer').at(-1)).toEqual([
			{ count: 2, canViewSelected: true, canRestore: false },
		])
		await rows[1].trigger('click')
		expect(wrapper.emitted('footer').at(-1)).toEqual([
			{ count: 2, canViewSelected: true, canRestore: true },
		])

		wrapper.vm.viewSelected()
		expect(wrapper.emitted('view').at(-1)).toEqual([1])
		wrapper.vm.restoreSelected()
		await flushPromises()
		expect(wrapper.vm.restoreTarget.versionNumber).toBe(1)
	})

	it('draws the sketch of six blocks LpVersions draws, one tinted for the change', async () => {
		api.listVersions.mockResolvedValue({
			data: {
				versions: [v(2, 'Widget News moved'), v(1)],
				modeSupported: true,
			},
		})
		const wrapper = mountModal()
		await flushPromises()
		await wrapper.findAll('[data-testid="version-row"]')[1].trigger('click')

		const thumb = wrapper.find(
			'[data-testid="version-preview"] .launchpad-versions__thumb',
		)
		expect(thumb.attributes('aria-hidden')).toBe('true')
		expect(thumb.findAll('.launchpad-versions__block')).toHaveLength(6)
		expect(thumb.findAll('.launchpad-versions__block--change')).toHaveLength(1)
	})
})

describe('VersionsTab strings in every shipped locale', () => {
	it('translates the intro, the column, the current marker and the preview (LpVersions, nl as drawn)', async () => {
		const { readFileSync, readdirSync } = await import('node:fs')
		const { join } = await import('node:path')
		const dir = join(__dirname, '../../../../../l10n')
		const keys = [
			'Every saved version of this dashboard. One version is published; newer work is a draft until you publish it. Restoring an older version makes a draft of it.',
			'Restoring makes a draft of it: colleagues see the published version until you publish. The current draft stays in this list.',
			'Goes live {when}',
			'Version of {date}',
			'What changed',
		]
		const locales = readdirSync(dir).filter(
			(f) => f.endsWith('.json') && !f.startsWith('.'),
		)
		expect(locales.length).toBeGreaterThan(30)
		for (const file of locales) {
			const translations = JSON.parse(
				readFileSync(join(dir, file), 'utf8'),
			).translations
			for (const key of keys) {
				expect(translations[key], `${file}: ${key}`).toBeTruthy()
			}
		}
		const nl = JSON.parse(
			readFileSync(join(dir, 'nl.json'), 'utf8'),
		).translations
		expect(nl['What changed']).toBe('Wat veranderde')
		expect(nl['Restore this version']).toBe('Deze versie terugzetten')
	})
})
