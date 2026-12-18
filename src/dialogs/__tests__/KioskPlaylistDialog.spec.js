/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * KioskPlaylistDialog: the playlist form as board LpKioskPlaylist draws
 * it keeps to KioskService's limits (dwell 10 to 86400, refresh 30 to
 * 86400), reorders by button, by Alt+arrow and by drop with an announcement,
 * and emits the body the playlist endpoints take (dashboard-kiosk-mode
 * REQ-KIOSKUI-001, kiosk-playlist-transitions task 2).
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import KioskPlaylistDialog, {
	DWELL_MIN,
	REFRESH_MIN,
	refreshLabel,
	roundLengthText,
} from '../KioskPlaylistDialog.vue'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) => vars[k] ?? `{${k}}`),
	n: (_app, singular, plural, count) =>
		(count === 1 ? singular : plural).replace('%n', String(count)),
}))

vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'open', 'kicker', 'size'],
		template:
			'<div v-if="open"><p class="kicker">{{ kicker }}</p><h2>{{ name }}</h2><slot /><slot name="actions" /></div>',
	},
	NcDialog: {
		name: 'NcDialog',
		props: ['name', 'open'],
		template: '<div v-if="open"><slot /><slot name="actions" /></div>',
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
			'<input class="text" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">',
	},
	NcSelect: {
		name: 'NcSelect',
		props: ['modelValue', 'options', 'inputLabel', 'label', 'trackBy'],
		emits: ['update:modelValue'],
		template:
			'<label class="nc-select"><span class="input-label">{{ inputLabel }}</span><select class="select" :data-selected="modelValue ? modelValue[label] : \'\'" @change="$emit(\'update:modelValue\', options[$event.target.selectedIndex])"><option v-for="o in options" :key="o[trackBy]" :selected="modelValue && o[trackBy] === modelValue[trackBy]">{{ o[label] }}</option></select></label>',
	},
}))

const dashboards = [
	{ uuid: 'n', name: 'Nieuws' },
	{ uuid: 'k', name: 'Kantine' },
]

const four = [
	{ uuid: 'v', name: 'Vandaag' },
	{ uuid: 'n', name: 'Nieuws' },
	{ uuid: 'k', name: 'Kantine' },
	{ uuid: 'j', name: 'Vacatures' },
]

/**
 * The dialog editing a playlist of the four dashboards, in their order.
 *
 * @param {object} extra Extra playlist fields.
 * @return {object} The wrapper.
 */
function editFour(extra = {}) {
	return mount(KioskPlaylistDialog, {
		props: {
			open: true,
			dashboards: four,
			playlist: {
				id: 3,
				name: 'Lobby',
				refreshSeconds: 300,
				transition: 'scroll',
				entries: four.map((d, i) => ({
					dashboardUuid: d.uuid,
					dwellSeconds: 30 + i * 10,
					title: d.name,
				})),
				...extra,
			},
		},
		attachTo: document.body,
	})
}

function order(wrapper) {
	return wrapper
		.findAll('select.select')
		.slice(0, -1)
		.map((s) => s.attributes('data-selected'))
}
const rows = (wrapper) => wrapper.findAll('[data-testid="kiosk-entry"]')
function announced(wrapper) {
	return wrapper.find('[data-testid="kiosk-announcement"]').text()
}

