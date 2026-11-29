/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The workspace page's deep-link history (building the address, replacing
 * it at boot, pushing it on a switch, following the back button), the
 * default-dashboard preference from a row and from the config modal, the
 * active dashboard's source, the per-dashboard view-event debounce, the
 * tile search dimming and saving a tile or custom widget. Run against the
 * real Views methods and computeds on a stand-in host.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../../services/api.js'
import { useTileSearchStore } from '../../stores/tileSearch.js'
import { logger } from '../../utils/logger.js'

vi.mock('../../services/api.js', () => ({
	api: {
		getDashboardPath: vi.fn(),
		getDashboardByPath: vi.fn(),
		setDefaultDashboardPreference: vi.fn(),
		clearDefaultDashboardPreference: vi.fn(),
	},
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
	generateOcsUrl: (path) => `/ocs/v2.php${path}`,
	imagePath: (app, file) => `/${app}/img/${file}`,
	generateFilePath: (app, type, file) => `/${app}/${type}/${file}`,
	linkTo: (app, file) => `/${app}/${file}`,
}))
vi.mock('../../stores/tileSearch.js', () => ({
	useTileSearchStore: vi.fn(),
}))
vi.mock('../../utils/logger.js', () => ({
	logger: { debug: vi.fn(), info: vi.fn(), warn: vi.fn(), error: vi.fn() },
}))

let Views

/**
 * A host carrying the real Views methods.
 *
 * @param {object} state Data and overrides.
 * @return {object} the host.
 */
function makeHost(state = {}) {
	const host = { activeDashboard: null, defaultDashboardUuid: '', viewEventLastSent: {} }
	for (const [name, fn] of Object.entries(Views.methods)) {
		host[name] = fn.bind(host)
	}
	return Object.assign(host, state)
}

/**
 * Point the jsdom location at a path without navigating.
 *
 * @param {string} path The pathname.
 */
function at(path) {
	window.history.replaceState(null, '', path)
}

beforeEach(async () => {
	vi.clearAllMocks()
	at('/index.php/apps/launchpad')
	Views = (await import('../Views.vue')).default
})

afterEach(() => {
	vi.useRealTimers()
	vi.restoreAllMocks()
})

