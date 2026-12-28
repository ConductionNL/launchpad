/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TodayFirstWidget: the hero a start page opens with. The feed and the
 * counts are given; here the screen is read.
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	translate: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) => vars[k] ?? `{${k}}`),
	getCanonicalLocale: () => 'en-GB',
}))
vi.mock('@nextcloud/auth', async (importOriginal) => ({
	...(await importOriginal()),
	getCurrentUser: () => ({ uid: 'noor', displayName: 'Noor de Vries' }),
}))
vi.mock('@nextcloud/router', async (importOriginal) => ({
	...(await importOriginal()),
	generateUrl: (path) => `/index.php${path}`,
	imagePath: (app, file) => `/custom_apps/${app}/img/${file}`,
}))
vi.mock('../../../../utils/logger.js', () => ({ logger: { error: vi.fn() } }))

const loadAttentionFeed = vi.fn()
vi.mock('../../../../services/attentionFeed.js', async (importOriginal) => {
	const actual = await importOriginal()
	return {
		loadAttentionFeed: (...args) => loadAttentionFeed(...args),
		expandToRecords: (items) => items,
		whenDate: actual.whenDate,
		orderByWhen: actual.orderByWhen,
		orderFirst: actual.orderFirst,
	}
})

const resolveTileCount = vi.fn()
const forgetTileCounts = vi.fn()
vi.mock('../../../../services/tileCount.js', () => ({
	resolveTileCount: (...args) => resolveTileCount(...args),
	forgetTileCounts: (...args) => forgetTileCounts(...args),
}))

// The hex grid is nextcloud-vue's; here only what the banner hands it is checked.
vi.mock('@conduction/nextcloud-vue', async (importOriginal) => {
	const { h } = await import('vue')
	return {
		...(await importOriginal()),
		CnHexWaveBackground: {
			name: 'CnHexWaveBackground',
			props: ['cell', 'originX', 'originY', 'emblem'],
			render() {
				return h('div', { 'aria-hidden': 'true' })
			},
		},
	}
})

import TodayFirstWidget, { heroActions } from '../TodayFirstWidget.vue'

const NOW = new Date(2026, 11, 12, 8, 30)

const CONTENT = {
	showDate: true,
	summary: {
		text: 'You have {tasks} and {mail}.',
		counts: [
			{
				name: 'tasks',
				register: 'tasks',
				schema: 'nc-task',
				one: '{n} open task',
				other: '{n} open tasks',
			},
			{
				name: 'mail',
				type: 'nc-widget',
				widgetId: 'mail-unread',
				limit: 30,
				one: '{n} unread mail',
				other: '{n} unread mails',
			},
		],
	},
	actions: [
		{ label: 'My calendar', href: '/apps/calendar/', variant: 'secondary' },
		{ label: 'My cases', href: '/apps/dossiq/', variant: 'primary' },
	],
	firstTitle: 'First today',
	limit: 2,
	order: 'when',
	whenField: 'start',
	sources: [{ id: 'meetings' }],
}

function row(key, title, severity, record = null, reason = '') {
	return { key, title, severity, href: `/index.php/apps/x/${key}`, record, reason }
}

// A card listens for changes until it unmounts; unmount each after its test.
const mounted = []
afterEach(() => {
	mounted.splice(0).forEach((wrapper) => wrapper.unmount())
})

async function mountWith(feed, content = CONTENT) {
	if (feed instanceof Error) {
		loadAttentionFeed.mockRejectedValue(feed)
	} else {
		loadAttentionFeed.mockResolvedValue(feed)
	}
	const wrapper = mount(TodayFirstWidget, {
		props: { content, now: NOW, placement: { id: 42 } },
	})
	mounted.push(wrapper)
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	loadAttentionFeed.mockReset()
	resolveTileCount.mockReset()
	resolveTileCount.mockImplementation((source) =>
		Promise.resolve(source.type === 'nc-widget' ? 12 : 1),
	)
})

