/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The title widget renders the dashboard's name as the page's h1 and the
 * subline its mode asks for; at one row only the title (board LpTitleWidget).
 *
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-dashboard-title-is-a-widget-req-ttl-001
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { computed } from 'vue'
import TitleWidget from '../TitleWidget.vue'
import TitleWidgetForm from '../TitleWidgetForm.vue'
import { resolveTileCount } from '../../../../services/tileCount.js'

vi.mock('../../../../services/tileCount.js', () => ({ resolveTileCount: vi.fn() }))

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	getCanonicalLocale: () => 'nl',
	getLanguage: () => 'nl',
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, key) => vars[key] ?? ''),
	translate: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, key) => vars[key] ?? ''),
}))

vi.mock('@nextcloud/auth', async (importOriginal) => ({
	...(await importOriginal()),
	getCurrentUser: () => ({ uid: 'pieter', displayName: 'Pieter Jansen' }),
}))

const NOW = new Date(2026, 10, 24, 9, 10)

function mountTitle({
	content = {},
	gridHeight = 2,
	dashboard = { name: 'Mijn werkplek', description: '' },
	source = 'user',
	isDefault = false,
} = {}) {
	return mount(TitleWidget, {
		props: { content, placement: { widgetId: 'title', gridHeight }, now: NOW },
		global: {
			provide: {
				dashboardTitleContext: computed(() => ({
					dashboard,
					source,
					isDefault,
					permissionLevel: 'full',
				})),
			},
		},
	})
}

describe('TitleWidget', () => {
	it('shows the dashboard name as h1 with the greeting line', () => {
		const wrapper = mountTitle()
		expect(wrapper.findAll('h1')).toHaveLength(1)
		expect(wrapper.find('h1').text()).toBe('Mijn werkplek')
		expect(wrapper.find('[data-testid="title-widget-subline"]').text()).toBe(
			'Good morning, Pieter · dinsdag 24 november 2026 · week 48',
		)
	})

	it('follows a rename of the dashboard without a change to the placement', async () => {
		const dashboard = { name: 'Mijn werkplek' }
		const wrapper = mountTitle({ dashboard })
		const renamed = mountTitle({
			dashboard: { ...dashboard, name: 'Werkplek Ruimte' },
		})
		expect(wrapper.find('h1').text()).toBe('Mijn werkplek')
		expect(renamed.find('h1').text()).toBe('Werkplek Ruimte')
	})

	it('shows the description line in description mode and nothing in none mode', () => {
		expect(
			mountTitle({
				content: { subline: 'description' },
				dashboard: { name: 'Projecten', description: 'Lopende projecten' },
			})
				.find('.lp-title-widget__line')
				.text(),
		).toBe('Lopende projecten')
		expect(
			mountTitle({ content: { subline: 'none' } })
				.find('[data-testid="title-widget-subline"]')
				.exists(),
		).toBe(false)
	})

	it('draws the kind of dashboard as a chip with its icon in description mode, not as text in the line', () => {
		const personal = mountTitle({
			content: { subline: 'description' },
			isDefault: true,
		})
		expect(personal.find('[data-testid="title-widget-kind"]').text()).toBe(
			'Personal dashboard · opens first',
		)
		expect(personal.find('[data-testid="title-widget-kind"] svg').exists()).toBe(
			true,
		)
		expect(personal.find('.lp-title-widget__line').exists()).toBe(false)

		const group = mountTitle({
			content: { subline: 'description' },
			source: 'group',
			dashboard: {
				name: 'MI',
				groupId: 'bv',
				groupDisplayName: 'Bedrijfsvoering',
			},
		})
		expect(group.find('[data-testid="title-widget-kind"]').text()).toBe(
			'Group dashboard of Bedrijfsvoering',
		)
		expect(
			mountTitle({ content: { subline: 'description' }, source: 'shared' })
				.find('[data-testid="title-widget-kind"]')
				.text(),
		).toBe('Shared with you')
		expect(mountTitle().find('[data-testid="title-widget-kind"]').exists()).toBe(
			false,
		)
	})

	it('draws a configured kind text as the chip instead of the computed kind (REQ-TTL-017)', () => {
		const configured = mountTitle({
			content: {
				subline: 'description',
				kindText: ' Department dashboard · shared by Marieke Jansen ',
			},
			isDefault: true,
		})
		expect(configured.find('[data-testid="title-widget-kind"]').text()).toBe(
			'Department dashboard · shared by Marieke Jansen',
		)
		expect(
			mountTitle({
				content: { subline: 'description', kindText: '   ' },
				isDefault: true,
			})
				.find('[data-testid="title-widget-kind"]')
				.text(),
		).toBe('Personal dashboard · opens first')
		expect(
			mountTitle({
				content: { subline: 'greeting', kindText: 'Department dashboard' },
			})
				.find('[data-testid="title-widget-kind"]')
				.exists(),
		).toBe(false)
	})

	it('has a slot at its right for the page controls, hidden while empty (REQ-TTL-007)', () => {
		const slot = mountTitle().find('[data-testid="title-widget-actions"]')
		expect(slot.classes()).toContain('launchpad-title-widget-dock')
		expect(slot.element.childElementCount).toBe(0)
	})

	it('shows the title only at one row and the subline again at two (REQ-TTL-004)', () => {
		const oneRow = mountTitle({ gridHeight: 1 })
		expect(oneRow.classes()).toContain('lp-title-widget--one-line')
		expect(oneRow.find('[data-testid="title-widget-subline"]').exists()).toBe(
			false,
		)
		expect(
			mountTitle({ gridHeight: 2 })
				.find('[data-testid="title-widget-subline"]')
				.exists(),
		).toBe(true)
	})
})

