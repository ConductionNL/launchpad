/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for the placement-level methods of `Views.vue`: the render
 * key, widget lookup, tile projection, the widget context menu (edit through
 * the content editor or the style editor, remove, visibility rules, keyboard
 * move) and persisting a keyboard move with the placements it pushed, plus
 * the acknowledgement hooks.
 *
 * The methods run on a plain host object, as the sibling Views specs do, so
 * the grid, stores and modals are not mounted. The widget registry lookup and
 * the logger are doubled.
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const logged = []
vi.mock('../../utils/logger.js', () => ({
	logger: {
		error: (...args) => logged.push(args),
		warn: vi.fn(),
		info: vi.fn(),
		debug: vi.fn(),
	},
}))
const registry = {}
vi.mock('../../constants/widgetRegistry.js', async (importOriginal) => ({
	...(await importOriginal()),
	getWidgetTypeEntry: (type) => registry[type],
}))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

let Views
let useDashboardStore

/**
 * A host carrying the given state, with every Views method bound to it.
 *
 * @param {object} state Fields the methods read
 * @return {object} The host
 */
function makeHost(state = {}) {
	const host = {
		availableWidgets: [],
		widgetPlacements: [],
		movePanelOpen: false,
		movePanelPlacement: null,
		isVisibilityModalOpen: false,
		visibilityPlacementId: null,
		ackReportOpen: false,
		ackReportKey: null,
		...state,
	}
	for (const [name, fn] of Object.entries(Views.methods)) {
		if (!(name in state)) {
			host[name] = fn.bind(host)
		}
	}
	return host
}

beforeEach(async () => {
	setActivePinia(createPinia())
	vi.clearAllMocks()
	logged.length = 0
	for (const key of Object.keys(registry)) {
		delete registry[key]
	}
	Views = (await import('../Views.vue')).default
	;({ useDashboardStore } = await import('../../stores/dashboard.js'))
})

describe('Views placements', () => {
	it('keys a placement by its id as text', () => {
		expect(makeHost().placementItemKey({ id: 42, gridX: 3 })).toBe('42')
	})

	it('finds a registered widget by id, and nothing for an unknown one', () => {
		const host = makeHost({
			availableWidgets: [{ id: 'notes', title: 'Notes' }, { id: 'mail' }],
		})

		expect(host.getWidget('notes')).toEqual({ id: 'notes', title: 'Notes' })
		expect(host.getWidget('calendar')).toBeUndefined()
	})

	it('projects a custom tile placement into tile data, and nothing for other placements', () => {
		const host = makeHost()
		const tile = {
			id: 9,
			tileType: 'custom',
			tileTitle: 'Intranet',
			tileIcon: 'mdi-home',
			tileIconType: 'mdi',
			tileBackgroundColor: '#123456',
			tileTextColor: '#ffffff',
			tileLinkType: 'url',
			tileLinkValue: 'https://intranet.example.nl',
		}

		expect(host.isTilePlacement(tile)).toBe(true)
		expect(host.getTileData(tile)).toEqual({
			id: 9,
			title: 'Intranet',
			icon: 'mdi-home',
			iconType: 'mdi',
			backgroundColor: '#123456',
			textColor: '#ffffff',
			linkType: 'url',
			linkValue: 'https://intranet.example.nl',
			internalUrl: '',
		})
		expect(host.isTilePlacement({ id: 1, widgetId: 'notes' })).toBe(false)
		expect(host.getTileData({ id: 1, tileType: 'preset' })).toBeNull()
	})

	// lp-tile-label-langs, REQ-WTL-003: a seeded launcher tile's name arrives as a language map.
	it('draws a launcher tile whose title is a language map with its text, never the map', () => {
		const host = makeHost()
		const tile = {
			id: 12,
			widgetId: 'tile',
			tileType: 'custom',
			tileTitle: { en: 'Element', nl: 'Element' },
			tileLinkType: 'url',
			tileLinkValue: '/element/',
		}

		expect(host.getTileData(tile).title).toBe('Element')
		expect(
			host.getTileData({
				id: 13,
				widgetId: 'tile',
				content: { mode: 'link', title: { en: 'Wiki' } },
			}).title,
		).toBe('Wiki')
	})

	// @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	it('draws a link tile that keeps its fields in content as a launcher tile, from its content', () => {
		const host = makeHost()
		const tile = {
			id: 10,
			widgetId: 'tile',
			content: {
				mode: 'link',
				title: 'Wiki',
				icon: 'Web',
				iconType: 'mdi',
				backgroundColor: '#123456',
				textColor: '#ffffff',
				linkType: 'url',
				linkValue: 'https://w.test',
				internalUrl: 'http://wiki.intern',
			},
		}

		expect(host.isTilePlacement(tile)).toBe(true)
		expect(host.getTileData(tile)).toEqual({
			id: 10,
			title: 'Wiki',
			icon: 'Web',
			iconType: 'mdi',
			backgroundColor: '#123456',
			textColor: '#ffffff',
			linkType: 'url',
			linkValue: 'https://w.test',
			internalUrl: 'http://wiki.intern',
		})
		// An app-mode tile is drawn by its widget, not as a launcher tile.
		expect(
			host.isTilePlacement({
				id: 11,
				widgetId: 'tile',
				content: { mode: 'app', appId: 'files' },
			}),
		).toBe(false)
	})
})