describe('TodayFirstWidget', () => {
	it('greets the reader by first name under the date', async () => {
		const wrapper = await mountWith({ items: [] })
		expect(wrapper.get('[data-testid="today-first-greeting"]').text()).toBe(
			'Good morning, Noor',
		)
		expect(wrapper.get('[data-testid="today-first-date"]').text()).toContain(
			'12 December',
		)
	})

	it("offers the page's More menu a slot at the hero's top right (board conduction/LpToday)", async () => {
		const wrapper = await mountWith({ items: [] })
		const dock = wrapper.get('[data-testid="today-first-controls"]')
		expect(dock.classes()).toContain('launchpad-hero-dock')
		expect(dock.element.parentElement).toBe(
			wrapper.get('[data-testid="today-first-widget"]').element,
		)
	})

	it('says one sentence of live counts, read from a register and from a dashboard widget', async () => {
		const wrapper = await mountWith({ items: [] })
		expect(wrapper.get('[data-testid="today-first-summary"]').text()).toBe(
			'You have 1 open task and 12 unread mails.',
		)
		expect(resolveTileCount).toHaveBeenCalledWith(
			{ type: 'nc-widget', widgetId: 'mail-unread', limit: 30 },
			'noor',
		)
		expect(resolveTileCount).toHaveBeenCalledWith(
			{ type: 'register', register: 'tasks', schema: 'nc-task', filter: {} },
			'noor',
		)
	})

	it('leaves the sentence out when a count does not answer', async () => {
		resolveTileCount.mockImplementation(() => Promise.resolve(null))
		const wrapper = await mountWith({ items: [] })
		expect(wrapper.find('[data-testid="today-first-summary"]').exists()).toBe(
			false,
		)
	})

	it('draws the primary action first and the secondary after it', async () => {
		const wrapper = await mountWith({ items: [] })
		const links = wrapper.findAll('.today-first__action')
		expect(links.map((link) => link.text())).toEqual(['My cases', 'My calendar'])
		expect(links[0].attributes('href')).toBe('/index.php/apps/dossiq/')
	})

	it('lists the first things numbered, marked by severity, up to its limit, earliest first', async () => {
		const wrapper = await mountWith({
			items: [
				row(
					'case',
					'Woo request parking',
					'error',
					{ id: 'c1' },
					'Z-2026-0412',
				),
				row('meeting', 'Team meeting', 'info', {
					id: 'e1',
					start: '2026-12-12T09:30:00',
				}),
				row('desk', 'Desk duty', 'warning', {
					id: 'e2',
					start: '2026-12-12T13:00:00',
				}),
			],
		})
		const items = wrapper.findAll('[data-testid^="today-first-item-"]')
		expect(items).toHaveLength(2)
		expect(items[0].text()).toContain('Team meeting')
		expect(items[0].get('.today-first__mark').text()).toBe('1')
		expect(items[0].get('[data-testid="today-first-meta"]').text()).toBe('09:30')
		expect(items[1].classes()).toContain('today-first__item--warning')
		expect(items[1].get('a').attributes('href')).toBe('/index.php/apps/x/desk')
		expect(loadAttentionFeed).toHaveBeenCalledWith(
			expect.objectContaining({
				perSource: 2,
				placementId: 42,
				appSources: false,
				sources: CONTENT.sources,
			}),
		)
	})

	it('picks overdue and due-today tasks first, then the declared sources, under order "first"', async () => {
		const task = (key, dueDate) => ({
			...row(key, key, 'warning', { id: key, dueDate }),
			dueField: 'dueDate',
			position: 0,
		})
		const wrapper = await mountWith(
			{
				items: [
					{
						...row('ticket', 'Ticket', 'warning', { id: 't1' }),
						position: 1,
					},
					task('later', '2026-12-20'),
					task('today', '2026-12-12'),
					task('overdue', '2026-12-10'),
				],
			},
			// Room for five: the task due next week comes after the declared sources.
			{ ...CONTENT, order: 'first', limit: 5 },
		)
		const items = wrapper.findAll('[data-testid^="today-first-item-"]')
		expect(
			items.map((entry) => entry.get('.today-first__title').text()),
		).toEqual(['Urgent: overdue', 'Soon: today', 'Soon: Ticket', 'Soon: later'])
		expect(items[0].classes()).toContain('today-first__item--error')
	})

	it('shows the deadline, not a time, for a task due today served at midnight UTC', async () => {
		const wrapper = await mountWith({
			items: [
				{
					...row(
						'due',
						'Sign the contract',
						'warning',
						{ id: 'd1', dueDate: '2026-12-12T00:00:00+00:00' },
						'due 12 December',
					),
					dueField: 'dueDate',
					whenField: 'dueDate',
				},
				row('meeting', 'Team meeting', 'info', {
					id: 'e1',
					start: '2026-12-12T09:30:00',
				}),
			],
		})
		const metas = wrapper.findAll('[data-testid="today-first-meta"]')
		expect(metas.map((meta) => meta.text())).toContain('due 12 December')
		expect(metas.map((meta) => meta.text())).toContain('09:30')
	})

	it('shows no clock time for a task due today at midnight with a local offset, but a time for a timed due', async () => {
		const due = (id, title, dueDate) => ({
			...row('due', title, 'warning', { id, dueDate }, `${title} reason`),
			dueField: 'dueDate',
			whenField: 'dueDate',
		})
		const wrapper = await mountWith({
			items: [
				due('d1', 'Date only', '2026-12-12T00:00:00+01:00'),
				due('d2', 'Timed', '2026-12-12T14:30:00'),
			],
		})
		const metas = wrapper
			.findAll('[data-testid="today-first-meta"]')
			.map((meta) => meta.text())
		expect(metas).toContain('Date only reason')
		expect(metas).toContain('14:30')
		expect(metas.join(' ')).not.toMatch(/12:00|00:00/)
	})

	it("shows a record row's reference when it has no time today", async () => {
		const wrapper = await mountWith({
			items: [
				row(
					'case',
					'Woo request parking',
					'error',
					{ id: 'c1' },
					'Z-2026-0412',
				),
			],
		})
		expect(wrapper.get('[data-testid="today-first-meta"]').text()).toBe(
			'Z-2026-0412',
		)
		expect(wrapper.get('[data-testid="today-first-item-0"]').text()).toContain(
			'Urgent:',
		)
	})

	it('says so when nothing comes first, and when the list cannot be read', async () => {
		expect(
			(await mountWith({ items: [] }))
				.find('[data-testid="today-first-clear"]')
				.exists(),
		).toBe(true)
		expect(
			(await mountWith(new Error('down')))
				.find('[data-testid="today-first-error"]')
				.exists(),
		).toBe(true)
	})

	it('draws its sample in Add widget without asking anything', async () => {
		const wrapper = mount(TodayFirstWidget, {
			props: {
				preview: true,
				now: NOW,
				content: {
					sampleSummary: 'Sample line.',
					sampleData: { items: [row('a', 'Sample', 'info')] },
				},
			},
		})
		await flushPromises()
		expect(loadAttentionFeed).not.toHaveBeenCalled()
		expect(resolveTileCount).not.toHaveBeenCalled()
		expect(wrapper.get('[data-testid="today-first-summary"]').text()).toBe(
			'Sample line.',
		)
		expect(wrapper.get('[data-testid="today-first-card"]').text()).toContain(
			'First today',
		)
	})

	it('paints the primary action in the content accent with a white label, and ignores a non-hex accent', async () => {
		const plain = (await mountWith({ items: [] })).get(
			'[data-testid="today-first-widget"]',
		)
		expect(plain.attributes('style') ?? '').not.toContain('--today-first-action')
		const accented = (
			await mountWith({ items: [] }, { ...CONTENT, accent: '#c64e0b' })
		).get('[data-testid="today-first-widget"]')
		expect(accented.attributes('style')).toContain(
			'--today-first-action: #c64e0b',
		)
		expect(accented.attributes('style')).toContain(
			'--today-first-action-text: #ffffff',
		)
		expect(accented.attributes('style')).toContain(
			'--today-first-ghost-text: var(--today-first-text)',
		)
		const odd = (
			await mountWith(
				{ items: [] },
				{ ...CONTENT, accent: 'red; background: url(x)' },
			)
		).get('[data-testid="today-first-widget"]')
		expect(odd.attributes('style') ?? '').not.toContain('--today-first-action')
	})

	it('draws the mesh only when the content asks for it, hidden from assistive technology', async () => {
		expect(
			(await mountWith({ items: [] }))
				.find('[data-testid="today-first-mesh"]')
				.exists(),
		).toBe(false)
		const mesh = (
			await mountWith({ items: [] }, { ...CONTENT, mesh: true })
		).get('[data-testid="today-first-mesh"]')
		expect(mesh.attributes('aria-hidden')).toBe('true')
		expect(mesh.find('pattern').exists()).toBe(false)
		expect(
			mesh.get('[data-testid="today-first-mesh-grid"]').attributes('d'),
		).toMatch(/^M[\d.,L-]+Z/)
		expect(mesh.findAll('.today-first__mesh-solid')).toHaveLength(3)
	})

	it('draws the heartbeat hex grid instead of the mesh only with the hexWave setting', async () => {
		const plain = await mountWith({ items: [] }, { ...CONTENT, mesh: true })
		expect(plain.find('[data-testid="today-first-hexwave"]').exists()).toBe(
			false,
		)
		expect(plain.classes()).not.toContain('today-first--hexwave')

		const wrapper = await mountWith(
			{ items: [] },
			{
				...CONTENT,
				mesh: true,
				hexWave: true,
				hexWaveEmblem: '/apps/theming/favicon',
			},
		)
		const grid = wrapper.getComponent({ name: 'CnHexWaveBackground' })
		expect(wrapper.find('[data-testid="today-first-mesh"]').exists()).toBe(false)
		expect(wrapper.classes()).toContain('today-first--hexwave')
		expect(grid.props('cell')).toBe(34)
		expect(grid.props('originX')).toBe('62px')
		expect(grid.props('originY')).toBe('50%')
		expect(grid.props('emblem')).toBe('/apps/theming/favicon')
	})

	it("resolves an app image emblem through the app's web root", async () => {
		const wrapper = await mountWith(
			{ items: [] },
			{
				...CONTENT,
				hexWave: true,
				hexWaveEmblem: '/apps/launchpad/img/conduction-logo-white.svg',
			},
		)
		expect(
			wrapper.getComponent({ name: 'CnHexWaveBackground' }).props('emblem'),
		).toBe('/custom_apps/launchpad/img/conduction-logo-white.svg')
	})

	it('leaves out an emblem that is neither an app path nor an https address', async () => {
		for (const emblem of [
			'javascript:alert(1)',
			'//evil.example/x.svg',
			'http://x/y.svg',
		]) {
			const wrapper = await mountWith(
				{ items: [] },
				{ ...CONTENT, hexWave: true, hexWaveEmblem: emblem },
			)
			expect(
				wrapper
					.getComponent({ name: 'CnHexWaveBackground' })
					.props('emblem'),
			).toBe('')
		}
	})

	it('draws the light card only when the content asks for it', async () => {
		expect((await mountWith({ items: [] })).classes()).not.toContain(
			'today-first--card-light',
		)
		expect(
			(
				await mountWith({ items: [] }, { ...CONTENT, card: 'light' })
			).classes(),
		).toContain('today-first--card-light')
		expect(
			(await mountWith({ items: [] }, { ...CONTENT, card: 'dark' })).classes(),
		).not.toContain('today-first--card-light')
	})

	it('gives each row its place, so the rows enter one after the other', async () => {
		const wrapper = await mountWith({
			items: [row('a', 'First', 'info'), row('b', 'Second', 'info')],
		})
		const items = wrapper.findAll('[data-testid^="today-first-item-"]')
		expect(items.map((item) => item.attributes('style'))).toEqual([
			'--today-first-index: 0;',
			'--today-first-index: 1;',
		])
	})
})

