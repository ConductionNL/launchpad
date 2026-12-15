/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The seeded start page's own headings read in the reader's language
 * (REQ-DWB-008): a Dutch reader gets "Vandaag aan het werk", not "At work today".
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

const DUTCH = {
	'At work today': 'Vandaag aan het werk',
	'Calendar and where you left off': 'Agenda en waar je gebleven was',
	'First thing today': 'Vandaag eerst',
}
vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	t: (_app, text) => DUTCH[text] ?? text,
	translate: (_app, text) => DUTCH[text] ?? text,
}))

import SectionHeadingWidget from '../../components/Widgets/Renderers/SectionHeadingWidget.vue'
import { catalogueText } from '../catalogueText.js'

describe('catalogueText', () => {
	it('gives the catalogue text and keeps an unknown text as written', () => {
		expect(catalogueText('First thing today', {})).toBe('Vandaag eerst')
		expect(catalogueText('Samenwerken', {})).toBe('Samenwerken')
		expect(catalogueText('', {})).toBe('')
	})

	it('keeps every text as written with headerTextAsWritten', () => {
		expect(
			catalogueText('First thing today', { headerTextAsWritten: true }),
		).toBe('First thing today')
	})
})

describe('SectionHeadingWidget in the reader language', () => {
	it('draws the seeded heading and its line in Dutch', () => {
		const wrapper = mount(SectionHeadingWidget, {
			props: {
				content: {
					title: 'At work today',
					description: 'Calendar and where you left off',
				},
			},
		})
		expect(wrapper.find('h2').text()).toBe('Vandaag aan het werk')
		expect(wrapper.find('p').text()).toBe('Agenda en waar je gebleven was')
	})
})