describe('Views widget context menu', () => {
	it('hands a right click to the grid manager', () => {
		const grid = { onWidgetRightClick: vi.fn() }
		const event = new MouseEvent('contextmenu')
		const placement = { id: 1 }

		makeHost({ grid }).onWidgetRightClick(event, placement)

		expect(grid.onWidgetRightClick).toHaveBeenCalledWith(event, placement)
	})

	it('resolves a widget type only for a registered type with a form', () => {
		registry.label = { form: {} }
		registry['nc-widget'] = { form: null }
		const host = makeHost()

		expect(host.resolveWidgetType({ widgetId: 'label' })).toBe('label')
		expect(host.resolveWidgetType({ widgetId: 'nc-widget' })).toBeNull()
		expect(host.resolveWidgetType({ widgetId: 'unknown' })).toBeNull()
		expect(host.resolveWidgetType({ widgetId: '' })).toBeNull()
		expect(host.resolveWidgetType({ widgetId: 7 })).toBeNull()
		expect(host.resolveWidgetType(null)).toBeNull()
	})

	it('edits a registry widget in the content editor with its type set', () => {
		registry.label = { form: {} }
		const openCustomWidgetEdit = vi.fn()
		const openStyleEditor = vi.fn()
		const host = makeHost({ openCustomWidgetEdit, openStyleEditor })

		host.handleContextMenuEdit({ id: 3, widgetId: 'label' })

		expect(openCustomWidgetEdit).toHaveBeenCalledWith({
			id: 3,
			widgetId: 'label',
			type: 'label',
		})
		expect(openStyleEditor).not.toHaveBeenCalled()
	})

	it('edits a link tile in the tile form, not the widget window', () => {
		registry.tile = { form: {} }
		const openCustomWidgetEdit = vi.fn()
		const openTileEditorForEdit = vi.fn()
		const host = makeHost({ openCustomWidgetEdit, openTileEditorForEdit })
		const placement = {
			id: 6,
			widgetId: 'tile',
			content: {
				mode: 'link',
				title: 'Wiki',
				linkType: 'url',
				linkValue: 'https://wiki.example',
			},
		}

		host.handleContextMenuEdit(placement)

		expect(openTileEditorForEdit).toHaveBeenCalledWith(placement)
		expect(openCustomWidgetEdit).not.toHaveBeenCalled()
	})

	it("opens the title's own Configure title window, not the shared settings window (board LpTitleWidget)", () => {
		const openCustomWidgetEdit = vi.fn()
		const openStyleEditor = vi.fn()
		const openTitleWindow = vi.fn()
		const host = makeHost({
			openCustomWidgetEdit,
			openStyleEditor,
			openTitleWindow,
		})
		const placement = {
			id: 9,
			widgetId: 'title',
			content: { subline: 'greeting' },
		}

		host.handleContextMenuEdit(placement)

		expect(openTitleWindow).toHaveBeenCalledWith(placement)
		expect(openCustomWidgetEdit).not.toHaveBeenCalled()
		expect(openStyleEditor).not.toHaveBeenCalled()
	})

	it('applies the title window onto the stored content and closes it', async () => {
		const updateWidgetPlacement = vi.fn().mockResolvedValue()
		const closeTitleWindow = vi.fn()
		const host = makeHost({ updateWidgetPlacement, closeTitleWindow })
		host.titleWindow = {
			placement: {
				id: 9,
				widgetId: 'title',
				content: { ground: true, emblem: true, subline: 'greeting' },
			},
		}

		await host.applyTitleWindow({
			subline: 'none',
			greeting: true,
			showDate: true,
			showWeek: true,
		})

		expect(updateWidgetPlacement).toHaveBeenCalledWith(9, {
			content: {
				ground: true,
				emblem: true,
				subline: 'none',
				greeting: true,
				showDate: true,
				showWeek: true,
			},
		})
		expect(closeTitleWindow).toHaveBeenCalled()
	})

	it('edits any other widget in the style editor', () => {
		const openCustomWidgetEdit = vi.fn()
		const openStyleEditor = vi.fn()
		const host = makeHost({ openCustomWidgetEdit, openStyleEditor })
		const placement = { id: 4, widgetId: 'recommendations' }

		host.handleContextMenuEdit(placement)

		expect(openStyleEditor).toHaveBeenCalledWith(placement)
		expect(openCustomWidgetEdit).not.toHaveBeenCalled()
	})

	it('removes a placement by id, ignoring one without an id', async () => {
		const removeWidget = vi.fn().mockResolvedValue()
		const host = makeHost({ removeWidget })

		await host.handleContextMenuRemove({})
		await host.handleContextMenuRemove(null)
		expect(removeWidget).not.toHaveBeenCalled()

		await host.handleContextMenuRemove({ id: 5 })
		expect(removeWidget).toHaveBeenCalledWith(5)
		expect(logged).toEqual([])
	})

	it('logs a remove that fails instead of throwing', async () => {
		const failure = new Error('gone')
		const host = makeHost({ removeWidget: vi.fn().mockRejectedValue(failure) })

		await expect(
			host.handleContextMenuRemove({ id: 5 }),
		).resolves.toBeUndefined()

		expect(logged).toEqual([
			['[Views] Failed to remove widget via context menu:', failure],
		])
	})

	it('offers Remove for a compulsory widget only with full permission', () => {
		const compulsory = { id: 5, isCompulsory: 1 }
		const addOnly = makeHost({
			permissionLevel: 'add_only',
			grid: { state: { selectedWidget: compulsory } },
		})
		const full = makeHost({
			permissionLevel: 'full',
			grid: { state: { selectedWidget: compulsory } },
		})

		expect(Views.computed.contextMenuCanRemove.call(addOnly)).toBe(false)
		expect(Views.computed.contextMenuCanRemove.call(full)).toBe(true)
		expect(addOnly.isRemovablePlacement({ id: 6, isCompulsory: 0 })).toBe(true)
		expect(addOnly.isRemovablePlacement(null)).toBe(true)
	})

	it('opens and closes the visibility rules for a placement', () => {
		const host = makeHost()

		host.handleContextMenuVisibilityRules({})
		expect(host.isVisibilityModalOpen).toBe(false)

		host.handleContextMenuVisibilityRules({ id: 6 })
		expect([host.isVisibilityModalOpen, host.visibilityPlacementId]).toEqual([
			true,
			6,
		])

		host.closeVisibilityRules()
		expect([host.isVisibilityModalOpen, host.visibilityPlacementId]).toEqual([
			false,
			null,
		])
	})

	it('opens and closes the keyboard move panel for a placement', () => {
		const host = makeHost()
		const placement = { id: 7, gridX: 0 }

		host.handleContextMenuMove(undefined)
		expect(host.movePanelOpen).toBe(false)

		host.handleContextMenuMove(placement)
		expect([host.movePanelOpen, host.movePanelPlacement]).toEqual([
			true,
			placement,
		])

		host.closeMovePanel()
		expect([host.movePanelOpen, host.movePanelPlacement]).toEqual([false, null])
	})
})

