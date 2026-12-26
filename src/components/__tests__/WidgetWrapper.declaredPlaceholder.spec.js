/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Once the page has taken over, each card waits in the shape the shell drew
 * (REQ-FPS-009): the mounted WidgetWrapper hands CnWidgetWrapper the same
 * declared shape the server resolves for the shared fixture
 * (tests/fixtures/widget-placeholders.json, FirstPaintShellPlaceholderTest).
 */

import { shallowMount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import WidgetWrapper from '../WidgetWrapper.vue'

const fixture = JSON.parse(
	readFileSync(
		resolve(__dirname, '../../../tests/fixtures/widget-placeholders.json'),
		'utf8',
	),
)
const caseNamed = (name) => fixture.cases.find((c) => c.name === name)

/**
 * @param {object} placement The placement.
 * @param {object} widget The catalogue entry.
 * @return {string} The shape the mounted card waits in.
 */
function mountedShape(placement, widget) {
	const wrapper = shallowMount(WidgetWrapper, {
		propsData: { placement: { id: 7, styleConfig: {}, ...placement }, widget },
		mocks: { t: (_app, key) => key },
		global: {
			stubs: {
				CnWidgetWrapper: {
					props: ['placeholder', 'loading'],
					template:
						'<div :data-shape="placeholder && placeholder.shape" :data-loading="String(loading)"><slot /></div>',
				},
				LazyMount: false,
				WidgetErrorBoundary: false,
				WidgetMenuActionsRelay: false,
			},
		},
	})
	expect(wrapper.find('[data-loading]').attributes('data-loading')).toBe('true')
	return wrapper.find('[data-shape]').attributes('data-shape')
}

describe("the mounted card waits in the shell's declared shape (REQ-FPS-009)", () => {
	// @spec openspec/specs/first-paint-shell/spec.md#requirement-the-placeholder-shape-comes-from-the-widgets-declaration-req-fps-009
	it('draws one block for a chart, the type nextcloud-vue declares as block', () => {
		const expected = caseNamed("a registry type uses the library's declaration")
		expect(expected.expected).toBe('block')
		expect(mountedShape({ widgetId: 'chart' }, { title: 'Chart' })).toBe(
			expected.expected,
		)
	})

	// @spec openspec/specs/first-paint-shell/spec.md#requirement-the-placeholder-shape-comes-from-the-widgets-declaration-req-fps-009
	it('draws rows for shillinq and a number block for opencatalogi, as their classes declare', () => {
		const shillinq = caseNamed('a Conduction Nextcloud widget declaring rows')
		const opencatalogi = caseNamed(
			'a Conduction Nextcloud widget declaring counter',
		)
		expect(
			mountedShape(
				{ widgetId: shillinq.widgetId },
				{ title: 'Revenue this month', ...shillinq.catalogue },
			),
		).toBe('rows')
		expect(
			mountedShape(
				{ widgetId: opencatalogi.widgetId },
				{ title: 'Retention review', ...opencatalogi.catalogue },
			),
		).toBe('counter')
	})
})
