/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The one More menu of board LpMore: its groups, the expandable Settings
 * item at the bottom of the right column and the keyboard.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars) => text.replace(/{(\w+)}/g, (m, k) => vars?.[k] ?? m),
	n: (_app, one, many, count) =>
		(count === 1 ? one : many).replace('%n', String(count)),
}))
vi.mock('@nextcloud/vue', () => ({
	NcPopover: {
		name: 'NcPopover',
		props: ['shown', 'setReturnFocus', 'noCloseOnClickOutside'],
		emits: ['update:shown', 'afterShow'],
		template:
			'<div><slot name="trigger" :attrs="{}" /><div v-if="shown" class="popup"><slot /></div></div>',
	},
	NcButton: {
		name: 'NcButton',
		template:
			'<button type="button" v-bind="$attrs"><slot name="icon" /><slot /></button>',
	},
}))

vi.mock('@nextcloud/router', () => ({
	generateFilePath: (app, dir, file) => `/apps/${app}/${dir}/${file}`,
}))

import LaunchpadMoreMenu from '../LaunchpadMoreMenu.vue'

const DASHBOARDS = [
	{ id: 'dashboard-1', label: 'Vandaag', meta: 'default', checked: true },
	{
		id: 'dashboard-2',
		label: 'Team Vergunningen',
		meta: 'shared',
		checked: false,
	},
	{ id: 'all-dashboards', label: 'All dashboards' },
]
const SETTINGS = [
	{ id: 'personal-settings', label: 'Personal settings' },
	{ id: 'StoreMenu', label: 'Marketplace', href: '/store' },
]
const ACTIONS = [
	{ id: 'edit', label: 'Edit' },
	{ id: 'delete', label: 'Delete', destructive: true },
]

/**
 * Mount the menu, open.
 *
 * @param {object} props Props.
 * @return {Promise<object>} The wrapper.
 */
async function openMenu(props = {}) {
	const wrapper = mount(LaunchpadMoreMenu, {
		attachTo: document.body,
		props: {
			dashboards: DASHBOARDS,
			settings: SETTINGS,
			actions: ACTIONS,
			...props,
		},
	})
	wrapper.vm.open = true
	await flushPromises()
	// The Powered by footer is an on-demand import: wait for it, not for a tick.
	if (!props.hideFooter) {
		await vi.waitFor(() =>
			expect(wrapper.find('[data-testid="more-menu-footer"]').exists()).toBe(
				true,
			),
		)
	}
	return wrapper
}

function ids(wrapper) {
	return wrapper
		.findAll('.lp-more-menu__item')
		.map((el) => el.attributes('data-testid'))
}
const panel = (wrapper) => wrapper.find('[data-testid="launchpad-more-menu-panel"]')

