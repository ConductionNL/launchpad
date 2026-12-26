/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A list that asked to be hidden when its register is not on this instance
 * is left out of the grid outside edit mode, after OpenRegister answered
 * 404 for its source; every other failure keeps the list on the page
 * (admin-templates REQ-TMPL-022). Asked the way the page asks: through the
 * page's own watcher, computed and probe, with the probe's HTTP call the
 * only thing replaced.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/router', async (importOriginal) => ({
	...(await importOriginal()),
	generateUrl: (path, vars) => path.replace(/\{(\w+)\}/g, (_m, k) => vars[k]),
}))
const { get } = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/axios', () => ({ default: { get } }))

let Views
let resetSourceAvailability

/**
 * @param {object[]} placements The dashboard's placements.
 * @param {boolean} isEditMode Whether the page is in edit mode.
 * @return {object} host with the real Views methods and computed.
 */
function makeHost(placements, isEditMode = false) {
	const host = {
		widgetPlacements: placements,
		isEditMode,
		unavailableSources: {},
		answeredSources: {},
	}
	for (const [name, fn] of Object.entries(Views.methods)) {
		host[name] = fn.bind(host)
	}
	Object.defineProperty(host, 'shownPlacements', {
		get: () => Views.computed.shownPlacements.call(host),
	})
	return host
}

const header = { id: 1, widgetId: 'header', content: { title: 'Mijn werkdag' } }
const cases = {
	id: 2,
	widgetId: 'object-list',
	content: { register: 'dossiq', schema: 'case', hideWhenUnavailable: true },
}
const tickets = {
	id: 3,
	widgetId: 'object-list',
	content: { register: 'pipelinq', schema: 'ticket', hideWhenUnavailable: true },
}
const plainList = {
	id: 4,
	widgetId: 'object-list',
	content: { register: 'pipelinq', schema: 'lead' },
}

function answer(register) {
	if (register === 'dossiq') {
		return Promise.resolve({ data: { results: [], total: 0 } })
	}
	if (register === 'pipelinq') {
		return Promise.reject({ response: { status: 404 } })
	}
	return Promise.reject({ response: { status: 500 } })
}

beforeEach(async () => {
	vi.clearAllMocks()
	get.mockImplementation((url) => answer(url.split('/')[5]))
	;({ resetSourceAvailability } =
		await import('../../services/sourceAvailability.js'))
	resetSourceAvailability()
	Views = (await import('../Views.vue')).default
})

describe('Views hides a list whose register is not here', () => {
	it('closes up the row: the KPI beside a hidden one takes its cell (widget-chrome measure, Leads)', async () => {
		const omgevingen = {
			id: 6,
			widgetId: 'stat',
			gridX: 0,
			gridY: 10,
			gridWidth: 6,
			gridHeight: 2,
			content: {
				source: { register: 'pipelinq', schema: 'ticket' },
				hideWhenUnavailable: true,
			},
		}
		const leads = {
			id: 7,
			widgetId: 'stat',
			gridX: 6,
			gridY: 10,
			gridWidth: 6,
			gridHeight: 2,
			content: { register: 'pipelinq', schema: 'lead' },
		}
		const host = makeHost([omgevingen, leads])
		await host.probeHideableSources()
		const shown = host.shownPlacements
		expect(shown.map((p) => [p.id, p.gridX, p.gridWidth])).toEqual([[7, 0, 12]])
		// The stored placement is not changed.
		expect(leads.gridX).toBe(6)
	})

	it('leaves out the list OpenRegister answered 404 for, and keeps the others', async () => {
		const host = makeHost([header, cases, tickets, plainList])
		expect(host.shownPlacements.map((p) => p.id)).toEqual([1, 2, 3, 4])

		await host.probeHideableSources()

		expect(host.shownPlacements.map((p) => p.id)).toEqual([1, 2, 4])
		// The list without the flag was not asked about: it renders as before.
		expect(get).toHaveBeenCalledTimes(2)
		expect(get).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/pipelinq/ticket',
			{ params: { _limit: 1 } },
		)
	})

	it('keeps every list in edit mode', async () => {
		const host = makeHost([header, cases, tickets], true)
		await host.probeHideableSources()
		expect(host.shownPlacements.map((p) => p.id)).toEqual([1, 2, 3])
	})

	it('keeps a list whose source could not be asked', async () => {
		const broken = {
			id: 5,
			widgetId: 'object-list',
			content: {
				register: 'learniq',
				schema: 'pupil',
				hideWhenUnavailable: true,
			},
		}
		const host = makeHost([header, broken])
		await host.probeHideableSources()
		expect(host.shownPlacements.map((p) => p.id)).toEqual([1, 5])
	})

	it('asks once per source, not once per list', async () => {
		const second = { ...tickets, id: 6 }
		const host = makeHost([tickets, second])
		await host.probeHideableSources()
		await host.probeHideableSources()
		expect(get).toHaveBeenCalledTimes(1)
		expect(host.shownPlacements).toEqual([])
	})
})