describe('Views deep-link history', () => {
	it('builds an address under the app prefix, adding the leading slash', () => {
		const host = makeHost()
		expect(host.buildDeepLinkUrl('team/hr')).toBe('/index.php/apps/launchpad/team/hr')
		expect(host.buildDeepLinkUrl('/team/hr')).toBe('/index.php/apps/launchpad/team/hr')
		expect(host.buildDeepLinkUrl('')).toBe('')
		expect(host.buildDeepLinkUrl(null)).toBe('')
	})

	it('pushes a history entry for a dashboard change only once the boot is over', () => {
		const handler = Views.watch['activeDashboard.uuid'].handler
		const host = makeHost({ openFilterSession: vi.fn(), recordViewEventAfterLoad: vi.fn(), recordViewEventDebounced: vi.fn(), pushUrlForActiveDashboard: vi.fn() })

		// The boot: no dashboard yet, the stored active one, then the deep-linked one.
		handler.call(host, 'u-b', null)
		handler.call(host, 'u-a', 'u-b')
		expect(host.pushUrlForActiveDashboard).not.toHaveBeenCalled()
		expect(host.recordViewEventAfterLoad.mock.calls).toEqual([['u-b'], ['u-a']])

		host.historyBooted = true
		handler.call(host, 'u-b', 'u-a')
		expect(host.pushUrlForActiveDashboard).toHaveBeenCalledTimes(1)
	})

	it('lets every filter session of the boot read the address, and no session after it', () => {
		const handler = Views.watch['activeDashboard.uuid'].handler
		const host = makeHost({ historyBooted: false, openFilterSession: vi.fn(), recordViewEventDebounced: vi.fn(), pushUrlForActiveDashboard: vi.fn() })

		// The boot: the stored active one, then the deep-linked one.
		handler.call(host, 'u-b', undefined)
		handler.call(host, 'u-a', 'u-b')
		expect(host.openFilterSession.mock.calls).toEqual([[true], [true]])

		host.historyBooted = true
		handler.call(host, 'u-b', 'u-a')
		expect(host.openFilterSession.mock.calls[2]).toEqual([false])
	})

	it('replaces the boot address with the injected deep link, unless it is already there', () => {
		const replace = vi.spyOn(window.history, 'replaceState')
		const host = makeHost({ injectedDeepLinkPath: 'team/hr', activeDashboard: { uuid: 'u-hr' } })

		host.replaceUrlFromInitialState()
		expect(replace).toHaveBeenCalledWith({ uuid: 'u-hr', source: 'launchpad-deeplink' }, '', '/index.php/apps/launchpad/team/hr')

		replace.mockClear()
		at('/index.php/apps/launchpad/team/hr/')
		replace.mockClear()
		host.replaceUrlFromInitialState()
		expect(replace).not.toHaveBeenCalled()

		makeHost({ injectedDeepLinkPath: '' }).replaceUrlFromInitialState()
		expect(replace).not.toHaveBeenCalled()
	})

	it('keeps the query and hash when it replaces the boot address', () => {
		const replace = vi.spyOn(window.history, 'replaceState')
		at('/index.php/apps/launchpad/?kiosk=1#top')

		makeHost({ injectedDeepLinkPath: 'team/hr', activeDashboard: { uuid: 'u-hr' } }).replaceUrlFromInitialState()

		expect(replace).toHaveBeenCalledWith(
			{ uuid: 'u-hr', source: 'launchpad-deeplink' },
			'',
			'/index.php/apps/launchpad/team/hr?kiosk=1#top',
		)
	})

	it('treats an address without the front controller as the deep link itself', async () => {
		const replace = vi.spyOn(window.history, 'replaceState')
		const push = vi.spyOn(window.history, 'pushState')
		api.getDashboardPath.mockResolvedValue({ data: { path: 'team/hr' } })
		at('/apps/launchpad/team/hr')
		replace.mockClear()
		const host = makeHost({ injectedDeepLinkPath: 'team/hr', activeDashboard: { uuid: 'u-hr' } })

		host.replaceUrlFromInitialState()
		await host.pushUrlForActiveDashboard()

		expect(replace).not.toHaveBeenCalled()
		expect(push).not.toHaveBeenCalled()
	})

	it('opens the dashboard a slug address names, not the stored active one', async () => {
		const switchDashboard = vi.fn()
		const dashboards = [{ id: 1, uuid: 'u-a' }, { id: 2, uuid: 'u-b' }]
		const host = makeHost({
			injectedActiveDashboardId: 'u-a',
			injectedDeepLinkPath: '/team/a',
			activeDashboard: { id: 2, uuid: 'u-b' },
			dashboards,
			switchDashboard,
		})

		await host.openDeepLinkedDashboard('/apps/launchpad/team/a/')
		expect(switchDashboard).toHaveBeenCalledWith(1)
	})

	it('keeps the stored dashboard for an address the server did not resolve', async () => {
		const switchDashboard = vi.fn()
		const state = {
			injectedActiveDashboardId: 'u-a',
			injectedDeepLinkPath: '/team/a',
			activeDashboard: { id: 2, uuid: 'u-b' },
			dashboards: [{ id: 1, uuid: 'u-a' }, { id: 2, uuid: 'u-b' }],
			switchDashboard,
		}

		await makeHost(state).openDeepLinkedDashboard('/index.php/apps/launchpad/dashboards/2')
		await makeHost(state).openDeepLinkedDashboard('/index.php/apps/launchpad')
		await makeHost({ ...state, activeDashboard: { id: 1, uuid: 'u-a' } })
			.openDeepLinkedDashboard('/index.php/apps/launchpad/team/a')
		expect(switchDashboard).not.toHaveBeenCalled()
	})

	it('logs instead of failing when the history refuses the replacement', () => {
		const error = new Error('refused')
		vi.spyOn(window.history, 'replaceState').mockImplementation(() => {
			throw error
		})

		makeHost({ injectedDeepLinkPath: 'x', activeDashboard: null }).replaceUrlFromInitialState()

		expect(logger.warn).toHaveBeenCalledWith('[Views] history.replaceState failed:', error)
	})

	it('writes the address of a dashboard the route opened over the one the server rendered', async () => {
		const replace = vi.spyOn(window.history, 'replaceState')
		const push = vi.spyOn(window.history, 'pushState')
		api.getDashboardPath.mockResolvedValue({ data: { path: '/linked' } })
		at('/index.php/apps/launchpad/other?f=x')
		replace.mockClear()
		const host = makeHost({
			injectedActiveDashboardId: 'u-other',
			activeDashboard: { id: 7, uuid: 'u-linked' },
		})

		await host.replaceUrlAfterBoot()

		expect(api.getDashboardPath).toHaveBeenCalledWith('u-linked')
		expect(replace).toHaveBeenCalledWith(
			{ uuid: 'u-linked', source: 'launchpad-deeplink' },
			'',
			'/index.php/apps/launchpad/linked?f=x',
		)
		expect(push).not.toHaveBeenCalled()
	})

	it('falls back to the id address after the boot when the dashboard has no path', async () => {
		const replace = vi.spyOn(window.history, 'replaceState')
		api.getDashboardPath.mockResolvedValue({ data: { path: '' } })
		at('/index.php/apps/launchpad/other')
		replace.mockClear()

		await makeHost({
			injectedActiveDashboardId: 'u-other',
			activeDashboard: { id: 7, uuid: 'u-linked' },
		}).replaceUrlAfterBoot()

		expect(replace).toHaveBeenCalledWith(
			{ uuid: 'u-linked', source: 'launchpad-deeplink' },
			'',
			'/index.php/apps/launchpad/dashboards/7',
		)
	})

	it('leaves the address alone after the boot when the server rendered the open dashboard', async () => {
		const replace = vi.spyOn(window.history, 'replaceState')
		replace.mockClear()

		await makeHost({
			injectedActiveDashboardId: 'u-a',
			activeDashboard: { id: 1, uuid: 'u-a' },
		}).replaceUrlAfterBoot()
		await makeHost({ injectedActiveDashboardId: 'u-a', activeDashboard: null }).replaceUrlAfterBoot()

		expect(api.getDashboardPath).not.toHaveBeenCalled()
		expect(replace).not.toHaveBeenCalled()
	})

	it('pushes the active dashboard\'s path, once, and nothing without a uuid or path', async () => {
		const push = vi.spyOn(window.history, 'pushState')
		api.getDashboardPath.mockResolvedValue({ data: { path: 'team/hr' } })
		const host = makeHost({ activeDashboard: { uuid: 'u-hr' } })

		await host.pushUrlForActiveDashboard()
		expect(api.getDashboardPath).toHaveBeenCalledWith('u-hr')
		expect(push).toHaveBeenCalledWith({ uuid: 'u-hr', source: 'launchpad-deeplink' }, '', '/index.php/apps/launchpad/team/hr')

		push.mockClear()
		at('/index.php/apps/launchpad/team/hr')
		await host.pushUrlForActiveDashboard()
		expect(push).not.toHaveBeenCalled()

		api.getDashboardPath.mockResolvedValue({ data: {} })
		at('/index.php/apps/launchpad')
		await host.pushUrlForActiveDashboard()
		expect(push).not.toHaveBeenCalled()

		api.getDashboardPath.mockClear()
		await makeHost({ activeDashboard: null }).pushUrlForActiveDashboard()
		expect(api.getDashboardPath).not.toHaveBeenCalled()
	})

	it('logs a failed path lookup', async () => {
		const error = new Error('down')
		api.getDashboardPath.mockRejectedValue(error)

		await makeHost({ activeDashboard: { uuid: 'u' } }).pushUrlForActiveDashboard()

		expect(logger.warn).toHaveBeenCalledWith('[Views] failed to push URL for active dashboard:', error)
	})

	it('follows the back button to the dashboard at the address, giving back the edit lock first', async () => {
		const order = []
		api.getDashboardByPath.mockResolvedValue({ data: { dashboard: { id: 0 } } })
		const host = makeHost({ activeDashboard: { uuid: 'u-now' } })
		host.dropEditLock = vi.fn(async () => order.push('drop'))
		host.switchDashboard = vi.fn(async (id) => order.push(`switch ${id}`))
		at('/index.php/apps/launchpad/team/hr/')

		await host.handleHistoryPopState({ state: { uuid: 'u-hr' } })

		expect(api.getDashboardByPath).toHaveBeenCalledWith('team/hr')
		expect(order).toEqual(['drop', 'switch 0'])
	})

	it('ignores a pop to the active dashboard, to the bare app address, or to an unknown path', async () => {
		const host = makeHost({ activeDashboard: { uuid: 'u-hr' } })
		host.dropEditLock = vi.fn()
		host.switchDashboard = vi.fn()

		at('/index.php/apps/launchpad/team/hr')
		await host.handleHistoryPopState({ state: { uuid: 'u-hr' } })
		at('/index.php/apps/launchpad/')
		await host.handleHistoryPopState({ state: null })
		at('/elsewhere/team')
		await host.handleHistoryPopState(undefined)
		expect(api.getDashboardByPath).not.toHaveBeenCalled()

		api.getDashboardByPath.mockResolvedValue({ data: { dashboard: null } })
		at('/index.php/apps/launchpad/gone')
		await host.handleHistoryPopState({ state: {} })
		expect(api.getDashboardByPath).toHaveBeenCalledWith('gone')
		expect(host.switchDashboard).not.toHaveBeenCalled()

		const error = new Error('down')
		api.getDashboardByPath.mockRejectedValue(error)
		await host.handleHistoryPopState({ state: {} })
		expect(logger.warn).toHaveBeenCalledWith('[Views] popstate path resolution failed:', error)
	})
})