describe('LaunchpadMoreMenu', () => {
	it('is a menu named More with Dashboards left, This dashboard and then Settings right', async () => {
		const wrapper = await openMenu()
		expect(panel(wrapper).attributes('role')).toBe('menu')
		expect(panel(wrapper).attributes('aria-label')).toBe('More')
		const columns = wrapper.findAll('.lp-more-menu__column')
		expect(columns).toHaveLength(2)
		expect(columns[0].text()).toContain('Dashboards')
		expect(
			columns[0].find('[data-testid="launchpad-more-menu-settings"]').exists(),
		).toBe(false)
		expect(columns[1].text()).toContain('This dashboard')
		const right = [...columns[1].element.children]
		expect(right.map((el) => el.getAttribute('data-testid'))).toEqual([
			'launchpad-more-menu-group-this-dashboard',
			'launchpad-more-menu-settings',
			'launchpad-more-menu-group-settings',
		])
		wrapper.unmount()
	})

	it('puts Settings alone in the right column off the dashboard view', async () => {
		const wrapper = await openMenu({ actions: [] })
		const columns = wrapper.findAll('.lp-more-menu__column')
		expect(columns).toHaveLength(2)
		expect(panel(wrapper).classes()).not.toContain('lp-more-menu__panel--single')
		expect(columns[0].text()).toContain('Dashboards')
		expect(
			columns[1]
				.find('[data-testid="launchpad-more-menu-group-this-dashboard"]')
				.exists(),
		).toBe(false)
		expect(
			columns[1].element.firstElementChild.getAttribute('data-testid'),
		).toBe('launchpad-more-menu-settings')
		wrapper.unmount()
	})

	it('marks the open dashboard as the checked radio item, with its marker', async () => {
		const wrapper = await openMenu()
		const today = wrapper.find(
			'[data-testid="launchpad-more-menu-item-dashboard-1"]',
		)
		expect(today.attributes('role')).toBe('menuitemradio')
		expect(today.attributes('aria-checked')).toBe('true')
		expect(today.text()).toContain('default')
		expect(
			wrapper
				.find('[data-testid="launchpad-more-menu-item-dashboard-2"]')
				.attributes('aria-checked'),
		).toBe('false')
		const all = wrapper.find(
			'[data-testid="launchpad-more-menu-item-all-dashboards"]',
		)
		expect(all.attributes('role')).toBe('menuitem')
		expect(all.attributes('aria-checked')).toBeUndefined()
		wrapper.unmount()
	})

	it('folds Settings into one item that unfolds in place', async () => {
		const wrapper = await openMenu()
		const toggle = wrapper.find('[data-testid="launchpad-more-menu-settings"]')
		expect(toggle.attributes('role')).toBe('menuitem')
		expect(toggle.attributes('aria-haspopup')).toBe('true')
		expect(toggle.attributes('aria-expanded')).toBe('false')
		const group = wrapper.find(
			'[data-testid="launchpad-more-menu-group-settings"]',
		)
		expect(group.isVisible()).toBe(false)

		await toggle.trigger('click')
		expect(toggle.attributes('aria-expanded')).toBe('true')
		expect(group.isVisible()).toBe(true)
		expect(group.attributes('role')).toBe('group')
		expect(toggle.attributes('aria-controls')).toBe(group.attributes('id'))
		expect(group.findAll('[role="menuitem"]').map((el) => el.text())).toEqual([
			'Personal settings',
			'Marketplace',
		])
		expect(wrapper.vm.open).toBe(true)
		wrapper.unmount()
	})

	it('starts folded again every time it opens', async () => {
		const wrapper = await openMenu()
		await wrapper
			.find('[data-testid="launchpad-more-menu-settings"]')
			.trigger('click')
		wrapper.vm.open = false
		await flushPromises()
		wrapper.vm.open = true
		await flushPromises()
		expect(
			wrapper
				.find('[data-testid="launchpad-more-menu-settings"]')
				.attributes('aria-expanded'),
		).toBe('false')
		expect(wrapper.emitted('open')).toHaveLength(2)
		wrapper.unmount()
	})

	it('puts Delete last in the This dashboard group', async () => {
		const wrapper = await openMenu()
		const items = wrapper
			.find('[data-testid="launchpad-more-menu-group-this-dashboard"]')
			.findAll('.lp-more-menu__item')
		expect(items.at(-1).text()).toBe('Delete')
		expect(items.at(-1).classes()).toContain('lp-more-menu__item--destructive')
		wrapper.unmount()
	})

	it('draws one column without a dashboard to act on, and no Settings item without settings', async () => {
		const wrapper = await openMenu({ actions: [], settings: [] })
		expect(wrapper.findAll('.lp-more-menu__column')).toHaveLength(1)
		expect(panel(wrapper).classes()).toContain('lp-more-menu__panel--single')
		expect(
			wrapper.find('[data-testid="launchpad-more-menu-settings"]').exists(),
		).toBe(false)
		wrapper.unmount()
	})

	it('runs a chosen item and closes', async () => {
		const onClick = vi.fn()
		const wrapper = await openMenu({
			actions: [{ id: 'edit', label: 'Edit', onClick }],
		})
		await wrapper
			.find('[data-testid="launchpad-more-menu-item-edit"]')
			.trigger('click')
		expect(onClick).toHaveBeenCalledTimes(1)
		expect(wrapper.emitted('select')[0][0].id).toBe('edit')
		expect(wrapper.vm.open).toBe(false)
		wrapper.unmount()
	})

	it('renders a link item as a link', async () => {
		const wrapper = await openMenu()
		const store = wrapper.find(
			'[data-testid="launchpad-more-menu-item-StoreMenu"]',
		)
		expect(store.element.tagName).toBe('A')
		expect(store.attributes('href')).toBe('/store')
		wrapper.unmount()
	})

	it('moves with the arrow keys over every visible item, across both columns', async () => {
		const wrapper = await openMenu()
		wrapper.vm.focusItem(0)
		const active = () => document.activeElement.getAttribute('data-testid')
		expect(active()).toBe('launchpad-more-menu-item-dashboard-1')
		await panel(wrapper).trigger('keydown', { key: 'ArrowUp' })
		expect(active()).toBe('launchpad-more-menu-settings')
		await panel(wrapper).trigger('keydown', { key: 'ArrowUp' })
		expect(active()).toBe('launchpad-more-menu-item-delete')
		await panel(wrapper).trigger('keydown', { key: 'Home' })
		expect(active()).toBe('launchpad-more-menu-item-dashboard-1')
		await panel(wrapper).trigger('keydown', { key: 'End' })
		expect(active()).toBe('launchpad-more-menu-settings')
		// The folded Settings items are skipped.
		expect(ids(wrapper)).toContain('launchpad-more-menu-item-personal-settings')
		expect(
			wrapper.vm.itemElements().map((el) => el.getAttribute('data-testid')),
		).toEqual([
			'launchpad-more-menu-item-dashboard-1',
			'launchpad-more-menu-item-dashboard-2',
			'launchpad-more-menu-item-all-dashboards',
			'launchpad-more-menu-item-edit',
			'launchpad-more-menu-item-delete',
			'launchpad-more-menu-settings',
		])
		wrapper.unmount()
	})

	it('unfolds Settings with Right and folds it with Left, keeping focus', async () => {
		const wrapper = await openMenu()
		const toggle = wrapper.find('[data-testid="launchpad-more-menu-settings"]')
		toggle.element.focus()
		await panel(wrapper).trigger('keydown', { key: 'ArrowRight' })
		await flushPromises()
		expect(toggle.attributes('aria-expanded')).toBe('true')
		expect(document.activeElement.getAttribute('data-testid')).toBe(
			'launchpad-more-menu-item-personal-settings',
		)
		await panel(wrapper).trigger('keydown', { key: 'ArrowDown' })
		expect(document.activeElement.getAttribute('data-testid')).toBe(
			'launchpad-more-menu-item-StoreMenu',
		)
		await panel(wrapper).trigger('keydown', { key: 'End' })
		expect(document.activeElement.getAttribute('data-testid')).toBe(
			'launchpad-more-menu-item-StoreMenu',
		)
		await panel(wrapper).trigger('keydown', { key: 'ArrowDown' })
		expect(document.activeElement.getAttribute('data-testid')).toBe(
			'launchpad-more-menu-item-dashboard-1',
		)
		await panel(wrapper).trigger('keydown', { key: 'ArrowUp' })
		expect(document.activeElement.getAttribute('data-testid')).toBe(
			'launchpad-more-menu-item-StoreMenu',
		)

		await panel(wrapper).trigger('keydown', { key: 'ArrowLeft' })
		expect(toggle.attributes('aria-expanded')).toBe('false')
		expect(document.activeElement).toBe(toggle.element)
		wrapper.unmount()
	})

	it('closes on Escape and returns focus to More', async () => {
		const wrapper = await openMenu()
		wrapper.vm.focusItem(0)
		await panel(wrapper).trigger('keydown', { key: 'Escape' })
		expect(wrapper.vm.open).toBe(false)
		expect(document.activeElement.getAttribute('data-testid')).toBe(
			'launchpad-more-menu-trigger',
		)
		expect(wrapper.vm.returnFocus()).toBe(
			wrapper.find('[data-testid="launchpad-more-menu-trigger"]').element,
		)
		wrapper.unmount()
	})

	it('keeps the menu open for More and draws a star per row of the full list (review items 5, 6)', async () => {
		const onToggleExpanded = vi.fn()
		const onToggleFavourite = vi.fn()
		const wrapper = await openMenu({
			dashboards: [
				{
					id: 'dashboard-1',
					label: 'Vandaag',
					checked: true,
					favourite: true,
					onToggleFavourite,
				},
				{
					id: 'dashboard-2',
					label: 'Team',
					checked: false,
					favourite: false,
					onToggleFavourite,
				},
				{
					id: 'all-dashboards',
					label: 'Fewer',
					keepOpen: true,
					expanded: true,
					onClick: onToggleExpanded,
				},
			],
		})
		const stars = wrapper.findAll('.lp-more-menu__star')
		expect(stars.map((el) => el.attributes('aria-pressed'))).toEqual([
			'true',
			'false',
		])
		expect(stars[0].classes()).toContain('lp-more-menu__star--on')
		expect(
			wrapper
				.find('[data-testid="launchpad-more-menu-dashboard-list"]')
				.classes(),
		).toContain('lp-more-menu__dashboard-list--all')
		const vandaag = wrapper.find(
			'[data-testid="launchpad-more-menu-item-dashboard-1"]',
		)
		vandaag.element.focus()
		await panel(wrapper).trigger('keydown', { key: 'ArrowDown' })
		expect(document.activeElement).toBe(stars[0].element)
		await stars[1].trigger('click')
		expect(onToggleFavourite).toHaveBeenCalledTimes(1)
		expect(wrapper.vm.open).toBe(true)
		await wrapper
			.find('[data-testid="launchpad-more-menu-item-all-dashboards"]')
			.trigger('click')
		expect(onToggleExpanded).toHaveBeenCalledTimes(1)
		expect(wrapper.vm.open).toBe(true)
		wrapper.unmount()
	})

	it('draws the read-only notice as a note under This dashboard, before the actions (REQ-SHELL-021)', async () => {
		const wrapper = await openMenu({
			actions: [{ id: 'copy-link', label: 'Copy link to this dashboard' }],
			notice: 'This dashboard was shared with you to view.',
		})
		const group = wrapper.find(
			'[data-testid="launchpad-more-menu-group-this-dashboard"]',
		)
		const note = group.find(
			'[data-testid="launchpad-more-menu-read-only-notice"]',
		)
		expect(note.exists()).toBe(true)
		expect(note.attributes('role')).toBe('note')
		expect(note.text()).toBe('This dashboard was shared with you to view.')
		const children = [...group.element.children]
		expect(children.indexOf(note.element)).toBe(1)
		expect(
			note.element.compareDocumentPosition(
				group.find('[data-testid="launchpad-more-menu-item-copy-link"]')
					.element,
			) & Node.DOCUMENT_POSITION_FOLLOWING,
		).toBeTruthy()
		wrapper.unmount()
	})

	it('moves the arrow keys from the last dashboard item past the notice to Copy link (REQ-SHELL-021)', async () => {
		const wrapper = await openMenu({
			dashboards: DASHBOARDS.slice(0, 1),
			settings: [],
			actions: [{ id: 'copy-link', label: 'Copy link to this dashboard' }],
			notice: 'This is a group dashboard.',
		})
		wrapper
			.find('[data-testid="launchpad-more-menu-item-dashboard-1"]')
			.element.focus()
		await panel(wrapper).trigger('keydown', { key: 'ArrowDown' })
		expect(document.activeElement.getAttribute('data-testid')).toBe(
			'launchpad-more-menu-item-copy-link',
		)
		wrapper.unmount()
	})

	it('draws no notice without one', async () => {
		const wrapper = await openMenu()
		expect(
			wrapper
				.find('[data-testid="launchpad-more-menu-read-only-notice"]')
				.exists(),
		).toBe(false)
		wrapper.unmount()
	})

	it('draws a star only on a row that carries one', async () => {
		const wrapper = await openMenu()
		expect(wrapper.findAll('.lp-more-menu__star')).toHaveLength(0)
		wrapper.unmount()
	})

	it('draws the Default pill with its tooltip and accessible name (REQ-SHELL-018)', async () => {
		const wrapper = await openMenu({
			dashboards: [
				{
					id: 'dashboard-1',
					label: 'Vandaag',
					checked: true,
					pill: {
						label: 'Default',
						title: 'Opens automatically',
						ariaLabel: 'Default dashboard',
					},
				},
				{ id: 'dashboard-2', label: 'Team', checked: false },
				{
					id: 'all-dashboards',
					label: 'More',
					keepOpen: true,
					expanded: false,
				},
			],
		})
		const pills = wrapper.findAll(
			'[data-testid="launchpad-more-menu-default-pill"]',
		)
		expect(pills).toHaveLength(1)
		expect(pills[0].text()).toBe('Default')
		expect(pills[0].attributes('title')).toBe('Opens automatically')
		expect(pills[0].attributes('aria-label')).toBe('Default dashboard')
		wrapper.unmount()
	})

	it('names each star by what pressing it does (REQ-SHELL-016)', async () => {
		const wrapper = await openMenu({
			dashboards: [
				{
					id: 'dashboard-1',
					label: 'Vandaag',
					checked: true,
					favourite: true,
					onToggleFavourite: vi.fn(),
				},
				{
					id: 'dashboard-2',
					label: 'Team',
					checked: false,
					favourite: false,
					onToggleFavourite: vi.fn(),
				},
				{
					id: 'all-dashboards',
					label: 'More',
					keepOpen: true,
					expanded: false,
				},
			],
		})
		expect(
			wrapper
				.findAll('.lp-more-menu__star')
				.map((el) => el.attributes('aria-label')),
		).toEqual(['Remove from favourites: Vandaag', 'Add to favourites: Team'])
		expect(wrapper.find('.lp-more-menu__title').text()).toBe('Dashboards')
		wrapper.unmount()
	})

	it('titles the expanded column All dashboards and puts New dashboard and Less below the scrolling list (REQ-SHELL-015)', async () => {
		const wrapper = await openMenu({
			dashboards: [
				{
					id: 'dashboard-1',
					label: 'Vandaag',
					checked: true,
					favourite: false,
					onToggleFavourite: vi.fn(),
				},
				{ id: 'new-dashboard', label: 'New dashboard', onClick: vi.fn() },
				{
					id: 'all-dashboards',
					label: 'Less',
					keepOpen: true,
					expanded: true,
				},
			],
		})
		expect(wrapper.find('.lp-more-menu__title').text()).toBe('All dashboards')
		const list = wrapper.find(
			'[data-testid="launchpad-more-menu-dashboard-list"]',
		)
		expect(
			list
				.find('[data-testid="launchpad-more-menu-item-new-dashboard"]')
				.exists(),
		).toBe(false)
		expect(
			list
				.find('[data-testid="launchpad-more-menu-item-all-dashboards"]')
				.exists(),
		).toBe(false)
		const group = wrapper.find(
			'[data-testid="launchpad-more-menu-group-dashboards"]',
		)
		expect(
			group
				.find('[data-testid="launchpad-more-menu-item-new-dashboard"]')
				.exists(),
		).toBe(true)
		expect(
			group
				.find('[data-testid="launchpad-more-menu-item-all-dashboards"]')
				.exists(),
		).toBe(true)
		wrapper.unmount()
	})

	it('draws the foot rows as boards LpMore and LpMoreAll do: a rule above the first, New dashboard in the brand colour', async () => {
		const wrapper = await openMenu({
			dashboards: [
				{
					id: 'dashboard-1',
					label: 'Vandaag',
					checked: true,
					favourite: false,
					onToggleFavourite: vi.fn(),
				},
				{ id: 'new-dashboard', label: 'New dashboard', onClick: vi.fn() },
				{
					id: 'all-dashboards',
					label: 'Less',
					keepOpen: true,
					expanded: true,
				},
			],
		})
		const create = wrapper.find(
			'[data-testid="launchpad-more-menu-item-new-dashboard"]',
		)
		const less = wrapper.find(
			'[data-testid="launchpad-more-menu-item-all-dashboards"]',
		)
		expect(create.classes()).toEqual(
			expect.arrayContaining([
				'lp-more-menu__foot',
				'lp-more-menu__foot--first',
				'lp-more-menu__item--brand',
			]),
		)
		expect(less.classes()).toContain('lp-more-menu__foot')
		expect(less.classes()).not.toContain('lp-more-menu__foot--first')
		expect(less.classes()).not.toContain('lp-more-menu__item--brand')
		// A theme rule (button[class*='primary'] *) turns such a button's label white.
		expect(create.classes().some((name) => name.includes('primary'))).toBe(false)
		// The dashboard rows above are no foot rows.
		expect(
			wrapper
				.find('[data-testid="launchpad-more-menu-item-dashboard-1"]')
				.classes(),
		).not.toContain('lp-more-menu__foot')
		wrapper.unmount()
	})

	it('keeps New from a template below the list with New dashboard, not among the dashboards (REQ-SHELL-015)', async () => {
		const wrapper = await openMenu({
			dashboards: [
				{
					id: 'dashboard-1',
					label: 'Vandaag',
					checked: true,
					favourite: false,
					onToggleFavourite: vi.fn(),
				},
				{ id: 'new-dashboard', label: 'New dashboard', onClick: vi.fn() },
				{
					id: 'new-from-template',
					label: 'New from a template',
					onClick: vi.fn(),
				},
				{
					id: 'all-dashboards',
					label: 'Less',
					keepOpen: true,
					expanded: true,
				},
			],
		})
		const list = wrapper.find(
			'[data-testid="launchpad-more-menu-dashboard-list"]',
		)
		expect(
			list
				.find('[data-testid="launchpad-more-menu-item-new-from-template"]')
				.exists(),
		).toBe(false)
		expect(
			wrapper
				.find('[data-testid="launchpad-more-menu-item-new-from-template"]')
				.classes(),
		).toContain('lp-more-menu__foot')
		wrapper.unmount()
	})

	it('puts a divider between the two Powered by logos (board LpMore)', async () => {
		const wrapper = await openMenu()
		const footer = wrapper.find('[data-testid="more-menu-footer"]')
		const kids = footer.element.children
		const divider = footer.find('.lp-more-menu-footer__divider')
		expect(divider.exists()).toBe(true)
		expect(divider.attributes('aria-hidden')).toBe('true')
		expect(Array.from(kids).map((el) => el.className.split(' ')[0])).toEqual([
			'lp-more-menu-footer__caption',
			'lp-more-menu-footer__link',
			'lp-more-menu-footer__divider',
			'lp-more-menu-footer__link',
		])
		wrapper.unmount()
	})

	it('gives a dashboard row its full title as tooltip, and other items none (review item 27)', async () => {
		const wrapper = await openMenu()
		const rows = wrapper.findAll(
			'[data-testid="launchpad-more-menu-dashboard-list"] .lp-more-menu__item',
		)
		expect(rows.length).toBeGreaterThan(0)
		for (const row of rows) {
			expect(row.attributes('title')).toBe(
				row.find('.lp-more-menu__label').text(),
			)
		}
		const action = wrapper.find(
			'[data-testid="launchpad-more-menu-group-this-dashboard"] .lp-more-menu__item',
		)
		expect(action.attributes('title')).toBeUndefined()
		wrapper.unmount()
	})

	it('bundles both Powered by logos instead of building an app URL (review item 26)', async () => {
		// The router mock above answers /apps/launchpad/img/<file>: a source of
		// that shape would mean the logo is fetched from a built app URL again.
		const wrapper = await openMenu()
		const sources = wrapper
			.findAll('[data-testid="more-menu-footer"] img')
			.map((img) => img.attributes('src'))
		expect(sources).toHaveLength(6)
		for (const src of sources) {
			expect(src).toBeTruthy()
			expect(src).not.toContain('/apps/launchpad/')
		}
		wrapper.unmount()
	})

	it("shows each brand's own logo, full colour on light and white on dark (review item 43)", async () => {
		const wrapper = await openMenu()
		const links = wrapper.findAll(
			'[data-testid="more-menu-footer"] .lp-more-menu-footer__link',
		)
		expect(links.map((link) => link.attributes('aria-label'))).toEqual([
			'sendent',
			'Conduction',
		])
		for (const link of links) {
			const light = link.find(
				'.lp-more-menu-footer__image--on-light:not(.lp-more-menu-footer__mark)',
			)
			const dark = link.find(
				'.lp-more-menu-footer__image--on-dark:not(.lp-more-menu-footer__mark)',
			)
			expect(light.attributes('alt')).toBe(link.attributes('aria-label'))
			expect(dark.attributes('aria-hidden')).toBe('true')
			expect(dark.attributes('src')).not.toBe(light.attributes('src'))
		}
		const sources = wrapper
			.findAll('[data-testid="more-menu-footer"] img')
			.map((img) => img.attributes('src'))
			.join(' ')
		expect(sources).not.toContain('gold')
		expect(sources).not.toContain('E5C447')
		wrapper.unmount()
	})

	it("draws Conduction's hex mark before its wordmark, in light and dark, and only for Conduction (review item 48)", async () => {
		const wrapper = await openMenu()
		const [sendent, conduction] = wrapper.findAll(
			'[data-testid="more-menu-footer"] .lp-more-menu-footer__link',
		)
		expect(sendent.findAll('.lp-more-menu-footer__mark')).toHaveLength(0)
		const images = conduction.findAll('img')
		expect(
			images.map((img) => img.classes().includes('lp-more-menu-footer__mark')),
		).toEqual([true, true, false, false])
		const [markLight, markDark] = images
		expect(markLight.classes()).toContain('lp-more-menu-footer__image--on-light')
		expect(markDark.classes()).toContain('lp-more-menu-footer__image--on-dark')
		expect(markLight.attributes('src')).toBeTruthy()
		expect(markDark.attributes('src')).not.toBe(markLight.attributes('src'))
		for (const mark of [markLight, markDark]) {
			expect(mark.attributes('alt')).toBe('')
			expect(mark.attributes('aria-hidden')).toBe('true')
		}
		wrapper.unmount()
	})

	it('ends in the Powered by footer under both columns, unless left out (review item 7)', async () => {
		const wrapper = await openMenu()
		const footer = wrapper.find('[data-testid="more-menu-footer"]')
		expect(footer.exists()).toBe(true)
		expect(footer.classes()).toContain('lp-more-menu__footer')
		expect(
			footer.findAll('a[target="_blank"][rel="noopener noreferrer"]').length,
		).toBeGreaterThanOrEqual(2)
		wrapper.unmount()
		const without = await openMenu({ hideFooter: true })
		expect(without.find('[data-testid="more-menu-footer"]').exists()).toBe(false)
		without.unmount()
	})

	it('draws the line about starring as text, not as a menu item (Ruben, 27 Nov)', async () => {
		const wrapper = await openMenu({
			dashboards: [
				{ id: 'dashboard-1', label: 'Vandaag', checked: true },
				{
					id: 'favourites-hint',
					hint: true,
					label: 'Star a dashboard under More to see it here.',
				},
				{
					id: 'all-dashboards',
					label: 'More',
					keepOpen: true,
					expanded: false,
				},
			],
		})
		const hint = wrapper.find(
			'[data-testid="launchpad-more-menu-favourites-hint"]',
		)
		expect(hint.element.tagName).toBe('P')
		expect(hint.text()).toBe('Star a dashboard under More to see it here.')
		expect(ids(wrapper)).not.toContain(
			'launchpad-more-menu-item-favourites-hint',
		)
		wrapper.unmount()
	})
})