describe('TitleWidget greeting heading', () => {
	it('greets as the heading with the date above it and no line under it', () => {
		const wrapper = mountTitle({
			content: { heading: 'greeting', subline: 'greeting', showWeek: false },
		})
		expect(wrapper.classes()).toContain('lp-title-widget--greeting-heading')
		expect(wrapper.find('[data-testid="title-widget-title"]').text()).toBe(
			'Good morning, Pieter',
		)
		expect(wrapper.find('[data-testid="title-widget-date"]').text()).toBe(
			'dinsdag 24 november 2026',
		)
		expect(wrapper.find('[data-testid="title-widget-subline"]').exists()).toBe(
			false,
		)
	})

	it('keeps the name as the heading without the option', () => {
		const wrapper = mountTitle()
		expect(wrapper.classes()).not.toContain('lp-title-widget--greeting-heading')
		expect(wrapper.find('[data-testid="title-widget-date"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="title-widget-title"]').text()).toBe(
			'Mijn werkplek',
		)
	})
})

describe('TitleWidgetForm', () => {
	it('offers the three sublines and the greeting switches, and emits the whole content (REQ-TTL-005)', async () => {
		const wrapper = mount(TitleWidgetForm, {
			props: {
				editingWidget: { content: { subline: 'greeting', showWeek: false } },
			},
		})
		expect(
			wrapper
				.find('[data-testid="title-widget-form-subline-greeting"]')
				.exists(),
		).toBe(true)
		expect(
			wrapper
				.find('[data-testid="title-widget-form-subline-description"]')
				.exists(),
		).toBe(true)
		expect(
			wrapper.find('[data-testid="title-widget-form-subline-none"]').exists(),
		).toBe(true)
		expect(wrapper.emitted('update:content').at(-1)[0]).toEqual({
			subline: 'greeting',
			greeting: true,
			showDate: true,
			showWeek: false,
		})

		wrapper.vm.update({ subline: 'none' })
		await wrapper.vm.$nextTick()
		expect(wrapper.emitted('update:content').at(-1)[0].subline).toBe('none')
		expect(
			wrapper.find('[data-testid="title-widget-form-showDate"]').exists(),
		).toBe(false)
	})
})

