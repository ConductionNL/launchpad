/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The start page declares its create action for the top bar (REQ-DCA-003):
 * one hidden `[data-page-create]` link, its label in the reader's language,
 * its path under this Nextcloud's root; nothing without a usable action.
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import DashboardCreateAction from '../DashboardCreateAction.vue'

const language = { code: 'nl' }

vi.mock('@nextcloud/l10n', () => ({
	getLanguage: () => language.code,
	t: (_app, text) => text,
}))
vi.mock('@nextcloud/router', () => ({ getRootUrl: () => '/nc' }))

const lead = {
	label: { nl: 'Nieuwe lead', en: 'New lead' },
	href: '/index.php/apps/pipelinq/leads?action=create',
}

function mountWith(dashboard) {
	return mount(DashboardCreateAction, { props: { dashboard } })
}

beforeEach(() => {
	language.code = 'nl'
})

describe('DashboardCreateAction', () => {
	it("REQ-DCA-003: declares the action as one hidden link in the reader's language", () => {
		const link = mountWith({ createAction: lead }).find('[data-page-create]')
		expect(link.exists()).toBe(true)
		expect(link.element.tagName).toBe('A')
		expect(link.attributes('hidden')).toBeDefined()
		expect(link.text()).toBe('Nieuwe lead')
		expect(link.attributes('href')).toBe(
			'/nc/index.php/apps/pipelinq/leads?action=create',
		)
	})

	it('REQ-DCA-003: an English reader gets the English label', () => {
		language.code = 'en'
		expect(
			mountWith({ createAction: lead }).find('[data-page-create]').text(),
		).toBe('New lead')
	})

	it('REQ-DCA-003: a plain text label is used as it is', () => {
		const wrapper = mountWith({
			createAction: {
				label: 'Nieuwe klus',
				href: '/index.php/apps/planninq/',
			},
		})
		expect(wrapper.find('[data-page-create]').text()).toBe('Nieuwe klus')
	})

	it.each([
		['no dashboard', null],
		['no create action', { name: 'Mijn dag' }],
		[
			'an action on another host',
			{ createAction: { label: 'Nieuw', href: '//example.com/new' } },
		],
		[
			'an action without a path',
			{ createAction: { label: 'Nieuw', href: 'javascript:alert(1)' } },
		],
		[
			'an empty label',
			{
				createAction: {
					label: { nl: ' ' },
					href: '/index.php/apps/pipelinq/',
				},
			},
		],
	])('REQ-DCA-003: declares nothing with %s', (_name, dashboard) => {
		expect(mountWith(dashboard).find('[data-page-create]').exists()).toBe(false)
	})
})