describe('TodayFirstWidget follows the sources it shows (widget-subscriptions)', () => {
	const change = (detail) =>
		window.dispatchEvent(new CustomEvent('cn:objects-changed', { detail }))

	it('drops a task ticked elsewhere and recounts the sentence, without a reload', async () => {
		loadAttentionFeed.mockResolvedValueOnce({
			items: [row('a', 'Gherson en Johan bij dossiq betrekken', 'info')],
			read: [{ register: 'tasks', schema: 'nc-task' }],
		})
		const wrapper = await mountWith({ items: [], read: [] })
		await flushPromises()
		expect(wrapper.text()).toContain('1 open task')

		loadAttentionFeed.mockResolvedValue({ items: [], read: [] })
		resolveTileCount.mockImplementation((source) =>
			Promise.resolve(source.type === 'nc-widget' ? 12 : 0),
		)
		change({ register: 'tasks', schema: 'nc-task', id: 'a' })
		await flushPromises()

		expect(forgetTileCounts).toHaveBeenCalledWith({
			register: 'tasks',
			schema: 'nc-task',
			id: 'a',
		})
		expect(wrapper.text()).not.toContain('Gherson en Johan bij dossiq betrekken')
		expect(wrapper.get('[data-testid="today-first-summary"]').text()).toBe(
			'You have 0 open tasks and 12 unread mails.',
		)
	})

	it('ignores a change of a source it does not show, and stops listening once unmounted', async () => {
		const wrapper = await mountWith({ items: [], read: [] })
		const reads = loadAttentionFeed.mock.calls.length
		change({ register: 'crm', schema: 'lead', id: 'x' })
		await flushPromises()
		expect(loadAttentionFeed.mock.calls.length).toBe(reads)

		wrapper.unmount()
		change({ register: 'tasks', schema: 'nc-task', id: 'a' })
		await flushPromises()
		expect(loadAttentionFeed.mock.calls.length).toBe(reads)
	})
})