describe('KioskPlaylistDialog', () => {
	it('uses the service limits', () => {
		expect(DWELL_MIN).toBe(10)
		expect(REFRESH_MIN).toBe(30)
	})

	it('REQ-KIOSKUI-001: creates a lobby playlist with two dashboards, Build and every 5 minutes', async () => {
		const wrapper = mount(KioskPlaylistDialog, {
			props: { open: true, dashboards },
		})
		expect(wrapper.find('.kicker').text()).toBe('Kiosk')
		expect(wrapper.find('h2').text()).toBe('New playlist')
		expect(wrapper.find('[data-testid="kiosk-save"]').text()).toBe('Create')
		await wrapper.find('input.text').setValue('Lobby')
		await wrapper.find('[data-testid="kiosk-add-entry"]').trigger('click')
		const selects = wrapper.findAll('select.select')
		selects[0].element.selectedIndex = 0
		await selects[0].trigger('change')
		selects[1].element.selectedIndex = 1
		await selects[1].trigger('change')
		const dwell = wrapper.findAll('[data-testid="kiosk-dwell"]')
		await dwell[0].setValue(30)
		await dwell[1].setValue(20)
		await wrapper.find('input[value="build"]').setValue(true)
		const refresh = wrapper.findAll('select.select').at(-1)
		refresh.element.selectedIndex = 1
		await refresh.trigger('change')
		await wrapper.find('[data-testid="kiosk-save"]').trigger('click')
		expect(wrapper.emitted('save')[0][0]).toEqual({
			name: 'Lobby',
			entries: [
				{ dashboardUuid: 'n', dwellSeconds: 30 },
				{ dashboardUuid: 'k', dwellSeconds: 20 },
			],
			refreshSeconds: 300,
			transition: 'build',
		})
	})

	it('REQ-KIOSKUI-001: a new playlist fades and refreshes every 5 minutes', async () => {
		const wrapper = mount(KioskPlaylistDialog, {
			props: { open: true, dashboards },
		})
		await wrapper.find('input.text').setValue('Lobby')
		const select = wrapper.find('select.select')
		select.element.selectedIndex = 0
		await select.trigger('change')
		expect(wrapper.find('input[value="fade"]').element.checked).toBe(true)
		expect(
			wrapper.findAll('select.select').at(-1).attributes('data-selected'),
		).toBe('Every 5 minutes')
		await wrapper.find('[data-testid="kiosk-save"]').trigger('click')
		expect(wrapper.emitted('save')[0][0]).toMatchObject({
			refreshSeconds: 300,
			transition: 'fade',
		})
	})

	it('REQ-KIOSKUI-001: a dwell below the minimum is named and not saved', async () => {
		const wrapper = mount(KioskPlaylistDialog, {
			props: { open: true, dashboards },
		})
		await wrapper.find('input.text').setValue('Lobby')
		const select = wrapper.find('select.select')
		select.element.selectedIndex = 0
		await select.trigger('change')
		await wrapper.find('[data-testid="kiosk-dwell"]').setValue(5)
		expect(wrapper.find('[data-testid="kiosk-problem"]').text()).toContain(
			'at least 10 seconds',
		)
		expect(
			wrapper.find('[data-testid="kiosk-save"]').attributes('disabled'),
		).toBeDefined()
		await wrapper.find('[data-testid="kiosk-save"]').trigger('click')
		expect(wrapper.emitted('save')).toBeUndefined()
	})

	it('fills the form when editing, with names and never a uuid', () => {
		const wrapper = editFour()
		expect(wrapper.find('h2').text()).toBe('Edit playlist')
		expect(wrapper.find('[data-testid="kiosk-save"]').text()).toBe('Save')
		expect(wrapper.find('input.text').element.value).toBe('Lobby')
		expect(order(wrapper)).toEqual(['Vandaag', 'Nieuws', 'Kantine', 'Vacatures'])
		expect(
			wrapper
				.findAll('[data-testid="kiosk-dwell"]')
				.map((d) => d.element.value),
		).toEqual(['30', '40', '50', '60'])
		expect(wrapper.find('input[value="scroll"]').element.checked).toBe(true)
		expect(wrapper.text()).not.toMatch(/\bv\b.*\bn\b.*\bk\b.*\bj\b/)
		wrapper.unmount()
	})

	it('names a row whose dashboard is not offered by its title from the API', () => {
		const wrapper = mount(KioskPlaylistDialog, {
			props: {
				open: true,
				dashboards: [],
				playlist: {
					id: 1,
					name: 'L',
					entries: [
						{
							dashboardUuid: 'uuid-x',
							dwellSeconds: 30,
							title: 'Kantine',
						},
						{ dashboardUuid: 'uuid-y', dwellSeconds: 30, title: null },
					],
				},
			},
		})
		expect(wrapper.vm.entries.map((e) => e.dashboard.name)).toEqual([
			'Kantine',
			'Deleted dashboard',
		])
		expect(wrapper.text()).not.toContain('uuid-')
	})

	it('names each row "Dashboard n" once and its seconds after the dashboard', () => {
		const wrapper = editFour()
		const first = rows(wrapper)[0]
		expect(first.findAll('.input-label').map((l) => l.text())).toEqual([
			'Dashboard 1',
		])
		expect(first.text().match(/dashboard/gi)).toHaveLength(1)
		expect(
			first.find('[data-testid="kiosk-dwell"]').attributes('aria-label'),
		).toBe('Seconds on screen for Vandaag')
		expect(first.find('[data-testid="kiosk-entry-position"]').text()).toBe('1')
		wrapper.unmount()
	})

	// @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
	it('draws a row as board LpKioskPlaylist does: icon buttons with names, seconds as a unit after the field', () => {
		const wrapper = editFour()
		const first = rows(wrapper)[0]
		expect(
			first.find('[data-testid="kiosk-entry-up"]').attributes('aria-label'),
		).toBe('Move up')
		expect(
			first.find('[data-testid="kiosk-entry-down"]').attributes('aria-label'),
		).toBe('Move down')
		expect(
			first
				.find('[data-testid="kiosk-entry-remove"]')
				.attributes('aria-label'),
		).toBe('Remove')
		expect(first.find('[data-testid="kiosk-entry-remove"]').text()).toBe('')
		expect(first.find('.kiosk-playlist-form__unit').text()).toBe('seconds')
		expect(first.text()).not.toContain('Seconds on screen')
		expect(wrapper.find('[data-testid="kiosk-order-hint"]').text()).toContain(
			'use Alt with the up or down arrow',
		)
		expect(wrapper.text()).toContain('so the switch has no loading moment')
		expect(wrapper.findComponent({ name: 'ChoiceCards' }).props('columns')).toBe(
			2,
		)
		wrapper.unmount()
	})

	it('disables Up on the first row and Down on the last', () => {
		const wrapper = editFour()
		const all = rows(wrapper)
		expect(
			all[0].find('[data-testid="kiosk-entry-up"]').attributes('disabled'),
		).toBeDefined()
		expect(
			all[0].find('[data-testid="kiosk-entry-down"]').attributes('disabled'),
		).toBeUndefined()
		expect(
			all[3].find('[data-testid="kiosk-entry-down"]').attributes('disabled'),
		).toBeDefined()
		expect(
			all[3].find('[data-testid="kiosk-entry-up"]').attributes('disabled'),
		).toBeUndefined()
		wrapper.unmount()
	})

	it('moves a row with Up and Down and announces its new place', async () => {
		const wrapper = editFour()
		await rows(wrapper)[2]
			.find('[data-testid="kiosk-entry-up"]')
			.trigger('click')
		expect(order(wrapper)).toEqual(['Vandaag', 'Kantine', 'Nieuws', 'Vacatures'])
		expect(announced(wrapper)).toBe('Moved to position 2 of 4')
		await rows(wrapper)[0]
			.find('[data-testid="kiosk-entry-down"]')
			.trigger('click')
		expect(order(wrapper)).toEqual(['Kantine', 'Vandaag', 'Nieuws', 'Vacatures'])
		expect(announced(wrapper)).toBe('Moved to position 2 of 4')
		wrapper.unmount()
	})

	it('REQ-KIOSKUI-001: Alt+ArrowUp on the focused Kantine row moves it to 2, keeps the focus and saves that order', async () => {
		const wrapper = editFour()
		const kantine = rows(wrapper)[2]
		kantine.element.focus()
		await kantine.trigger('keydown', { key: 'ArrowUp', altKey: true })
		await wrapper.vm.$nextTick()
		expect(order(wrapper)).toEqual(['Vandaag', 'Kantine', 'Nieuws', 'Vacatures'])
		expect(announced(wrapper)).toBe('Moved to position 2 of 4')
		expect(document.activeElement).toBe(rows(wrapper)[1].element)
		await wrapper.find('[data-testid="kiosk-save"]').trigger('click')
		expect(
			wrapper.emitted('save')[0][0].entries.map((e) => e.dashboardUuid),
		).toEqual(['v', 'k', 'n', 'j'])
		wrapper.unmount()
	})

	it('ignores arrows without Alt, Alt past the ends and keys from inside the row', async () => {
		const wrapper = editFour()
		await rows(wrapper)[1].trigger('keydown', { key: 'ArrowUp' })
		await rows(wrapper)[0].trigger('keydown', { key: 'ArrowUp', altKey: true })
		await rows(wrapper)[3].trigger('keydown', { key: 'ArrowDown', altKey: true })
		await rows(wrapper)[1].trigger('keydown', { key: 'Enter', altKey: true })
		await rows(wrapper)[1]
			.find('[data-testid="kiosk-dwell"]')
			.trigger('keydown', { key: 'ArrowUp', altKey: true })
		expect(order(wrapper)).toEqual(['Vandaag', 'Nieuws', 'Kantine', 'Vacatures'])
		expect(announced(wrapper)).toBe('')
		wrapper.unmount()
	})

	it('REQ-KIOSKUI-001: dragging Vacatures by its handle above Vandaag makes it position 1', async () => {
		const wrapper = editFour()
		const dataTransfer = { setData: vi.fn(), effectAllowed: '' }
		await rows(wrapper)[3]
			.find('[data-testid="kiosk-entry-handle"]')
			.trigger('dragstart', { dataTransfer })
		expect(rows(wrapper)[3].classes()).toContain(
			'kiosk-playlist-form__entry--dragging',
		)
		await rows(wrapper)[0].trigger('dragover')
		expect(rows(wrapper)[0].classes()).toContain(
			'kiosk-playlist-form__entry--drop',
		)
		await rows(wrapper)[0].trigger('drop')
		expect(order(wrapper)).toEqual(['Vacatures', 'Vandaag', 'Nieuws', 'Kantine'])
		expect(
			wrapper
				.findAll('[data-testid="kiosk-entry-position"]')
				.map((p) => p.text()),
		).toEqual(['1', '2', '3', '4'])
		expect(announced(wrapper)).toBe('Moved to position 1 of 4')
		expect(dataTransfer.setData).toHaveBeenCalledWith('text/plain', '3')
		expect(
			wrapper.findAll('.kiosk-playlist-form__entry--dragging'),
		).toHaveLength(0)
		wrapper.unmount()
	})

	it('a drop without a drag, or on itself, changes nothing', async () => {
		const wrapper = editFour()
		await rows(wrapper)[0].trigger('dragover')
		await rows(wrapper)[0].trigger('drop')
		await rows(wrapper)[1]
			.find('[data-testid="kiosk-entry-handle"]')
			.trigger('dragstart')
		await rows(wrapper)[1].trigger('drop')
		expect(order(wrapper)).toEqual(['Vandaag', 'Nieuws', 'Kantine', 'Vacatures'])
		expect(announced(wrapper)).toBe('')
		wrapper.unmount()
	})

	it('says how long one round takes, counting a short dwell as the minimum', async () => {
		const wrapper = editFour()
		expect(wrapper.find('[data-testid="kiosk-round"]').text()).toBe(
			'One round takes 3 minutes',
		)
		await wrapper.findAll('[data-testid="kiosk-dwell"]')[0].setValue(5)
		expect(wrapper.find('[data-testid="kiosk-round"]').text()).toBe(
			'One round takes 2 minutes and 40 seconds',
		)
		wrapper.unmount()
	})

	it('removes a row', async () => {
		const wrapper = editFour()
		await rows(wrapper)[1]
			.find('[data-testid="kiosk-entry-remove"]')
			.trigger('click')
		expect(order(wrapper)).toEqual(['Vandaag', 'Kantine', 'Vacatures'])
		wrapper.unmount()
	})

	it('keeps an odd refresh interval and an unknown transition reads as fade', async () => {
		const wrapper = editFour({ refreshSeconds: 120, transition: 'wipe' })
		const refresh = wrapper.findAll('select.select').at(-1)
		expect(refresh.attributes('data-selected')).toBe('Every 2 minutes')
		expect(refresh.findAll('option').map((o) => o.text())).toEqual([
			'Every minute',
			'Every 2 minutes',
			'Every 5 minutes',
			'Every 10 minutes',
			'Every 30 minutes',
			'Every hour',
		])
		expect(wrapper.find('input[value="fade"]').element.checked).toBe(true)
		await wrapper.find('[data-testid="kiosk-save"]').trigger('click')
		expect(wrapper.emitted('save')[0][0]).toMatchObject({
			refreshSeconds: 120,
			transition: 'fade',
		})
		wrapper.unmount()
	})

	it('shows the four transitions, the reduced-motion line and the preload line', () => {
		const wrapper = editFour()
		expect(wrapper.findAll('.choice-cards__title').map((c) => c.text())).toEqual(
			['Instant', 'Fade', 'Scroll', 'Build'],
		)
		expect(wrapper.text()).toContain(
			'Whoever set reduced motion always gets Instant.',
		)
		expect(wrapper.find('[data-testid="kiosk-preload"]').text()).toBe(
			'Next dashboard: preloaded',
		)
		wrapper.unmount()
	})
})