describe('Views keyboard move', () => {
	const placements = [
		{ id: 1, gridX: 0, gridY: 0, gridWidth: 4, gridHeight: 2 },
		{ id: 2, gridX: 4, gridY: 0, gridWidth: 4, gridHeight: 2 },
		{ id: 3, gridX: 0, gridY: 2, gridWidth: 4, gridHeight: 2 },
	]

	it('writes the moved rectangle and the pushed placements in one update, and closes the panel', async () => {
		const updatePlacements = vi.fn().mockResolvedValue()
		const host = makeHost({
			widgetPlacements: placements,
			movePanelOpen: true,
			movePanelPlacement: placements[0],
			updatePlacements,
		})

		await host.handleMoveSave({
			gridX: 2,
			gridY: 1,
			gridWidth: 6,
			gridHeight: 3,
			pushed: [{ id: 3, gridY: 4 }],
		})

		expect(updatePlacements).toHaveBeenCalledWith([
			{ id: 1, gridX: 2, gridY: 1, gridWidth: 6, gridHeight: 3 },
			placements[1],
			{ id: 3, gridX: 0, gridY: 4, gridWidth: 4, gridHeight: 2 },
		])
		expect(updatePlacements.mock.calls[0][0][1]).toBe(placements[1])
		expect([host.movePanelOpen, host.movePanelPlacement]).toEqual([false, null])
	})

	it('accepts a move without pushed placements', async () => {
		const updatePlacements = vi.fn().mockResolvedValue()
		const host = makeHost({
			widgetPlacements: placements,
			movePanelPlacement: placements[1],
			updatePlacements,
		})

		await host.handleMoveSave({
			gridX: 8,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 2,
		})

		expect(updatePlacements.mock.calls[0][0][1]).toEqual({
			id: 2,
			gridX: 8,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 2,
		})
	})

	it('only closes the panel without a placement or a rectangle', async () => {
		const updatePlacements = vi.fn()
		for (const [placement, rect] of [
			[null, { gridX: 0 }],
			[placements[0], null],
		]) {
			const host = makeHost({
				widgetPlacements: placements,
				movePanelOpen: true,
				movePanelPlacement: placement,
				updatePlacements,
			})
			await host.handleMoveSave(rect)
			expect(host.movePanelOpen).toBe(false)
		}

		expect(updatePlacements).not.toHaveBeenCalled()
	})

	it('logs a move that cannot be saved', async () => {
		const failure = new Error('conflict')
		const host = makeHost({
			widgetPlacements: placements,
			movePanelPlacement: placements[0],
			updatePlacements: vi.fn().mockRejectedValue(failure),
		})

		await host.handleMoveSave({
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 2,
		})

		expect(logged).toEqual([
			['[Views] Failed to persist keyboard move:', failure],
		])
	})
})

