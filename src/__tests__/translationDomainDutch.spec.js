/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * i18n-translation-domain, rendered: the shipped Dutch browser catalogue
 * (l10n/nl.js, registered the way the page registers it) reaches the Health
 * panel, the health badge and the widget context menu, because their t()
 * calls use the domain that catalogue registers under. A component that
 * asked another domain would render the English source here.
 */

import { flushPromises, mount } from '@vue/test-utils'
import * as fs from 'fs'
import * as path from 'path'
import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest'
import * as vm from 'vm'
import HealthPanel from '../components/admin/HealthPanel.vue'
import HealthPingBadge from '../components/HealthPingBadge.vue'
import TabsWidget from '../components/Widgets/Renderers/TabsWidget.vue'
import WidgetContextMenu from '../components/Widgets/WidgetContextMenu.vue'

vi.mock('../services/api.js', () => ({
	api: {
		// Never answers: the panel stays in its checking state.
		getAdminHealth: vi.fn(() => new Promise(() => {})),
	},
}))
vi.mock('../services/healthPingClient.js', () => ({
	fetchHealthPingBadge: vi.fn(() => new Promise(() => {})),
}))

const L10N = path.resolve(__dirname, '../../l10n')

let registeredDomain = null

/**
 * Runs l10n/nl.js as the browser does and puts what it registers into the
 * registry @nextcloud/l10n reads, under the domain the file names.
 */
function registerDutch() {
	const source = fs.readFileSync(path.join(L10N, 'nl.js'), 'utf8')
	vm.runInNewContext(source, {
		OC: {
			L10N: {
				register: (app, translations) => {
					registeredDomain = app
					globalThis._oc_l10n_registry_translations[app] = translations
					globalThis._oc_l10n_registry_plural_functions[app] = (n) =>
						n === 1 ? 0 : 1
				},
			},
		},
	})
}

let previousLanguage

beforeAll(() => {
	globalThis._oc_l10n_registry_translations ??= {}
	globalThis._oc_l10n_registry_plural_functions ??= {}
	previousLanguage = globalThis._nc_l10n_language
	globalThis._nc_l10n_language = 'nl'
	registerDutch()
})

afterAll(() => {
	delete globalThis._oc_l10n_registry_translations[registeredDomain]
	delete globalThis._oc_l10n_registry_plural_functions[registeredDomain]
	globalThis._nc_l10n_language = previousLanguage
})

describe('i18n-translation-domain in the active locale (nl)', () => {
	it('the shipped Dutch catalogue registers under launchpad', () => {
		expect(registeredDomain).toBe('launchpad')
	})

	it('renders the Health panel in Dutch', async () => {
		const wrapper = mount(HealthPanel, {
			global: {
				stubs: {
					CnSettingsSection: {
						props: ['name', 'description'],
						template:
							'<section><h2 class="name">{{ name }}</h2><p class="description">{{ description }}</p><slot /></section>',
					},
					NcButton: {
						template: '<button class="recheck"><slot /></button>',
					},
				},
			},
		})
		await flushPromises()
		expect(wrapper.find('.name').text()).toBe('Status')
		expect(wrapper.find('.description').text()).toBe('Controleren…')
		expect(wrapper.find('.recheck').text()).toBe('Opnieuw controleren')
	})

	it('names the health badge states in Dutch', () => {
		const wrapper = mount(HealthPingBadge, { props: { placementId: null } })
		const said = ['online', 'degraded', 'offline'].map((state) => {
			wrapper.vm.state = state
			return wrapper.vm.stateLabel
		})
		expect(said).toEqual(['Online', 'Verminderd', 'Offline'])
	})

	it('renders the widget context menu entry "Who sees this widget?" in Dutch', () => {
		const wrapper = mount(WidgetContextMenu, {
			props: { top: 100, left: 200 },
			global: {
				stubs: {
					CnContextMenu: { template: '<div><slot /></div>' },
					NcActionButton: {
						template:
							'<button class="item" v-bind="$attrs"><slot /></button>',
					},
				},
			},
		})
		const item = wrapper.find('[data-testid="ctx-visibility-rules"]')
		expect(item.exists()).toBe(true)
		expect(item.text()).toBe('Wie ziet deze widget?')
	})

	// platform-baseline 'Dutch user': an empty state reads Dutch too.
	it('shows the empty tabs widget in Dutch', () => {
		const wrapper = mount(TabsWidget, {
			props: { content: { tabs: [] }, placement: { id: 9 } },
			global: { stubs: { ContainerWidget: true } },
		})
		expect(wrapper.text()).toContain(
			'Nog geen tabbladen. Voeg er een toe in de instellingen van de widget.',
		)
	})
})