describe('TitleWidget summary (REQ-TTL-010)', () => {
	const summary = {
		text: 'Vandaag {cases} op jouw naam en {questions}.',
		counts: [
			{
				name: 'cases',
				register: 'dossiq',
				schema: 'case',
				filter: { assignee: '@me' },
				one: 'staat er {n} zaak',
				other: 'staan er {n} zaken',
			},
			{
				name: 'questions',
				register: 'pipelinq',
				schema: 'ticket',
				one: '{n} vraag',
				other: '{n} vragen',
			},
		],
	}

	it('says the sentence with the live counts under the heading', async () => {
		resolveTileCount.mockReset()
		resolveTileCount.mockImplementation((source) =>
			Promise.resolve(source.schema === 'case' ? 7 : 1),
		)
		const wrapper = mountTitle({
			content: { heading: 'greeting', subline: 'none', summary },
		})
		await flushPromises()
		expect(wrapper.find('[data-testid="title-widget-summary"]').text()).toBe(
			'Vandaag staan er 7 zaken op jouw naam en 1 vraag.',
		)
		expect(resolveTileCount).toHaveBeenCalledWith(
			{
				type: 'register',
				register: 'dossiq',
				schema: 'case',
				filter: { assignee: '@me' },
			},
			'pieter',
		)
	})

	it('leaves the sentence out when a count does not answer', async () => {
		resolveTileCount.mockReset()
		resolveTileCount.mockImplementation((source) =>
			Promise.resolve(source.schema === 'case' ? 7 : null),
		)
		const wrapper = mountTitle({ content: { summary } })
		await flushPromises()
		expect(wrapper.find('[data-testid="title-widget-summary"]').exists()).toBe(
			false,
		)
	})

	it('asks nothing without a summary', async () => {
		resolveTileCount.mockReset()
		mountTitle()
		await flushPromises()
		expect(resolveTileCount).not.toHaveBeenCalled()
	})
})

