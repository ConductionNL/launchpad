/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `VisibilityRulesModal.vue`.
 *
 * As of the conditional-visibility-editor change, this modal is a thin
 * CnDialog wrapper around `ConditionalVisibilityEditor` — all rule
 * list/add/edit/delete/preview behaviour is covered directly by
 * `ConditionalVisibilityEditor.spec.js` and `VisibilityRuleRow.spec.js`.
 * This file only covers the wrapper's own responsibilities: showing/hiding
 * on `open`, forwarding `placementId` / `availableGroups`, and re-emitting
 * the editor's `rule-added` / `rule-updated` / `rule-removed` events plus
 * its own `close`.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import VisibilityRulesModal from '../VisibilityRulesModal.vue'
import { api } from '../../services/api.js'

vi.mock('../../services/api.js', () => ({
	api: { getVisibilityGroups: vi.fn() },
}))

const ConditionalVisibilityEditorStub = {
	props: ['placementId', 'availableGroups', 'ruleMatch'],
	template: '<div class="editor-stub" :data-placement-id="placementId" />',
}

const stubs = {
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'kicker', 'size'],
		emits: ['closing', 'update:open'],
		template: '<div class="cn-dialog-stub"><slot /></div>',
	},
	ConditionalVisibilityEditor: ConditionalVisibilityEditorStub,
}

function mountModal(props = {}) {
	return mount(VisibilityRulesModal, {
		propsData: { open: true, placementId: 10, ...props },
		stubs,
	})
}

beforeEach(() => {
	globalThis.t = (_app, key) => key
	vi.clearAllMocks()
	api.getVisibilityGroups.mockResolvedValue({ data: { groups: [] } })
})

describe('VisibilityRulesModal', () => {
	it('does not render when closed', () => {
		const wrapper = mountModal({ open: false })
		expect(wrapper.find('.nc-modal-stub').exists()).toBe(false)
	})

	it('renders ConditionalVisibilityEditor with the placement id and available groups forwarded', () => {
		const wrapper = mountModal({
			placementId: 42,
			availableGroups: ['marketing'],
		})
		const editor = wrapper.findComponent(ConditionalVisibilityEditorStub)

		expect(editor.exists()).toBe(true)
		expect(editor.props('placementId')).toBe(42)
		expect(editor.props('availableGroups')).toEqual(['marketing'])
	})

	it('re-emits rule-added / rule-updated / rule-removed from the editor', () => {
		const wrapper = mountModal()
		const editor = wrapper.findComponent(ConditionalVisibilityEditorStub)

		editor.vm.$emit('ruleAdded')
		editor.vm.$emit('ruleUpdated')
		editor.vm.$emit('ruleRemoved')

		expect(wrapper.emitted('ruleAdded')).toBeTruthy()
		expect(wrapper.emitted('ruleUpdated')).toBeTruthy()
		expect(wrapper.emitted('ruleRemoved')).toBeTruthy()
	})

	it('offers the groups the visibility endpoint answers, also to a non-admin owner, when none are passed (launchpad#97)', async () => {
		const groups = [{ id: 'mkt', displayName: 'Marketing' }]
		api.getVisibilityGroups.mockResolvedValue({ data: { groups } })
		const wrapper = mountModal()
		await flushPromises()

		expect(api.getVisibilityGroups).toHaveBeenCalledTimes(1)
		expect(
			wrapper
				.findComponent(ConditionalVisibilityEditorStub)
				.props('availableGroups'),
		).toEqual(groups)
	})

	it('does not read the groups when a list is passed or the modal is closed', async () => {
		mountModal({ availableGroups: ['marketing'] })
		mountModal({ open: false })
		await flushPromises()

		expect(api.getVisibilityGroups).not.toHaveBeenCalled()
	})

	it('offers no groups when the list is refused', async () => {
		api.getVisibilityGroups.mockRejectedValue(new Error('403'))
		const wrapper = mountModal()
		await flushPromises()

		expect(
			wrapper
				.findComponent(ConditionalVisibilityEditorStub)
				.props('availableGroups'),
		).toEqual([])
	})
})

describe('VisibilityRulesModal — Who sees this widget?', () => {
	// @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility-editor/spec.md#requirement-the-rules-dialog-as-lpzichtbaarheid-draws-it-req-cvui-006
	it('is titled Who sees this widget? with the widget and the dashboard as the kicker', () => {
		const wrapper = mountModal({
			widgetTitle: 'News',
			dashboardName: 'Home',
			ruleMatch: 'all',
		})
		const shell = wrapper.findComponent({ name: 'CnDialog' })
		expect(shell.props('name')).toBe('Who sees this widget?')
		expect(shell.props('kicker')).toBe('News · Home')
		expect(
			wrapper
				.findComponent(ConditionalVisibilityEditorStub)
				.props('ruleMatch'),
		).toBe('all')
	})

	it('draws no header of its own: the dialog shell does (REVIEW-LAUNCHPAD 37)', () => {
		const wrapper = mountModal({
			widgetTitle: 'Nieuws',
			dashboardName: 'Intranet',
		})
		expect(wrapper.find('.visibility-rules__head').exists()).toBe(false)
		expect(wrapper.find('.launchpad-modal__kicker').exists()).toBe(false)
		expect(wrapper.find('.launchpad-modal__title').exists()).toBe(false)
	})

	it('closes when the shell closes or reports itself closed', async () => {
		const wrapper = mountModal()
		const shell = wrapper.findComponent({ name: 'CnDialog' })
		shell.vm.$emit('closing')
		shell.vm.$emit('update:open', true)
		shell.vm.$emit('update:open', false)
		expect(wrapper.emitted('close')).toHaveLength(2)
	})

	it('leaves the line out when neither name is known, and passes the saved mode on', async () => {
		const wrapper = mountModal()
		expect(wrapper.findComponent({ name: 'CnDialog' }).props('kicker')).toBe('')
		await wrapper
			.findComponent(ConditionalVisibilityEditorStub)
			.vm.$emit('ruleMatchChanged', 'all')
		expect(wrapper.emitted('ruleMatchChanged')).toEqual([['all']])
	})
})