describe('Views default-dashboard preference', () => {
	it('a row sets the default, and clears it when it already is the default', async () => {
		const host = makeHost()

		await host.onRowSetDefault({ uuid: 'u1' }, 'user')
		expect(api.setDefaultDashboardPreference).toHaveBeenCalledWith('u1')
		expect(host.defaultDashboardUuid).toBe('u1')

		await host.onRowSetDefault({ uuid: 'u1' }, 'user')
		expect(api.clearDefaultDashboardPreference).toHaveBeenCalledTimes(1)
		expect(host.defaultDashboardUuid).toBe('')

		await host.onRowSetDefault({}, 'user')
		expect(api.setDefaultDashboardPreference).toHaveBeenCalledTimes(1)
	})

	it('a failing row update keeps the old default and logs', async () => {
		const error = new Error('down')
		api.setDefaultDashboardPreference.mockRejectedValueOnce(error)
		const host = makeHost({ defaultDashboardUuid: 'old' })

		await host.onRowSetDefault({ uuid: 'u1' }, 'user')

		expect(host.defaultDashboardUuid).toBe('old')
		expect(logger.error).toHaveBeenCalledWith('[Views] Failed to update default-dashboard preference:', error)
	})

	it('the modal sets the default, clears only its own default, and ignores a missing uuid', async () => {
		const host = makeHost({ defaultDashboardUuid: 'other' })

		await host.onModalSetDefault({ uuid: 'u1', isDefault: false })
		expect(api.clearDefaultDashboardPreference).not.toHaveBeenCalled()
		expect(host.defaultDashboardUuid).toBe('other')

		await host.onModalSetDefault({ uuid: 'u1', isDefault: true })
		expect(api.setDefaultDashboardPreference).toHaveBeenCalledWith('u1')
		expect(host.defaultDashboardUuid).toBe('u1')

		await host.onModalSetDefault({ uuid: 'u1', isDefault: false })
		expect(api.clearDefaultDashboardPreference).toHaveBeenCalledTimes(1)
		expect(host.defaultDashboardUuid).toBe('')

		await host.onModalSetDefault({ uuid: '', isDefault: true })
		expect(api.setDefaultDashboardPreference).toHaveBeenCalledTimes(1)

		const error = new Error('down')
		api.setDefaultDashboardPreference.mockRejectedValueOnce(error)
		await host.onModalSetDefault({ uuid: 'u2', isDefault: true })
		expect(host.defaultDashboardUuid).toBe('')
		expect(logger.error).toHaveBeenCalledWith('[Views] Failed to update default-dashboard preference from modal:', error)
	})
})

