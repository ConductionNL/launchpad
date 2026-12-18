/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WeatherProviderSettings (#3790): the weather provider on the admin page,
 * with a write-only API key that a save without a typed key leaves alone.
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
 */

import { showError } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import WeatherProviderSettings from '../WeatherProviderSettings.vue'
import { api } from '../../../services/api.js'

vi.mock('../../../services/api.js', () => ({
	api: {
		getWeatherProvider: vi.fn(),
		updateWeatherProvider: vi.fn(),
	},
}))

vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

/**
 * A field stub that round-trips `v-model` through a real `<input>`.
 *
 * @param {string} name The component it stands in for.
 * @return {object}
 */
function fieldStub(name) {
	return {
		name,
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		template:
			'<input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
	}
}

const stubs = {
	NcTextField: fieldStub('NcTextField'),
	NcPasswordField: fieldStub('NcPasswordField'),
	NcButton: {
		name: 'NcButton',
		props: ['type', 'variant', 'disabled'],
		emits: ['click'],
		template:
			'<button type="button" @click="$emit(\'click\')"><slot /></button>',
	},
}

const STORED = {
	providerUrl: 'https://weather.example/?q={location}&key={apiKey}',
	apiKeyConfigured: true,
}

/**
 * Mount against a server answer and let `load()` settle.
 *
 * @param {object} provider What `getWeatherProvider` answers.
 * @return {Promise<object>}
 */
async function mountWith(provider) {
	api.getWeatherProvider.mockResolvedValue({ data: provider })
	const wrapper = mount(WeatherProviderSettings, { global: { stubs } })
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	vi.clearAllMocks()
	api.updateWeatherProvider.mockImplementation((payload) =>
		Promise.resolve({
			data: {
				providerUrl:
					'providerUrl' in payload
						? payload.providerUrl
						: STORED.providerUrl,
				apiKeyConfigured: 'apiKey' in payload ? payload.apiKey !== '' : true,
			},
		}),
	)
})

describe('WeatherProviderSettings', () => {
	it('fills the URL but never the key', async () => {
		const wrapper = await mountWith(STORED)
		expect(
			wrapper.find('[data-test="weather-provider-url"]').element.value,
		).toBe(STORED.providerUrl)
		expect(
			wrapper.find('[data-test="weather-provider-key"]').element.value,
		).toBe('')
		expect(
			wrapper.find('[data-test="weather-provider-key-status"]').text(),
		).toBe('A key is set. Enter a new one to replace it.')
		expect(
			wrapper.attributes('id')
				|| wrapper.find('#section-weather-provider').exists(),
		).toBeTruthy()
	})

	it('leaves the stored key alone when the key field is empty on save', async () => {
		const wrapper = await mountWith(STORED)
		await wrapper
			.find('[data-test="weather-provider-url"]')
			.setValue(' https://other.example/{location} ')
		await wrapper.find('form').trigger('submit')
		await flushPromises()
		expect(api.updateWeatherProvider).toHaveBeenCalledWith({
			providerUrl: 'https://other.example/{location}',
		})
	})

	it('sends a typed key and empties the field after the save', async () => {
		const wrapper = await mountWith({ providerUrl: '', apiKeyConfigured: false })
		expect(
			wrapper.find('[data-test="weather-provider-remove-key"]').exists(),
		).toBe(false)
		await wrapper.find('[data-test="weather-provider-key"]').setValue('secret')
		await wrapper.find('form').trigger('submit')
		await flushPromises()
		expect(api.updateWeatherProvider.mock.calls[0][0].apiKey).toBe('secret')
		expect(
			wrapper.find('[data-test="weather-provider-key"]').element.value,
		).toBe('')
		expect(
			wrapper.find('[data-test="weather-provider-remove-key"]').exists(),
		).toBe(true)
	})

	it('removes only the key with its own button', async () => {
		const wrapper = await mountWith(STORED)
		await wrapper
			.find('[data-test="weather-provider-remove-key"]')
			.trigger('click')
		await flushPromises()
		expect(api.updateWeatherProvider).toHaveBeenCalledWith({ apiKey: '' })
		expect(
			wrapper.find('[data-test="weather-provider-key-status"]').text(),
		).toBe('No key is set. Add one if the provider asks for it.')
	})

	it('says why a URL was refused', async () => {
		const wrapper = await mountWith(STORED)
		api.updateWeatherProvider.mockRejectedValueOnce({
			response: { status: 400 },
		})
		await wrapper.find('form').trigger('submit')
		await flushPromises()
		expect(showError).toHaveBeenCalledWith(
			'The provider URL must start with https:// or http://.',
		)
	})
})