describe('refreshLabel and roundLengthText', () => {
	it('names the refresh choices', () => {
		expect([60, 300, 600, 1800, 3600, 45].map(refreshLabel)).toEqual([
			'Every minute',
			'Every 5 minutes',
			'Every 10 minutes',
			'Every 30 minutes',
			'Every hour',
			'Every 45 seconds',
		])
	})

	it('says a round in minutes and seconds', () => {
		expect(roundLengthText(130)).toBe('One round takes 2 minutes and 10 seconds')
		expect(roundLengthText(60)).toBe('One round takes 1 minute')
		expect(roundLengthText(45)).toBe('One round takes 45 seconds')
		expect(roundLengthText(0)).toBe('One round takes 0 seconds')
	})

	it('opens New playlist without an error, and names the empty name once the field is left (#3466)', async () => {
		const wrapper = mount(KioskPlaylistDialog, {
			props: { open: true, dashboards },
		})
		expect(wrapper.find('[data-testid="kiosk-problem"]').exists()).toBe(false)
		expect(
			wrapper.find('[data-testid="kiosk-save"]').attributes('disabled'),
		).toBeDefined()
		await wrapper.find('input.text').trigger('blur')
		expect(wrapper.find('[data-testid="kiosk-problem"]').text()).toBe(
			'Give the playlist a name.',
		)
		expect(
			wrapper.find('[data-testid="kiosk-save"]').attributes('disabled'),
		).toBeDefined()
		await wrapper.setProps({ open: false })
		await wrapper.setProps({ open: true })
		expect(wrapper.find('[data-testid="kiosk-problem"]').exists()).toBe(false)
		wrapper.unmount()
	})
})