describe('Views holds a hideable widget until its source is answered', () => {
	it('keeps a hideable list in its placeholder until OpenRegister answered, then lets it read', async () => {
		const host = makeHost([header, cases, tickets, plainList])
		expect(host.awaitsSourceAnswer(cases)).toBe(true)
		expect(host.awaitsSourceAnswer(tickets)).toBe(true)
		expect(host.awaitsSourceAnswer(plainList)).toBe(false)
		expect(host.awaitsSourceAnswer(header)).toBe(false)

		await host.probeHideableSources()

		expect(host.awaitsSourceAnswer(cases)).toBe(false)
		expect(host.awaitsSourceAnswer(tickets)).toBe(false)
	})

	it('lets a list read when its source could not be asked', async () => {
		const broken = {
			id: 5,
			widgetId: 'object-list',
			content: {
				register: 'learniq',
				schema: 'pupil',
				hideWhenUnavailable: true,
			},
		}
		const host = makeHost([broken])
		await host.probeHideableSources()
		expect(host.awaitsSourceAnswer(broken)).toBe(false)
	})

	it('holds nothing in edit mode', () => {
		const host = makeHost([cases], true)
		expect(host.awaitsSourceAnswer(cases)).toBe(false)
	})
})

describe('Views follows one hideable list from the first render to the answer', () => {
	/**
	 * @return {object} a promise whose answer the test hands in later.
	 */
	function deferred() {
		let settle
		const promise = new Promise((resolve, reject) => {
			settle = { resolve, reject }
		})
		return { promise, ...settle }
	}

	// @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
	it('holds the list in its placeholder while dossiq is asked, then leaves it out on the 404', async () => {
		const pending = deferred()
		get.mockImplementation(() => pending.promise)
		const host = makeHost([header, cases])

		const probe = host.probeHideableSources()
		// Before the answer: the list is on the page only as a placeholder,
		// so neither its rows nor its error line can show.
		expect(host.shownPlacements.map((p) => p.id)).toEqual([1, 2])
		expect(host.awaitsSourceAnswer(cases)).toBe(true)

		pending.reject({ response: { status: 404 } })
		await probe

		// Once the answer is in, the list is gone; the header stays.
		expect(host.shownPlacements.map((p) => p.id)).toEqual([1])
		expect(get).toHaveBeenCalledTimes(1)
	})

	// @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
	it('shows the list once dossiq answers that it is here, with one question only', async () => {
		const pending = deferred()
		get.mockImplementation(() => pending.promise)
		const host = makeHost([header, cases])

		const probe = host.probeHideableSources()
		expect(host.awaitsSourceAnswer(cases)).toBe(true)

		pending.resolve({ data: { results: [], total: 0 } })
		await probe

		expect(host.awaitsSourceAnswer(cases)).toBe(false)
		expect(host.shownPlacements.map((p) => p.id)).toEqual([1, 2])
		await host.probeHideableSources()
		expect(get).toHaveBeenCalledTimes(1)
	})
})

describe('Views hides an app tile whose register is not here', () => {
	it('leaves out a stat that names its source under `source`, and keeps one whose source is here', async () => {
		// Mijn werkdag 4: one number per app, each reading its own register.
		const caseTile = {
			id: 5,
			widgetId: 'stat',
			content: {
				source: { register: 'dossiq', schema: 'case', metric: 'count' },
				hideWhenUnavailable: true,
			},
		}
		const ticketTile = {
			id: 6,
			widgetId: 'stat',
			content: {
				source: { register: 'pipelinq', schema: 'ticket', metric: 'count' },
				hideWhenUnavailable: true,
			},
		}
		const plainTile = {
			id: 7,
			widgetId: 'stat',
			content: {
				source: { register: 'pipelinq', schema: 'lead', metric: 'count' },
			},
		}
		const host = makeHost([header, caseTile, ticketTile, plainTile])

		await host.probeHideableSources()

		expect(host.shownPlacements.map((p) => p.id)).toEqual([1, 5, 7])
		expect(get).toHaveBeenCalledTimes(2)
	})
})

describe('Views never shows a placement with isVisible 0', () => {
	it('leaves it out in view mode and in edit mode, and keeps the rest', () => {
		const hidden = {
			id: 7,
			widgetId: 'files-favorites',
			isVisible: 0,
			content: {},
		}
		const shown = { ...header, isVisible: 1 }
		expect(makeHost([shown, hidden]).shownPlacements.map((p) => p.id)).toEqual([
			1,
		])
		expect(
			makeHost([shown, hidden], true).shownPlacements.map((p) => p.id),
		).toEqual([1])
	})
})