describe('Views computeds', () => {
	it('resolves the active dashboard\'s source from the sidebar buckets, else from ownership', () => {
		const source = (state) => Views.computed.activeDashboardSource.call({
			userDashboards: [{ id: 1 }],
			defaultGroupDashboards: [{ id: 2 }],
			groupSharedDashboards: [{ id: 3 }],
			sharedWithMeDashboards: [{ id: 4 }],
			...state,
		})

		expect(source({ activeDashboard: { id: 1 } })).toBe('user')
		expect(source({ activeDashboard: { id: 2 } })).toBe('default')
		expect(source({ activeDashboard: { id: 3 } })).toBe('group')
		expect(source({ activeDashboard: { id: 4 } })).toBe('shared')
		expect(source({ activeDashboard: { id: 5, isOwner: false } })).toBe('group')
		expect(source({ activeDashboard: { id: 5 } })).toBe('user')
		expect(source({ activeDashboard: null, userDashboards: undefined })).toBe('user')
	})

	it('dims tiles the search does not match, but never the search widget itself', () => {
		const isDimmed = vi.fn((id) => id === 7)
		useTileSearchStore.mockReturnValue({ isDimmed })
		const dimmed = Views.computed.isTileDimmed.call({})

		expect(dimmed({ id: 7, widgetId: 'tile-1' })).toBe(true)
		expect(dimmed({ id: 8, widgetId: 'tile-2' })).toBe(false)
		expect(dimmed({ id: 7, widgetId: 'search' })).toBe(false)
		expect(isDimmed).toHaveBeenCalledTimes(2)
	})
})