describe('Views acknowledgements', () => {
	it('refreshes the outstanding acknowledgements after one is given', () => {
		const store = useDashboardStore()
		const fetch = vi
			.spyOn(store, 'fetchPendingAcknowledgements')
			.mockResolvedValue()

		makeHost().onWidgetAcknowledged()

		expect(fetch).toHaveBeenCalledTimes(1)
	})

	it('has no read-receipt report of its own (REQ-ACK-008)', () => {
		expect(makeHost().openAcknowledgementReport).toBeUndefined()
	})
})

describe('Views moves a tile into a tab (REQ-TABS-002)', () => {
	const tabs = {
		id: 31,
		widgetId: 'tabs',
		content: {
			title: 'Werk',
			tabs: [
				{ id: 'tab-1', title: 'Team', placements: [] },
				{ id: 'tab-2', title: 'Samenwerken', placements: [] },
			],
		},
	}

	it('writes the tile into the chosen tab and takes it off the dashboard', async () => {
		const written = []
		const host = makeHost({
			editingTile: { id: 7 },
			widgetPlacements: [{ id: 7, widgetId: 'tile', isCompulsory: 0 }, tabs],
			isRemovablePlacement: () => true,
			writeGroupContent: vi.fn(async (container, content) => {
				written.push([container.id, content])
				return true
			}),
			removeWidgetFromDashboard: vi.fn(async () => undefined),
			closeTileEditor: vi.fn(),
		})

		await host.moveTileIntoGroup({ groupId: '31:tab-2' }, { title: 'Files' })

		expect(written).toHaveLength(1)
		expect(written[0][0]).toBe(31)
		expect(written[0][1].tabs[1].placements).toHaveLength(1)
		expect(written[0][1].tabs[0].placements).toHaveLength(0)
		expect(host.removeWidgetFromDashboard).toHaveBeenCalledWith(7)
		expect(host.closeTileEditor).toHaveBeenCalled()
	})

	it('says so when the Tabs widget is gone', async () => {
		const { showError } = await import('@nextcloud/dialogs')
		const host = makeHost({
			editingTile: { id: 7 },
			widgetPlacements: [{ id: 7, widgetId: 'tile' }],
			isRemovablePlacement: () => true,
			writeGroupContent: vi.fn(),
		})

		await host.moveTileIntoGroup({ groupId: '31:tab-2' }, {})

		expect(host.writeGroupContent).not.toHaveBeenCalled()
		expect(showError).toHaveBeenCalled()
	})
})

