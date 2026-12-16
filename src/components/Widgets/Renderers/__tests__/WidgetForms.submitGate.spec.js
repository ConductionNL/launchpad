/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every content form CnAddWidgetModal hosts must expose `validate()`: without
 * it the modal reads the `__no-active-form__` sentinel and the Add button stays
 * disabled. A form whose defaults are complete must pass `validate()` as it
 * opens, so a new widget can be added without touching a field.
 */

import { flushPromises, mount, shallowMount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	translate: (_app, text) => text,
	translatePlural: (_app, one) => one,
}))
vi.mock('@nextcloud/axios', () => {
	const ok = () => Promise.resolve({ data: {} })
	return { default: { get: ok, post: ok, put: ok, delete: ok } }
})
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url) => url,
	generateOcsUrl: (url) => url,
	imagePath: (_app, file) => file,
}))

const forms = import.meta.glob('../*Form.vue', { eager: true })

/**
 * Forms that need the author's input before the widget makes sense, so
 * `validate()` may report an error on open.
 */
const NEEDS_INPUT = {
	'CalendarWidgetForm.vue': 'a calendar or an ICS address',
	'IframeWidgetForm.vue': 'the address of the page to embed',
	'ImageWidgetForm.vue': 'a picture',
	'LiveTileWidgetForm.vue': 'a connection to read the number from',
	'SectionHeadingWidgetForm.vue': 'a heading title',
	'StatusReportWidgetForm.vue': 'a register and schema',
	'VideoWidgetForm.vue': 'the address of the video',
	'WeatherWidgetForm.vue': 'a location',
}

/**
 * Forms whose `validate()` forwards to the shared nextcloud-vue form they
 * wrap; the unit-test alias stubs that library, so the wrapped form gets a
 * stand-in that answers like the real one on an empty form.
 */
const WRAPPED = {
	'VideoWidgetForm.vue': {
		CnVideoWidgetForm: {
			template: '<div />',
			methods: { validate: () => ['Enter a video address'] },
		},
	},
}

const entries = Object.entries(forms).map(([path, mod]) => [
	path.replace('../', ''),
	mod.default,
])

/**
 * @param {string} file The form's file name.
 * @param {object} Form The form component.
 * @return {Promise<object>} The mounted wrapper, after pending promises settle.
 */
async function mountForm(file, Form) {
	const wrapper = WRAPPED[file]
		? mount(Form, { global: { stubs: WRAPPED[file] } })
		: shallowMount(Form)
	await flushPromises()
	return wrapper
}

describe('widget content forms and the add-widget submit gate', () => {
	it('finds the forms', () => {
		expect(entries.length).toBeGreaterThan(20)
	})

	it.each(entries)('%s exposes validate()', async (file, Form) => {
		const wrapper = await mountForm(file, Form)

		expect(typeof wrapper.vm.validate).toBe('function')
		expect(Array.isArray(wrapper.vm.validate())).toBe(true)
	})

	it.each(entries.filter(([file]) => !(file in NEEDS_INPUT)))(
		'%s can be added with its defaults',
		async (file, Form) => {
			const wrapper = await mountForm(file, Form)

			expect(wrapper.vm.validate()).toEqual([])
		},
	)

	it.each(entries.filter(([file]) => file in NEEDS_INPUT))(
		'%s asks for its required input first',
		async (file, Form) => {
			const wrapper = await mountForm(file, Form)

			expect(wrapper.vm.validate().length).toBeGreaterThan(0)
		},
	)
})