describe('Views view events', () => {
	it('records a dashboard view at most once a second per dashboard', () => {
		vi.useFakeTimers()
		vi.setSystemTime(new Date('2026-01-01T10:00:00Z'))
		const host = makeHost({ recordViewEvent: vi.fn() })

		host.recordViewEventDebounced('a')
		host.recordViewEventDebounced('a')
		host.recordViewEventDebounced('b')
		expect(host.recordViewEvent.mock.calls).toEqual([['a'], ['b']])

		vi.advanceTimersByTime(999)
		host.recordViewEventDebounced('a')
		expect(host.recordViewEvent).toHaveBeenCalledTimes(2)

		vi.advanceTimersByTime(1)
		host.recordViewEventDebounced('a')
		expect(host.recordViewEvent.mock.calls).toEqual([['a'], ['b'], ['a']])

		host.recordViewEventDebounced('')
		expect(host.recordViewEvent).toHaveBeenCalledTimes(3)
	})

	it('sends no view-event while the administrator switched analytics off', () => {
		const input = document.createElement('input')
		input.type = 'hidden'
		input.id = 'initial-state-launchpad-analyticsEnabled'
		input.value = btoa(JSON.stringify(false))
		document.body.appendChild(input)
		try {
			const host = makeHost({ recordViewEvent: vi.fn() })
			host.recordViewEventDebounced('a')
			expect(host.recordViewEvent).not.toHaveBeenCalled()
		} finally {
			input.remove()
		}
	})

	it('sends one view-event across two tabs of the same dashboard, holding the lock a second', async () => {
		vi.useFakeTimers()
		const held = new Set()
		const locks = {
			request: vi.fn(async (name, options, callback) => {
				if (held.has(name)) {
					return callback(null)
				}
				held.add(name)
				try {
					return await callback({ name })
				} finally {
					held.delete(name)
				}
			}),
		}
		vi.stubGlobal('navigator', { locks })
		const recordViewEvent = vi.fn()
		const first = makeHost({ recordViewEvent })
		const second = makeHost({ recordViewEvent })

		first.recordViewEventDebounced('a')
		second.recordViewEventDebounced('a')
		second.recordViewEventDebounced('b')
		await vi.advanceTimersByTimeAsync(0)
		expect(recordViewEvent.mock.calls).toEqual([['a'], ['b']])
		expect(locks.request).toHaveBeenCalledWith('launchpad-view-event:a', { ifAvailable: true }, expect.any(Function))

		await vi.advanceTimersByTimeAsync(1000)
		makeHost({ recordViewEvent }).recordViewEventDebounced('a')
		await vi.advanceTimersByTimeAsync(0)
		expect(recordViewEvent.mock.calls).toEqual([['a'], ['b'], ['a']])
		vi.unstubAllGlobals()
	})

	it('sends anyway when the lock request fails', async () => {
		vi.stubGlobal('navigator', { locks: { request: vi.fn().mockRejectedValue(new Error('SecurityError')) } })
		const host = makeHost({ recordViewEvent: vi.fn() })

		host.recordViewEventDebounced('a')
		await Promise.resolve()
		await Promise.resolve()

		expect(host.recordViewEvent).toHaveBeenCalledWith('a')
		vi.unstubAllGlobals()
	})
})