describe('TitleWidget figures', () => {
	const figure = {
		caption: 'zaken op mijn naam',
		source: { register: 'dossiq', schema: 'case', metric: 'count' },
	}

	it('draws the header widget figures beside the greeting when the content has figures', () => {
		const wrapper = mount(TitleWidget, {
			props: {
				content: { heading: 'greeting', figures: [figure, null] },
				placement: { widgetId: 'title', gridHeight: 3 },
				now: NOW,
			},
			global: {
				stubs: {
					CnHeaderWidget: {
						name: 'CnHeaderWidget',
						props: ['content'],
						template: '<div class="stub-header" />',
					},
				},
				provide: {
					dashboardTitleContext: computed(() => ({
						dashboard: { name: 'Vandaag' },
					})),
				},
			},
		})
		const header = wrapper.findComponent({ name: 'CnHeaderWidget' })
		expect(header.exists()).toBe(true)
		expect(header.props('content')).toEqual({
			plain: true,
			greeting: false,
			showDate: false,
			title: '',
			figures: [figure],
		})
		expect(wrapper.find('h1').text()).toBe('Good morning, Pieter')
	})

	it('wraps the figures under the text only when the content asks for it', () => {
		const wrapped = mount(TitleWidget, {
			props: {
				content: {
					heading: 'greeting',
					figures: [figure],
					figuresWrap: true,
				},
				placement: { widgetId: 'title', gridHeight: 4 },
				now: NOW,
			},
			global: {
				stubs: { CnHeaderWidget: true },
				provide: {
					dashboardTitleContext: computed(() => ({
						dashboard: { name: 'Vandaag' },
					})),
				},
			},
		})
		expect(wrapped.classes()).toContain('lp-title-widget--figures-wrap')
		const beside = mount(TitleWidget, {
			props: {
				content: { heading: 'greeting', figures: [figure] },
				placement: { widgetId: 'title', gridHeight: 4 },
				now: NOW,
			},
			global: {
				stubs: { CnHeaderWidget: true },
				provide: {
					dashboardTitleContext: computed(() => ({
						dashboard: { name: 'Vandaag' },
					})),
				},
			},
		})
		expect(beside.classes()).not.toContain('lp-title-widget--figures-wrap')
		expect(
			mountTitle({ content: { figuresWrap: true } }).classes(),
		).not.toContain('lp-title-widget--figures-wrap')
	})

	it('puts the figures under the text only when the content asks for it', () => {
		const opts = (content) => ({
			props: {
				content,
				placement: { widgetId: 'title', gridHeight: 4 },
				now: NOW,
			},
			global: {
				stubs: { CnHeaderWidget: true },
				provide: {
					dashboardTitleContext: computed(() => ({
						dashboard: { name: 'Vandaag' },
					})),
				},
			},
		})
		const below = mount(
			TitleWidget,
			opts({
				heading: 'greeting',
				figures: [figure],
				figuresBelow: true,
				figuresWrap: true,
			}),
		)
		expect(below.classes()).toContain('lp-title-widget--figures-below')
		expect(below.classes()).not.toContain('lp-title-widget--figures-wrap')
		expect(
			mount(
				TitleWidget,
				opts({ heading: 'greeting', figures: [figure] }),
			).classes(),
		).not.toContain('lp-title-widget--figures-below')
		expect(
			mountTitle({ content: { figuresBelow: true } }).classes(),
		).not.toContain('lp-title-widget--figures-below')
	})

	it('content.inlineInset sets the inline inset; default leaves the stylesheet 8px', () => {
		expect(
			mountTitle({ content: { inlineInset: 16 } }).attributes('style'),
		).toContain('--lp-title-inline-padding: 16px')
		expect(mountTitle().attributes('style') ?? '').not.toContain(
			'--lp-title-inline-padding',
		)
		expect(
			mountTitle({ content: { inlineInset: 200 } }).attributes('style') ?? '',
		).not.toContain('--lp-title-inline-padding')
	})

	it('content.blockOffset moves the centred block; default and out of range leave it', () => {
		const up = mountTitle({ content: { blockOffset: -12 } }).attributes('style')
		expect(up).toContain('--lp-title-block-end-padding: 24px')
		expect(up).not.toContain('--lp-title-block-start-padding')
		expect(
			mountTitle({ content: { blockOffset: 5 } }).attributes('style'),
		).toContain('--lp-title-block-start-padding: 10px')
		expect(mountTitle().attributes('style') ?? '').not.toContain(
			'--lp-title-block',
		)
		expect(
			mountTitle({ content: { blockOffset: 40 } }).attributes('style') ?? '',
		).not.toContain('--lp-title-block')
		expect(
			mountTitle({ content: { blockOffset: 'x' } }).attributes('style') ?? '',
		).not.toContain('--lp-title-block')
	})

	it('content.textGap sets the space between the title and its line; default and out of range leave it', () => {
		expect(
			mountTitle({ content: { textGap: 16 } }).attributes('style'),
		).toContain('--lp-title-text-gap: 16px')
		expect(
			mountTitle({ content: { textGap: 0 } }).attributes('style'),
		).toContain('--lp-title-text-gap: 0px')
		expect(mountTitle().attributes('style') ?? '').not.toContain(
			'--lp-title-text-gap',
		)
		expect(
			mountTitle({ content: { textGap: 60 } }).attributes('style') ?? '',
		).not.toContain('--lp-title-text-gap')
		expect(
			mountTitle({ content: { textGap: 'x' } }).attributes('style') ?? '',
		).not.toContain('--lp-title-text-gap')
		expect(
			mountTitle({ content: { textGap: true } }).attributes('style') ?? '',
		).not.toContain('--lp-title-text-gap')
	})

	it('keeps figure lines on one line only when the content asks for it', () => {
		const opts = (content) => ({
			props: {
				content,
				placement: { widgetId: 'title', gridHeight: 4 },
				now: NOW,
			},
			global: {
				stubs: { CnHeaderWidget: true },
				provide: {
					dashboardTitleContext: computed(() => ({
						dashboard: { name: 'Vandaag' },
					})),
				},
			},
		})
		expect(
			mount(
				TitleWidget,
				opts({
					heading: 'greeting',
					figures: [figure],
					figureLinesOneLine: true,
				}),
			).classes(),
		).toContain('lp-title-widget--figure-lines-one-line')
		expect(
			mount(
				TitleWidget,
				opts({ heading: 'greeting', figures: [figure] }),
			).classes(),
		).not.toContain('lp-title-widget--figure-lines-one-line')
		expect(
			mountTitle({ content: { figureLinesOneLine: true } }).classes(),
		).not.toContain('lp-title-widget--figure-lines-one-line')
	})

	it('sizes the figure notes only when the content asks for it', () => {
		const opts = (content) => ({
			props: {
				content,
				placement: { widgetId: 'title', gridHeight: 4 },
				now: NOW,
			},
			global: {
				stubs: { CnHeaderWidget: true },
				provide: {
					dashboardTitleContext: computed(() => ({
						dashboard: { name: 'Vandaag' },
					})),
				},
			},
		})
		const sized = mount(
			TitleWidget,
			opts({ heading: 'greeting', figures: [figure], figureNoteSize: 12 }),
		)
		expect(sized.classes()).toContain('lp-title-widget--figure-note-size')
		expect(sized.attributes('style')).toContain(
			'--lp-title-figure-note-size: 12px',
		)
		for (const content of [
			{},
			{ figureNoteSize: 4 },
			{ figureNoteSize: 'x' },
			{ figureNoteSize: true },
			{ figureNoteSize: '' },
		]) {
			const plain = mount(
				TitleWidget,
				opts({ heading: 'greeting', figures: [figure], ...content }),
			)
			expect(plain.classes()).not.toContain(
				'lp-title-widget--figure-note-size',
			)
			expect(plain.attributes('style') ?? '').not.toContain(
				'--lp-title-figure-note-size',
			)
		}
		expect(
			mountTitle({ content: { figureNoteSize: 12 } }).classes(),
		).not.toContain('lp-title-widget--figure-note-size')
	})

	it('hides the page controls only when the content says so', () => {
		const shown = mountTitle()
		expect(shown.classes()).not.toContain('lp-title-widget--no-controls')
		expect(
			shown.find('[data-testid="title-widget-actions"]').classes(),
		).not.toContain('lp-title-widget__actions--hidden')
		const hidden = mountTitle({ content: { showControls: false } })
		expect(hidden.classes()).toContain('lp-title-widget--no-controls')
		const dock = hidden.find('[data-testid="title-widget-actions"]')
		// The dock stays, so the controls do not fall back to another row.
		expect(dock.classes()).toContain('launchpad-title-widget-dock')
		expect(dock.classes()).toContain('lp-title-widget__actions--hidden')
	})

	it('draws no figures without them or on one row', () => {
		expect(
			mountTitle().find('[data-testid="title-widget-figures"]').exists(),
		).toBe(false)
		const oneRow = mount(TitleWidget, {
			props: {
				content: { figures: [figure] },
				placement: { widgetId: 'title', gridHeight: 1 },
				now: NOW,
			},
			global: {
				stubs: { CnHeaderWidget: true },
				provide: {
					dashboardTitleContext: computed(() => ({
						dashboard: { name: 'Vandaag' },
					})),
				},
			},
		})
		expect(oneRow.find('[data-testid="title-widget-figures"]').exists()).toBe(
			false,
		)
	})
})
