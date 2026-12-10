/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Edit mode runs on the kit's page editor (REQ-EDIT-010): launchpad keeps its
 * bar and widget menu, the editor's changes land in the draft only, and undo
 * and redo on the bar reach the editor.
 *
 * @spec openspec/changes/archive/2026-12-09-edit-mode-on-the-shared-page-editor/specs/dashboards/spec.md#requirement-edit-mode-runs-on-the-shared-page-editor-req-edit-010
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { toEditPage } from '../../services/editCanvas.js'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn(), showInfo: vi.fn(), showLoading: vi.fn() }))

let Views

beforeEach(async () => {
	Views = (await import('../Views.vue')).default
})

const tile = { id: 1, widgetId: 'tile', tileType: 'custom', gridX: 0, gridY: 0, gridWidth: 2, gridHeight: 2, content: { title: 'Mail' }, isCompulsory: 1 }
const text = { id: 2, widgetId: 'text', gridX: 2, gridY: 0, gridWidth: 4, gridHeight: 2, content: { text: 'Hi' } }

/**
 * @param {object} extra Fields of the fake component.
 * @return {object} A host `this` for the computed and methods under test.
 */
function host(extra = {}) {
	const vm = {
		isEditMode: true,
		activeDashboard: { name: 'Team', gridColumns: 12 },
		widgetPlacements: [tile, text],
		gridLayout: [tile, text],
		fillsHeight: false,
		packsCardsUp: false,
		dashboardColumnOpts: { columnMax: 12 },
		placementItemKey: (p) => String(p.id),
		placementItemLabel: () => '',
		isRemovablePlacement: (p) => !p.isCompulsory,
		updatePlacements: vi.fn(),
		onEditPageChange: vi.fn(),
		onEditHistory: vi.fn(),
		...extra,
	}
	vm.placementOf = (cell) => Views.methods.placementOf.call(vm, cell)
	vm.editPage = toEditPage(vm.gridLayout, 12)
	return vm
}

describe('Views edit mode on CnPageEditor', () => {
	it('binds the read view as the plain grid, with launchpad\'s look', () => {
		const vm = host({ isEditMode: false })
		const bindings = Views.computed.gridBindings.call(vm)
		expect(bindings).toMatchObject({ layout: [tile, text], editable: false, columns: 12, cellHeight: 68, margin: 8, float: true })
		expect(Views.computed.gridListeners.call(vm)).toEqual({})
	})

	it('binds edit mode as the embedded editor with launchpad\'s bar, menu and add flows', () => {
		const vm = host()
		const bindings = Views.computed.gridBindings.call(vm)
		expect(bindings).toMatchObject({
			editing: true,
			embedded: true,
			hostAdds: true,
			hostHistory: true,
			bar: false,
			widgetMenu: false,
			includeRegistry: false,
			cellHeight: 68,
			pageName: 'Team',
			gridProps: { margin: 8, float: true, cellHeightCssVar: '--launchpad-cell-height' },
		})
		expect(bindings.page.widgets.map((w) => w.type)).toEqual(['tile', 'text'])
		expect(Views.computed.gridListeners.call(vm)).toEqual({
			change: vm.onEditPageChange,
			history: vm.onEditHistory,
			contextmenu: vm.onEditorCellContextMenu,
		})
	})

	it('lets the editor remove only what launchpad lets go (a compulsory tile stays)', () => {
		const { canRemove } = Views.computed.gridBindings.call(host())
		const [tileCell, textCell] = toEditPage([tile, text]).widgets
		expect(canRemove(tileCell)).toBe(false)
		expect(canRemove(textCell)).toBe(true)
	})

	it('draws the placement behind an editor cell, and the cell itself in the read view', () => {
		const cell = toEditPage([tile, text]).widgets[1]
		expect(Views.methods.placementOf.call(host(), cell)).toBe(text)
		expect(Views.methods.placementOf.call(host({ isEditMode: false }), text)).toBe(text)
	})

	it('a move lands in the draft as geometry only', () => {
		const vm = host()
		const page = toEditPage([tile, text])
		page.widgets[1].gridY = 3
		Views.methods.onEditPageChange.call(vm, page)
		expect(vm.updatePlacements).toHaveBeenCalledWith([tile, { ...text, gridY: 3 }])
	})

	it('writes nothing for a page that changes nothing, or outside edit mode', () => {
		const vm = host()
		Views.methods.onEditPageChange.call(vm, toEditPage([tile, text]))
		const outside = host({ isEditMode: false })
		const page = toEditPage([tile, text])
		page.widgets[0].gridX = 4
		Views.methods.onEditPageChange.call(outside, page)
		expect(vm.updatePlacements).not.toHaveBeenCalled()
		expect(outside.updatePlacements).not.toHaveBeenCalled()
	})

	it('undo and redo on the bar reach the editor, and its history drives the buttons', () => {
		const editor = { undo: vi.fn(), redo: vi.fn() }
		const vm = { $refs: { dashboardGrid: editor }, editHistory: null }
		Views.methods.editUndo.call(vm)
		Views.methods.editRedo.call(vm)
		Views.methods.onEditHistory.call(vm, { canUndo: true, canRedo: false, changes: 1 })
		expect(editor.undo).toHaveBeenCalledOnce()
		expect(editor.redo).toHaveBeenCalledOnce()
		expect(vm.editHistory).toEqual({ canUndo: true, canRedo: false, changes: 1 })
	})

	it('undo and redo do nothing while the read grid is shown', () => {
		const vm = { $refs: { dashboardGrid: {} } }
		expect(() => Views.methods.editUndo.call(vm)).not.toThrow()
		expect(() => Views.methods.editRedo.call(vm)).not.toThrow()
	})
})

describe('Views editor cell context menu (REQ-GRID-KBD-002)', () => {
	function editorCell() {
		const cell = document.createElement('div')
		cell.className = 'cn-page-editor__cell'
		const item = document.createElement('div')
		item.className = 'launchpad-grid-item'
		cell.appendChild(item)
		document.body.appendChild(cell)
		return { cell, item }
	}

	it('hands a contextmenu dispatched on the editor cell down to the launchpad cell, at the same point', () => {
		const { cell, item } = editorCell()
		const received = []
		item.addEventListener('contextmenu', (e) => received.push(e))
		const event = new MouseEvent('contextmenu', { bubbles: true, cancelable: true, clientX: 40, clientY: 60 })
		Object.defineProperty(event, 'target', { value: cell })
		Views.methods.onEditorCellContextMenu.call({}, event)
		expect(received).toHaveLength(1)
		expect(received[0].clientX).toBe(40)
		expect(received[0].clientY).toBe(60)
		expect(event.defaultPrevented).toBe(true)
		cell.remove()
	})

	it('leaves a right-click that already came from inside the launchpad cell alone', () => {
		const { cell, item } = editorCell()
		const inner = document.createElement('span')
		item.appendChild(inner)
		const received = []
		item.addEventListener('contextmenu', (e) => received.push(e))
		const event = new MouseEvent('contextmenu', { bubbles: true, cancelable: true })
		Object.defineProperty(event, 'target', { value: inner })
		Views.methods.onEditorCellContextMenu.call({}, event)
		expect(received).toHaveLength(0)
		expect(event.defaultPrevented).toBe(false)
		cell.remove()
	})
})