describe('Views saving tiles and custom widgets', () => {
	const tile = {
		title: 'Mail',
		icon: 'mail',
		iconType: 'mdi',
		backgroundColor: '#000',
		textColor: '#fff',
		linkType: 'url',
		linkValue: 'https://example.org',
	}

	it('updates the edited tile with its fields and the health-ping defaults', async () => {
		const host = makeHost({ editingTile: { id: 5 }, updateWidgetPlacement: vi.fn(), closeTileEditor: vi.fn() })

		await host.saveTile(tile)

		expect(host.updateWidgetPlacement).toHaveBeenCalledWith(5, {
			tileTitle: 'Mail',
			tileIcon: 'mail',
			tileIconType: 'mdi',
			tileBackgroundColor: '#000',
			tileTextColor: '#fff',
			tileLinkType: 'url',
			tileLinkValue: 'https://example.org',
			content: { healthPingEnabled: false, healthUrl: '', expectedStatus: 200, pingInterval: 60, internalUrl: '', mode: 'link', textColour: 'white' },
		})
		expect(host.closeTileEditor).toHaveBeenCalledTimes(1)
	})

	// @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	it('adds a new link tile as a tile widget with its fields and the health ping in content', async () => {
		const host = makeHost({
			editingTile: null,
			addWidgetToDashboard: vi.fn(async () => ({ id: 9 })),
			addTileToDashboard: vi.fn(),
			updateWidgetPlacement: vi.fn(),
			closeTileEditor: vi.fn(),
		})

		await host.saveTile(tile)
		expect(host.addWidgetToDashboard).toHaveBeenCalledWith({
			type: 'tile',
			content: { healthPingEnabled: false, healthUrl: '', expectedStatus: 200, pingInterval: 60, internalUrl: '', mode: 'link', textColour: 'white', ...tile },
		}, { w: 2, h: 2 })
		expect(host.addTileToDashboard).not.toHaveBeenCalled()
		expect(host.updateWidgetPlacement).not.toHaveBeenCalled()

		await host.saveTile({ ...tile, healthPingEnabled: true, healthUrl: '/status', expectedStatus: 204, pingInterval: 30 })
		expect(host.addWidgetToDashboard.mock.calls[1][0].content).toMatchObject({ healthPingEnabled: true, healthUrl: '/status', expectedStatus: 204, pingInterval: 30, linkValue: 'https://example.org' })
		expect(host.closeTileEditor).toHaveBeenCalledTimes(2)
	})

	// @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	it('adds a new link tile with an office-network address in its content (launcher-tile-internal-address)', async () => {
		const host = makeHost({
			editingTile: null,
			addWidgetToDashboard: vi.fn(async () => ({ id: 9 })),
			updateWidgetPlacement: vi.fn(),
			closeTileEditor: vi.fn(),
		})

		await host.saveTile({ ...tile, internalUrl: 'http://zaken.intern' })
		expect(host.addWidgetToDashboard.mock.calls[0][0].content).toMatchObject({ internalUrl: 'http://zaken.intern', title: 'Mail' })
	})

	// @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	it('keeps the tile editor open when the new link tile could not be added', async () => {
		const host = makeHost({ editingTile: null, addWidgetToDashboard: vi.fn(async () => undefined), closeTileEditor: vi.fn() })

		await host.saveTile(tile)

		expect(host.closeTileEditor).not.toHaveBeenCalled()
		expect(logger.error).toHaveBeenCalledWith('[Views] Failed to save tile:', expect.any(Error))
	})

	// @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	it('adds a remote-desktop tile as a tile widget too, its launch settings in content', async () => {
		const host = makeHost({
			editingTile: null,
			addWidgetToDashboard: vi.fn(async () => ({ id: 9 })),
			addTileToDashboard: vi.fn(),
			updateWidgetPlacement: vi.fn(),
			closeTileEditor: vi.fn(),
		})

		await host.saveTile({ ...tile, linkType: 'remote-desktop', linkValue: '', remoteMode: 'gateway', remoteUrl: 'https://desktop.gemeente.nl/' })

		expect(host.addTileToDashboard).not.toHaveBeenCalled()
		const [payload] = host.addWidgetToDashboard.mock.calls[0]
		expect(payload.type).toBe('tile')
		expect(payload.content).toMatchObject({ linkType: 'remote-desktop', remote: { mode: 'gateway', url: 'https://desktop.gemeente.nl/' } })
	})

	// @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	it('saves an edited link tile that keeps its fields in content into its content only', async () => {
		const placement = { id: 12, widgetId: 'tile', content: { mode: 'link', title: 'Old', linkType: 'url', linkValue: 'https://old.test', pinned: true, countSource: { register: 'r' } } }
		const host = makeHost({ editingTile: { id: 12 }, widgetPlacements: [placement], updateWidgetPlacement: vi.fn(), closeTileEditor: vi.fn() })

		await host.saveTile({ ...tile, pinned: true })

		expect(host.updateWidgetPlacement).toHaveBeenCalledTimes(1)
		const [id, patch] = host.updateWidgetPlacement.mock.calls[0]
		expect(id).toBe(12)
		expect(Object.keys(patch)).toEqual(['content'])
		expect(patch.content).toMatchObject({ ...tile, mode: 'link', pinned: true, countSource: { register: 'r' } })
	})

	it('keeps the tile editor open and logs when saving fails', async () => {
		const error = new Error('down')
		const host = makeHost({ editingTile: { id: 5 }, updateWidgetPlacement: vi.fn().mockRejectedValue(error), closeTileEditor: vi.fn() })

		await host.saveTile(tile)

		expect(host.closeTileEditor).not.toHaveBeenCalled()
		expect(logger.error).toHaveBeenCalledWith('[Views] Failed to save tile:', error)
	})

	it('updates an edited custom widget\'s content, or creates one and then patches its chrome', async () => {
		const editing = makeHost({
			customWidgetEditing: { id: 3, styleConfig: {} },
			updateWidgetPlacement: vi.fn(),
			addWidgetToDashboard: vi.fn(),
			closeCustomWidgetModal: vi.fn(),
		})
		await editing.saveCustomWidget({ type: 'text', content: { text: 'Hi' } })
		expect(editing.updateWidgetPlacement).toHaveBeenCalledWith(3, expect.objectContaining({ content: { text: 'Hi' } }))
		expect(editing.addWidgetToDashboard).not.toHaveBeenCalled()
		expect(editing.closeCustomWidgetModal).toHaveBeenCalledTimes(1)

		const creating = makeHost({
			customWidgetEditing: null,
			updateWidgetPlacement: vi.fn(),
			addWidgetToDashboard: vi.fn(async () => ({ id: 11, styleConfig: {} })),
			closeCustomWidgetModal: vi.fn(),
		})
		await creating.saveCustomWidget({ type: 'text', content: { text: 'Hi' } })
		expect(creating.addWidgetToDashboard).toHaveBeenCalledWith({ type: 'text', content: { text: 'Hi' } }, null)
		expect(creating.updateWidgetPlacement).toHaveBeenCalledWith(11, expect.any(Object))
		expect(creating.updateWidgetPlacement.mock.calls[0][1]).not.toHaveProperty('content')
		expect(creating.closeCustomWidgetModal).toHaveBeenCalledTimes(1)
	})

	it('starts a new header at the full grid width and as tall as its preset', async () => {
		const host = makeHost({
			activeDashboard: { id: 1, gridColumns: 12 },
			customWidgetEditing: null,
			updateWidgetPlacement: vi.fn(),
			addWidgetToDashboard: vi.fn(async () => ({ id: 12, styleConfig: {} })),
			closeCustomWidgetModal: vi.fn(),
		})
		await host.saveCustomWidget({ type: 'header', content: { title: 'Hi', height: 'large' } })
		expect(host.addWidgetToDashboard).toHaveBeenCalledWith(
			{ type: 'header', content: { title: 'Hi', height: 'large' } },
			// 320 px over 68 px rows (REQ-GRID-012) needs 5 rows.
			{ w: 12, h: 5 },
		)
	})

	it('skips the chrome patch when nothing was created, and logs a failed save', async () => {
		const host = makeHost({
			customWidgetEditing: null,
			updateWidgetPlacement: vi.fn(),
			addWidgetToDashboard: vi.fn(async () => null),
			closeCustomWidgetModal: vi.fn(),
		})
		await host.saveCustomWidget({ type: 'text', content: {} })
		expect(host.updateWidgetPlacement).not.toHaveBeenCalled()
		expect(host.closeCustomWidgetModal).toHaveBeenCalledTimes(1)

		const error = new Error('down')
		host.addWidgetToDashboard = vi.fn().mockRejectedValue(error)
		await host.saveCustomWidget({ type: 'text', content: {} })
		expect(host.closeCustomWidgetModal).toHaveBeenCalledTimes(1)
		expect(logger.error).toHaveBeenCalledWith('[Views] Failed to save custom widget:', error)
	})
})