describe('LaunchpadMoreMenu during the first-visit tour (REQ-SHELL-010)', () => {
	const STARRED = [
		{
			id: 'dashboard-1',
			label: 'Vandaag',
			checked: true,
			favourite: false,
			onToggleFavourite: () => {},
		},
		{
			id: 'dashboard-2',
			label: 'Team Vergunningen',
			checked: false,
			favourite: true,
			onToggleFavourite: () => {},
		},
	]

	it('stays open on a click outside and says so to the host while a tour is on screen', async () => {
		const tour = document.createElement('div')
		tour.className = 'cn-walkthrough'
		document.body.appendChild(tour)
		try {
			const wrapper = await openMenu({ dashboards: STARRED })
			expect(wrapper.emitted('open')[0]).toEqual([{ forTour: true }])
			expect(
				wrapper
					.findComponent({ name: 'NcPopover' })
					.props('noCloseOnClickOutside'),
			).toBe(true)
			wrapper.unmount()
		} finally {
			tour.remove()
		}
	})

	it('closes on a click outside as usual without a tour', async () => {
		const wrapper = await openMenu({ dashboards: STARRED })
		expect(wrapper.emitted('open')[0]).toEqual([{ forTour: false }])
		expect(
			wrapper
				.findComponent({ name: 'NcPopover' })
				.props('noCloseOnClickOutside'),
		).toBe(false)
		wrapper.unmount()
	})

	it('gives every star the tour anchor, so the tour finds the first one', async () => {
		const wrapper = await openMenu({ dashboards: STARRED })
		const stars = wrapper.findAll(
			'[data-walkthrough-id="launchpad-more-menu-star"]',
		)
		expect(stars).toHaveLength(2)
		expect(stars[0].attributes('data-testid')).toBe(
			'launchpad-more-menu-star-dashboard-1',
		)
		wrapper.unmount()
	})
})