// REQ-CONT-010 / REQ-TABS-006: Add widget here in a container or a tab.
describe('Add widget here', () => {
	it('opens the picker for the container, named after it', async () => {
		const openWidgetModal = vi.fn()
		const host = makeHost({ addTarget: null, openWidgetModal })
		await host.onAddChild({
			id: 7,
			widgetId: 'container',
			content: { title: 'Werk' },
		})
		expect(host.addTarget).toEqual({ ownerId: 7, tabKey: null, title: 'Werk' })
		expect(openWidgetModal).toHaveBeenCalledTimes(1)
	})

	it('names the open tab for a tabs widget', async () => {
		const host = makeHost({ addTarget: null, openWidgetModal: vi.fn() })
		await host.onAddChild(
			{
				id: 8,
				widgetId: 'tabs',
				content: {
					tabs: [
						{ id: 'a', title: 'Werk' },
						{ id: 'b', title: 'Samenwerken' },
					],
				},
			},
			{ tabKey: 'b' },
		)
		expect(host.addTarget).toEqual({
			ownerId: 8,
			tabKey: 'b',
			title: 'Samenwerken',
		})
	})

	it('a saved set-up form puts the widget into the holder in the draft, not on the page', async () => {
		const store = useDashboardStore()
		store.widgetPlacements = [
			{ id: 7, widgetId: 'container', content: { title: 'Werk' } },
		]
		const updateWidgetPlacement = vi
			.spyOn(store, 'updateWidgetPlacement')
			.mockResolvedValue(true)
		const addWidgetToDashboard = vi.fn()
		const host = makeHost({
			addTarget: { ownerId: 7, tabKey: null, title: 'Werk' },
			addWidgetToDashboard,
			closeCustomWidgetModal: vi.fn(),
		})
		await host.saveCustomWidget({
			type: 'label',
			content: { text: 'Hi' },
			chrome: { customTitle: 'Welkom' },
		})
		expect(addWidgetToDashboard).not.toHaveBeenCalled()
		expect(updateWidgetPlacement).toHaveBeenCalledTimes(1)
		const [id, patch] = updateWidgetPlacement.mock.calls[0]
		expect(id).toBe(7)
		expect(patch.content.title).toBe('Werk')
		expect(patch.content.placements).toHaveLength(1)
		expect(patch.content.placements[0]).toMatchObject({
			type: 'label',
			content: { text: 'Hi' },
			customTitle: 'Welkom',
			gridX: 0,
			gridY: 0,
		})
		expect(host.addTarget).toBe(null)
	})

	it('closing the picker or cancelling the form forgets the holder', () => {
		const host = makeHost({
			addTarget: { ownerId: 7 },
			pendingSpot: null,
			closeWidgetModal: vi.fn(),
			widgetDialogOpener: null,
		})
		host.onWidgetPickerClose()
		expect(host.addTarget).toBe(null)
		const other = makeHost({
			addTarget: { ownerId: 7 },
			customWidgetFromPicker: false,
			closeCustomWidgetModal: vi.fn(),
		})
		other.onCustomWidgetCancel()
		expect(other.addTarget).toBe(null)
	})

	it('Cancel in the form back to the picker keeps the holder', () => {
		const host = makeHost({
			addTarget: { ownerId: 7 },
			customWidgetFromPicker: true,
			customWidgetCancelPressed: true,
			closeCustomWidgetModal: vi.fn(),
			isWidgetModalOpen: false,
		})
		host.onCustomWidgetCancel()
		expect(host.isWidgetModalOpen).toBe(true)
		expect(host.addTarget).toEqual({ ownerId: 7 })
		// #3500: the picker comes back where it was left.
		expect(host.pickerResume).toBe(true)
	})

	it('the close button or Escape in the form closes everything and forgets the holder (#3500)', () => {
		const host = makeHost({
			addTarget: { ownerId: 7 },
			customWidgetFromPicker: true,
			customWidgetCancelPressed: false,
			closeCustomWidgetModal: vi.fn(),
			isWidgetModalOpen: false,
		})
		host.onCustomWidgetCancel()
		expect(host.isWidgetModalOpen).toBe(false)
		expect(host.addTarget).toBeNull()
	})

	it('Add widget from the toolbar opens afresh, not where it was left (#3500)', async () => {
		const host = makeHost({
			pickerResume: true,
			isWidgetModalOpen: false,
			enterEditMode: vi.fn().mockResolvedValue(true),
			loadDiscoveredApps: vi.fn(),
			loadCatalogueApps: vi.fn(),
		})
		await host.openWidgetModal()
		expect(host.isWidgetModalOpen).toBe(true)
		expect(host.pickerResume).toBe(false)
	})
})

describe('the picker for Add widget here', () => {
	it('says where the widget goes, and offers what a container can hold', () => {
		expect(
			Views.computed.addTargetLabel.call({ addTarget: { title: 'Werk' } }),
		).toBe('Add to: Werk')
		expect(
			Views.computed.addTargetLabel.call({ addTarget: { title: '' } }),
		).toBe('Add to: Container')
		const types = [{ type: 'label' }, { type: 'tile' }, { type: 'container' }]
		expect(
			Views.computed.childWidgetTypes
				.call({ customWidgetTypes: types })
				.map((entry) => entry.type),
		).toEqual(['label', 'container'])
	})
})