describe('TodayFirstWidget motion styles', () => {
	const source = readFileSync(
		resolve(__dirname, '../TodayFirstWidget.vue'),
		'utf8',
	)
	const css = source
		.slice(source.indexOf('<style'))
		.replace(/\/\*[\s\S]*?\*\//g, '')

	it('keeps the hero text in its own colour, whatever a theme says of headings and links', () => {
		expect(css).toMatch(
			/\.today-first__greeting,[^{]*\.today-first__action,[^{]*\.today-first__row,[^{]*\{\s*color: var\(--today-first-text\) !important;/,
		)
		expect(css).toMatch(
			/\.today-first__action--primary \{[^}]*color: var\(--today-first-action-text\) !important/,
		)
	})

	it('keeps the secondary action a ghost button with its label, whatever a theme fills buttons with', () => {
		// Pixel round 3: a theme painted the box white under the white label.
		expect(css).toMatch(
			/\.today-first__action--secondary \{[^}]*background: var\(--today-first-ground\) !important;[^}]*color: var\(--today-first-ghost-text, var\(--today-first-text\)\) !important;/,
		)
		expect(css).toMatch(
			/\.today-first__action--secondary:hover,\s*\.today-first__action--secondary:focus-visible \{[^}]*background: var\(--today-first-card\) !important;/,
		)
	})

	it('names the secondary action by its label: "Mijn agenda" to the calendar', async () => {
		const wrapper = await mountWith(
			{ items: [] },
			{
				...CONTENT,
				actions: [
					{
						label: 'Mijn agenda',
						href: '/apps/calendar/',
						variant: 'secondary',
					},
				],
			},
		)
		const action = wrapper.find('[data-testid="today-first-action-secondary"]')
		expect(action.text()).toBe('Mijn agenda')
		expect(action.attributes('href')).toContain('/apps/calendar/')
	})

	it('draws the light card numbers as pointy-top hexes', () => {
		expect(css).toMatch(
			/\.today-first--card-light \.today-first__mark \{[^}]*width: 28px;[^}]*height: 32px;[^}]*clip-path: polygon\(50% 0, 100% 25%, 100% 75%, 50% 100%, 0 75%, 0 25%\)/,
		)
	})

	it('makes room for the origin cell before the greeting while the hex grid is drawn', () => {
		expect(css).toMatch(
			/\.today-first--hexwave \.today-first__intro \{[^}]*padding-inline-start: 84px/,
		)
		expect(css).toMatch(/\.today-first--hexwave \{[^}]*isolation: isolate/)
	})

	it('drifts the solid hexes on the ambient token', () => {
		expect(css).toMatch(
			/\.today-first__mesh-solid \{[^}]*animation: today-first-drift var\(--lp-motion-ambient, 9s\) ease-in-out infinite/,
		)
	})

	it('sways the mesh outlines slower than the solid hexes, and never underlines an action', () => {
		expect(css).toMatch(
			/\.today-first__mesh-line \{[^}]*animation: today-first-parallax calc\(var\(--lp-motion-ambient, 9s\) \* 2\)/,
		)
		expect(css).toMatch(/@keyframes today-first-parallax/)
		expect(css).toMatch(
			/\.today-first__action \{[^}]*text-decoration: none !important/,
		)
	})

	it('puts a solid pointy-top hex before the mono date eyebrow and the light card label', () => {
		expect(css).toMatch(
			/\.today-first__date \{[^}]*font-family: var\(--today-first-mono/,
		)
		expect(css).toMatch(
			/\.today-first__date::before,\s*\.today-first--card-light \.today-first__card-title::before \{[^}]*clip-path: polygon\(50% 0, 100% 25%, 100% 75%, 50% 100%, 0 75%, 0 25%\)[^}]*background: var\(--today-first-action\)/,
		)
		expect(css).toMatch(
			/\.today-first--card-light \.today-first__card-title::before \{\s*background: var\(--color-primary-element\)/,
		)
	})

	it('draws the light card label as an 11px mono eyebrow, over a theme heading face', () => {
		// A theme sets every h1-h6 face with !important (board conduction/LpToday).
		expect(css).toMatch(
			/\.today-first--card-light \.today-first__card-title \{[^}]*font-family: var\(--today-first-mono, ui-monospace, monospace\) !important;[^}]*font-size: 11px;[^}]*line-height: 1\.2;/,
		)
	})

	it('draws the light card without a frame, its rows flush with the label', () => {
		// Board conduction/LpToday "Vandaag eerst": border 0, radius 10,
		// 16px 20px in, the label 40px in after a 12px hex.
		expect(css).toMatch(
			/\.today-first--card-light \.today-first__card \{[^}]*padding: 16px 20px 6px;[^}]*border: 0;[^}]*border-radius: var\(--today-first-card-radius, 10px\);/,
		)
		expect(css).toMatch(
			/\.today-first--card-light \.today-first__card-title \{[^}]*color: var\(--today-first-label, var\(--color-text-maxcontrast\)\) !important;/,
		)
		expect(css).toMatch(
			/\.today-first--card-light \.today-first__card-title::before \{\s*width: 12px;\s*height: 14px;/,
		)
		expect(css).toMatch(
			/\.today-first--card-light \.today-first__row \{[^}]*padding-inline: 0;/,
		)
		expect(css).toMatch(
			/\.today-first \{[^}]*grid-template-columns: minmax\(0, 1\.3fr\) minmax\(360px, 1fr\);/,
		)
	})

	it('keeps every row on one line and shows the full title as a tooltip', () => {
		expect(css).toMatch(
			/\.today-first__title \{[^}]*overflow: hidden;[^}]*text-overflow: ellipsis;[^}]*white-space: nowrap;/,
		)
		expect(css).toMatch(
			/\.today-first__meta \{[^}]*max-width: 14em;[^}]*text-overflow: ellipsis;/,
		)
	})

	it('lifts only the number on hover', () => {
		expect(css).toMatch(
			/\.today-first__row:hover \.today-first__mark \{[^}]*translateY/,
		)
		expect(css).not.toMatch(/\.today-first__title[^{]*\{[^}]*transform/)
	})

	it('stops all of it under reduced motion', () => {
		const reduced = css.slice(
			css.indexOf('@media (prefers-reduced-motion: reduce)'),
		)
		expect(reduced).toMatch(
			/\.today-first__mesh-solid,\s*\.today-first__mesh-line,\s*\.today-first__item \{\s*animation: none/,
		)
		expect(reduced).toMatch(/transition: none/)
		expect(reduced).toMatch(/transform: none/)
	})
})

describe('heroActions', () => {
	it('keeps one action per kind, each a path on this Nextcloud', () => {
		expect(
			heroActions([
				{ label: 'Elsewhere', href: 'https://example.org/' },
				{ label: 'Protocol relative', href: '//example.org/' },
				{ label: '', href: '/apps/x/' },
				{ label: 'One', href: '/apps/one/', variant: 'primary' },
				{ label: 'Two', href: '/apps/two/', variant: 'primary' },
				{ label: 'Three', href: '/index.php/apps/three/' },
			]),
		).toEqual([
			{
				label: 'One',
				href: '/apps/one/',
				url: '/index.php/apps/one/',
				variant: 'primary',
			},
			{
				label: 'Three',
				href: '/index.php/apps/three/',
				url: '/index.php/apps/three/',
				variant: 'secondary',
			},
		])
		expect(heroActions(null)).toEqual([])
	})
})
