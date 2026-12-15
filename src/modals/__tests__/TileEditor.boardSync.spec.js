/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The tile form as board LpEditTile draws it (tile-form-board-sync):
 * the heading and where line, the fields in order, the group and its sort
 * order, the last availability check and the icon upload.
 *
 * @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import TileEditor from '../TileEditor.vue'
import { fetchHealthPingBadge } from '../../services/healthPingClient.js'
import { uploadFile } from '../../services/resourceService.js'

vi.mock('../../services/healthPingClient.js', () => ({
	validateHealthPingConfig: vi.fn(),
	fetchHealthPingBadge: vi.fn(),
}))
vi.mock('../../services/resourceService.js', () => ({ uploadFile: vi.fn() }))
vi.mock('../../services/iframeClient.js', () => ({
	validateIframeUrl: vi.fn().mockResolvedValue({ valid: true, errors: [] }),
}))

const stubs = {
	CnDialog: {
		name: 'CnDialog',
		props: ['open', 'name', 'kicker', 'size'],
		emits: ['closing', 'update:open'],
		template:
			'<div class="modal" :data-name="name"><p data-testid="cn-dialog-eyebrow">{{ kicker }}</p><h2 data-testid="cn-dialog-title">{{ name }}</h2><slot /><div class="footer"><slot name="actions" /></div></div>',
	},
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label', 'disabled', 'helperText'],
		emits: ['update:modelValue'],
		template:
			'<input class="text-field field" :data-label="label" :disabled="disabled" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
	},
	NcSelect: {
		name: 'NcSelect',
		props: ['modelValue', 'options', 'inputLabel', 'disabled'],
		emits: ['update:modelValue'],
		template:
			'<div class="select field" :data-label="inputLabel" :data-disabled="disabled ? \'yes\' : \'no\'" :data-value="modelValue"><button v-for="o in options" :key="o.value" class="option" :data-value="o.value" @click="$emit(\'update:modelValue\', o.value)">{{ o.label }}</button></div>',
	},
	NcColorPicker: {
		name: 'NcColorPicker',
		template: '<div class="color-picker"><slot /></div>',
	},
	NcCheckboxRadioSwitch: {
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue', 'type'],
		emits: ['update:modelValue'],
		template:
			"<label class=\"switch field\" :data-label=\"type === 'switch' ? 'switch' : ''\" @click=\"$emit('update:modelValue', !modelValue)\"><slot /></label>",
	},
	NcButton: {
		name: 'NcButton',
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button class="button" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	CnIconBrowser: {
		name: 'CnIconBrowser',
		template: '<div class="icon-browser" />',
	},
}

const caseSystem = {
	id: 7,
	title: 'Case system',
	linkType: 'sso',
	linkValue: '',
	linkTarget: 'new-tab',
	ssoTemplate: 'entra',
	ssoAppId: 'z1',
}

/**
 * Pick an icon type in the form.
 *
 * @param {object} wrapper The wrapper.
 * @param {string} value `icon`, `url` or `file`.
 * @return {Promise<void>}
 */
async function chooseIconSource(wrapper, value) {
	await wrapper
		.find(`[data-testid="tile-icon-source"] input[value="${value}"]`)
		.trigger('change')
}

/**
 * Mount the editor.
 *
 * @param {object|null} tile The tile.
 * @param {object} [props] More props.
 * @return {object} The wrapper.
 */
function mountEditor(tile, props = {}) {
	return mount(TileEditor, {
		props: { open: true, tile, dashboardName: 'My workspace', ...props },
		global: { stubs },
	})
}

/**
 * A button by its text.
 *
 * @param {object} wrapper The wrapper.
 * @param {string} text The text.
 * @return {object|undefined} The button.
 */
function button(wrapper, text) {
	return wrapper.findAll('button.button').find((b) => b.text() === text)
}

