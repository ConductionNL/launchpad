/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The contract between launchpad's draft and the kit's real CnPageEditor
 * (REQ-EDIT-010): a move lands in the draft, the page the draft hands back is
 * not a second step, undo takes the move back, and a remove launchpad makes
 * itself is one undoable step.
 *
 * @spec openspec/changes/archive/2026-12-09-edit-mode-on-the-shared-page-editor/specs/dashboards/spec.md#requirement-edit-mode-runs-on-the-shared-page-editor-req-edit-010
 */

import CnPageEditor from '@conduction/nextcloud-vue/dist/esm/components/CnPageEditor/CnPageEditor.vue.js'
import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { defineComponent, h } from 'vue'
import { foldIntoDraft, toEditPage } from '../../services/editCanvas.js'

const GridStub = {
	name: 'CnDashboardGrid',
	props: ['layout'],
	emits: ['layoutChange'],
	render() {
		return h(
			'div',
			(this.layout || []).map((item) =>
				h(
					'div',
					{ key: item.id },
					this.$slots.widget ? this.$slots.widget({ item }) : [],
				),
			),
		)
	},
}

const Host = defineComponent({
	components: { CnPageEditor },
	data() {
		return {
			placements: [
				{
					id: 1,
					widgetId: 'tile',
					gridX: 0,
					gridY: 0,
					gridWidth: 2,
					gridHeight: 2,
					content: { title: 'Mail' },
					isCompulsory: 1,
				},
				{
					id: 2,
					widgetId: 'text',
					gridX: 2,
					gridY: 0,
					gridWidth: 4,
					gridHeight: 2,
					content: { text: 'Hi' },
					visibility: { groups: ['staff'] },
				},
			],
			history: null,
		}
	},
	computed: {
		page() {
			return toEditPage(
				this.placements.map((p) => ({ ...p, minHeight: 1 })),
				12,
			)
		},
	},
	methods: {
		onChange(page) {
			this.placements = foldIntoDraft(this.placements, page).placements
		},
	},
	render() {
		return h(
			CnPageEditor,
			{
				ref: 'editor',
				page: this.page,
				editing: true,
				embedded: true,
				hostAdds: true,
				hostHistory: true,
				bar: false,
				widgetMenu: false,
				includeRegistry: false,
				onChange: this.onChange,
				onHistory: (history) => {
					this.history = history
				},
			},
			{ widget: ({ item }) => h('span', { class: 'cell' }, String(item.id)) },
		)
	},
})

/**
 * @return {object} The mounted host.
 */
function mountHost() {
	return mount(Host, {
		global: {
			stubs: {
				CnDashboardGrid: GridStub,
				CnWidgetPicker: true,
				CnWidgetDropOutline: true,
				CnWidgetSettingsModal: true,
				CnRemoveWidgetDialog: true,
				CnPageLeaveDialog: true,
			},
		},
	})
}

describe('launchpad draft on the kit page editor', () => {
	it('draws no kit bar and no kit widget menu', () => {
		const wrapper = mountHost()
		expect(wrapper.find('[data-testid="cn-page-editor-bar"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="cn-page-editor-menu-2"]').exists()).toBe(
			false,
		)
		expect(wrapper.findAll('.cell')).toHaveLength(2)
	})

	it('a move is one step, folded into the draft with every other key kept; undo takes it back', async () => {
		const wrapper = mountHost()
		const editor = wrapper.findComponent(CnPageEditor)
		const layout = wrapper.vm.page.widgets.map((w) =>
			w.id === '2' || w.id === 2 ? { ...w, gridY: 3 } : w,
		)
		editor.findComponent(GridStub).vm.$emit('layoutChange', layout)
		await flushPromises()
		expect(wrapper.vm.placements[1]).toEqual({
			id: 2,
			widgetId: 'text',
			gridX: 2,
			gridY: 3,
			gridWidth: 4,
			gridHeight: 2,
			content: { text: 'Hi' },
			visibility: { groups: ['staff'] },
		})
		expect(wrapper.vm.history).toEqual({
			canUndo: true,
			canRedo: false,
			changes: 1,
		})

		editor.vm.undo()
		await flushPromises()
		expect(wrapper.vm.placements[1].gridY).toBe(0)
		expect(wrapper.vm.history).toEqual({
			canUndo: false,
			canRedo: true,
			changes: 0,
		})
	})

	it('a remove launchpad makes in its draft is one undoable step, and undo brings the placement back whole', async () => {
		const wrapper = mountHost()
		const removed = wrapper.vm.placements[1]
		wrapper.vm.placements = [wrapper.vm.placements[0]]
		await flushPromises()
		expect(wrapper.vm.history).toEqual({
			canUndo: true,
			canRedo: false,
			changes: 1,
		})

		wrapper.findComponent(CnPageEditor).vm.undo()
		await flushPromises()
		expect(wrapper.vm.placements).toHaveLength(2)
		expect({ ...wrapper.vm.placements[1], minHeight: undefined }).toEqual({
			...removed,
			minHeight: undefined,
		})
	})
})