describe('TileEditor as LpEditTile draws it', () => {
	const plainT = globalThis.t

	beforeEach(() => {
		globalThis.t = (_app, key, vars) =>
			key.replace(/\{(\w+)\}/g, (match, name) =>
				vars && name in vars ? String(vars[name]) : match,
			)
		fetchHealthPingBadge.mockReset()
		uploadFile.mockReset()
	})

	afterEach(() => {
		globalThis.t = plainT
	})

	it('titles the form Set up widget: App or link tile under the kicker <group> · <dashboard>', () => {
		const wrapper = mountEditor(caseSystem, { groupName: 'Work apps' })
		// REVIEW-LAUNCHPAD 37: the dialog shell draws the kicker and the title.
		const shell = wrapper.findComponent({ name: 'CnDialog' })
		expect(shell.props('name')).toBe('Set up widget: App or link tile')
		expect(shell.props('kicker')).toBe('Work apps · My workspace')
		expect(shell.attributes('data-testid')).toBe('tile-editor-dialog')
		expect(wrapper.findAll('h2').map((node) => node.text())).toEqual([
			'Set up widget: App or link tile',
		])
		expect(
			mountEditor(caseSystem)
				.findComponent({ name: 'CnDialog' })
				.props('kicker'),
		).toBe('No group · My workspace')
	})

	it("shows the fields in the board's order, with A link chosen and a stored sign-on tile under How it opens", () => {
		const wrapper = mountEditor({
			...caseSystem,
			linkType: 'url',
			linkValue: 'https://zaak.example',
		})
		const html = wrapper.html()
		const order = [
			'data-testid="tile-mode"',
			'data-testid="tile-editor-name"',
			'data-label="Group"',
			'data-label="Web address"',
			'data-label="Internal address (optional)"',
			'data-test="tile-editor-opens-in"',
			'tile-editor__icon',
			'data-label="Sort order in this group"',
			'tile-editor__health-ping',
			// The Appearance panel, to the right of the fields.
			'data-testid="tile-editor-appearance"',
			'Tile colour',
			'Text colour',
			'data-testid="tile-editor-contrast"',
			'Delete tile',
		].map((needle) => html.indexOf(needle))
		expect(order.every((at) => at >= 0)).toBe(true)
		expect([...order].sort((a, b) => a - b)).toEqual(order)

		const sso = mountEditor(caseSystem)
		expect(
			wrapper.find('[data-testid="tile-mode"] input[value="link"]').element
				.checked,
		).toBe(true)
		expect(sso.find('[data-testid="tile-how-it-opens"]').exists()).toBe(true)
		expect(sso.find('[data-testid="tile-link-type"]').exists()).toBe(false)
		expect(
			sso.find('[data-test="tile-editor-opens-in"] input[value="new-tab"]')
				.element.checked,
		).toBe(true)
	})

	it('puts Delete tile at the left and Cancel and Save at the right, and only for a saved tile', () => {
		const actions = mountEditor(caseSystem).find('.footer .tile-editor__actions')
		expect(actions.element.firstElementChild.textContent.trim()).toBe(
			'Delete tile',
		)
		// LpEditTile: a quiet red button with a bin, not the filled error variant.
		const del = actions.find('[data-testid="tile-editor-delete"]')
		expect(del.classes()).toContain('tile-editor__delete')
		expect(del.attributes('variant') ?? 'tertiary').toBe('tertiary')
		expect(
			actions
				.find('.tile-editor__actions-right')
				.findAll('button')
				.map((b) => b.text()),
		).toEqual(['Cancel', 'Save'])
		expect(button(mountEditor(null), 'Delete tile')).toBeUndefined()
	})

	it("shows the group and the group's sort order, and saves the order with the tile", async () => {
		const wrapper = mountEditor(caseSystem, {
			groupName: 'Work apps',
			groupSort: 'manual',
		})
		expect(wrapper.find('.text-field[data-label="Group"]').element.value).toBe(
			'Work apps',
		)
		const sort = wrapper.find('.select[data-label="Sort order in this group"]')
		expect(sort.attributes('data-disabled')).toBe('no')
		expect(sort.attributes('data-value')).toBe('manual')
		expect(sort.findAll('.option').map((o) => o.text())).toEqual([
			'Last used first',
			'Alphabetical',
			'Random',
			'As placed',
		])

		await sort.find('.option[data-value="last-used"]').trigger('click')
		await button(wrapper, 'Save').trigger('click')
		expect(wrapper.emitted('save')[0][0].groupSortBy).toBe('last-used')
	})

	it('keeps a most-used group as it is, and offers no sort order outside a group', async () => {
		const most = mountEditor(caseSystem, {
			groupName: 'Work apps',
			groupSort: 'most-used',
		})
		expect(
			most
				.find(
					'.select[data-label="Sort order in this group"] .option[data-value="most-used"]',
				)
				.text(),
		).toBe('Most used first')

		const loose = mountEditor(caseSystem)
		expect(loose.find('.text-field[data-label="Group"]').element.value).toBe(
			'No group',
		)
		expect(
			loose
				.find('.select[data-label="Sort order in this group"]')
				.attributes('data-disabled'),
		).toBe('yes')
		await button(loose, 'Save').trigger('click')
		expect(loose.emitted('save')[0][0]).not.toHaveProperty('groupSortBy')
	})

	it("lets a dashboard tile move into a group on the dashboard, with that group's order", async () => {
		const groups = [
			{ id: 11, title: 'Work apps', sortBy: 'alphabetical' },
			{ id: 12, title: '', sortBy: '' },
		]
		const wrapper = mountEditor(caseSystem, { groups })
		const group = wrapper.find('.select[data-label="Group"]')
		expect(group.findAll('.option').map((o) => o.text())).toEqual([
			'No group',
			'Work apps',
			'Untitled group',
		])
		expect(
			wrapper
				.find('.select[data-label="Sort order in this group"]')
				.attributes('data-disabled'),
		).toBe('yes')

		await group.find('.option[data-value="11"]').trigger('click')
		const sort = wrapper.find('.select[data-label="Sort order in this group"]')
		expect(sort.attributes('data-disabled')).toBe('no')
		expect(sort.attributes('data-value')).toBe('alphabetical')
		await sort.find('.option[data-value="random"]').trigger('click')
		await button(wrapper, 'Save').trigger('click')
		expect(wrapper.emitted('save')[0][0]).toMatchObject({
			id: 7,
			groupId: 11,
			groupSortBy: 'random',
		})
	})

	it('keeps a tile on the dashboard when No group is chosen again, and offers no move for a new tile or a tile in a group', async () => {
		const groups = [{ id: 11, title: 'Work apps', sortBy: 'alphabetical' }]
		const wrapper = mountEditor(caseSystem, { groups })
		await wrapper
			.find('.select[data-label="Group"] .option[data-value="11"]')
			.trigger('click')
		await wrapper
			.findAll('.select[data-label="Group"] .option')[0]
			.trigger('click')
		await button(wrapper, 'Save').trigger('click')
		expect(wrapper.emitted('save')[0][0]).not.toHaveProperty('groupId')
		expect(wrapper.emitted('save')[0][0]).not.toHaveProperty('groupSortBy')

		expect(
			mountEditor(null, { groups })
				.find('.text-field[data-label="Group"]')
				.exists(),
		).toBe(true)
		expect(
			mountEditor(caseSystem, {
				groups,
				groupName: 'Work apps',
				inGroup: true,
			})
				.find('.select[data-label="Group"]')
				.exists(),
		).toBe(false)
	})

	it('in a group, offers only a web address and none of what needs a tile of its own', async () => {
		const tile = {
			title: 'Intranet',
			linkType: 'url',
			linkValue: 'https://intranet.example.org',
		}
		const wrapper = mountEditor(tile, {
			groupName: 'Work apps',
			groupSort: 'alphabetical',
			inGroup: true,
		})
		expect(wrapper.find('[data-testid="tile-link-type"]').exists()).toBe(false)
		expect(
			wrapper.find('[data-testid="tile-mode"] input[value="app"]').element
				.disabled,
		).toBe(true)
		expect(
			wrapper
				.find('.text-field[data-label="Internal address (optional)"]')
				.exists(),
		).toBe(false)
		expect(wrapper.find('[data-test="tile-editor-opens-in"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('.tile-editor__health-ping').exists()).toBe(false)
		expect(wrapper.find('[data-testid="tile-in-group-hint"]').text()).toBe(
			'A tile in a group opens its web address in a new tab.',
		)
		expect(wrapper.find('.text-field[data-label="Web address"]').exists()).toBe(
			true,
		)
		expect(
			wrapper
				.find('.select[data-label="Sort order in this group"]')
				.attributes('data-value'),
		).toBe('alphabetical')

		await button(wrapper, 'Save').trigger('click')
		expect(wrapper.emitted('save')[0][0]).toMatchObject({
			title: 'Intranet',
			linkValue: 'https://intranet.example.org',
			groupSortBy: 'alphabetical',
		})
	})

	it('keeps the web address of an older app tile in a group', () => {
		const wrapper = mountEditor(
			{ title: 'Files', linkType: 'app', linkValue: 'files' },
			{ groupName: 'Work apps', inGroup: true },
		)
		expect(
			wrapper.find('.text-field[data-label="Web address"]').element.value,
		).toBe('files')
	})

	it('outside a group still offers the internal address and the check', () => {
		const wrapper = mountEditor(caseSystem)
		expect(
			wrapper
				.find('.text-field[data-label="Internal address (optional)"]')
				.exists(),
		).toBe(true)
		expect(wrapper.find('.tile-editor__health-ping').exists()).toBe(true)
		expect(wrapper.find('[data-testid="tile-in-group-hint"]').exists()).toBe(
			false,
		)
	})

	it('reads the last check under Check availability', async () => {
		const at = new Date()
		at.setHours(10, 40, 0, 0)
		fetchHealthPingBadge.mockResolvedValue({
			state: 'online',
			checkedAt: at.toISOString(),
		})
		const wrapper = mountEditor({
			...caseSystem,
			healthPingEnabled: true,
			healthUrl: 'https://zaak.example/health',
		})
		await flushPromises()

		expect(fetchHealthPingBadge).toHaveBeenCalledWith(7)
		expect(wrapper.find('.tile-editor__health-ping').text()).toContain(
			'Check availability',
		)
		expect(wrapper.find('[data-testid="tile-last-check"]').text()).toBe(
			'Reachable at the last check, today 10:40',
		)
	})

	it('reads the last check once the switch is turned on, and says not checked yet when the read fails', async () => {
		fetchHealthPingBadge.mockRejectedValue(new Error('404'))
		const wrapper = mountEditor(caseSystem)
		await flushPromises()
		expect(fetchHealthPingBadge).not.toHaveBeenCalled()

		await wrapper.find('.tile-editor__health-ping .switch').trigger('click')
		await flushPromises()
		expect(fetchHealthPingBadge).toHaveBeenCalledWith(7)
		expect(wrapper.find('[data-testid="tile-last-check"]').text()).toBe(
			'Not checked yet',
		)
	})

	it('shows no last check for a tile that is not saved yet', async () => {
		const wrapper = mountEditor(null)
		await wrapper.find('.tile-editor__health-ping .switch').trigger('click')
		await flushPromises()
		expect(fetchHealthPingBadge).not.toHaveBeenCalled()
		expect(wrapper.find('[data-testid="tile-last-check"]').exists()).toBe(false)
	})

	it('opens the icon list on demand and stores an uploaded icon as its URL', async () => {
		const wrapper = mountEditor(caseSystem)
		expect(wrapper.find('.icon-browser').exists()).toBe(false)
		await wrapper.find('[data-testid="tile-icon-choose"]').trigger('click')
		expect(wrapper.find('.icon-browser').exists()).toBe(true)

		await chooseIconSource(wrapper, 'file')
		expect(wrapper.find('.icon-browser').exists()).toBe(false)
		uploadFile.mockResolvedValue({
			url: '/apps/launchpad/resource/zaak.png',
			name: 'zaak.png',
			size: 10,
		})
		const input = wrapper.find('input[type="file"]')
		const file = new File(['x'], 'zaak.png', { type: 'image/png' })
		Object.defineProperty(input.element, 'files', { value: [file] })
		await input.trigger('change')
		await flushPromises()

		expect(uploadFile).toHaveBeenCalledWith(file)
		expect(wrapper.vm.form.icon).toBe('/apps/launchpad/resource/zaak.png')
		expect(wrapper.vm.form.iconType).toBe('url')
	})

	it('says so when the icon upload fails, and keeps the icon', async () => {
		uploadFile.mockRejectedValue(new Error('file_too_large'))
		const wrapper = mountEditor({
			...caseSystem,
			icon: 'M0 0h24v24H0z',
			iconType: 'svg',
		})
		await chooseIconSource(wrapper, 'file')
		const input = wrapper.find('input[type="file"]')
		Object.defineProperty(input.element, 'files', {
			value: [new File(['x'], 'big.png', { type: 'image/png' })],
		})
		await input.trigger('change')
		await flushPromises()

		expect(wrapper.find('[role="alert"]').text()).toBe(
			'The icon could not be uploaded.',
		)
		expect(wrapper.vm.form.icon).toBe('M0 0h24v24H0z')
	})

	it('opens the file chooser from Choose a file', async () => {
		const wrapper = mountEditor(caseSystem)
		await chooseIconSource(wrapper, 'file')
		const click = vi
			.spyOn(wrapper.find('input[type="file"]').element, 'click')
			.mockImplementation(() => {})
		await button(wrapper, 'Choose a file').trigger('click')
		expect(click).toHaveBeenCalled()
	})

	it('offers Icon, URL and File as the icon type, each with its own picker', async () => {
		const wrapper = mountEditor({
			...caseSystem,
			icon: 'M0 0h24v24H0z',
			iconType: 'svg',
		})
		const source = wrapper.find('[data-testid="tile-icon-source"]')
		expect(
			source
				.findAll('input[type="radio"]')
				.map((input) => input.element.value),
		).toEqual(['icon', 'url', 'file'])
		expect(source.find('input[value="icon"]').element.checked).toBe(true)
		expect(wrapper.find('[data-testid="tile-icon-choose"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="tile-icon-url"]').exists()).toBe(false)
		expect(wrapper.find('input[type="file"]').exists()).toBe(false)

		await chooseIconSource(wrapper, 'url')
		expect(wrapper.find('[data-testid="tile-icon-choose"]').exists()).toBe(false)
		await wrapper
			.find('[data-testid="tile-icon-url"]')
			.setValue(' https://example.com/zaak.svg ')
		expect(wrapper.vm.form.icon).toBe('https://example.com/zaak.svg')
		expect(wrapper.vm.form.iconType).toBe('url')

		await chooseIconSource(wrapper, 'file')
		expect(wrapper.find('[data-testid="tile-icon-url"]').exists()).toBe(false)
		expect(wrapper.find('input[type="file"]').exists()).toBe(true)
	})

	it('opens on the icon type the stored icon has', () => {
		const source = (icon) =>
			mountEditor({ ...caseSystem, icon, iconType: 'url' }).find(
				'[data-testid="tile-icon-source"] input:checked',
			).element.value
		expect(source('/apps/launchpad/resource/zaak.png')).toBe('file')
		expect(source('/index.php/apps/launchpad/resource/zaak.png')).toBe('file')
		expect(source('https://example.com/zaak.svg')).toBe('url')
		expect(source('M0 0h24v24H0z')).toBe('icon')
	})
})
