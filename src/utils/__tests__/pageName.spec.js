/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-page-name/specs/manifest-routing/spec.md
 */

import { afterEach, describe, expect, it } from 'vitest'
import { PAGE_NAME_ATTR, publishPageName } from '../pageName.js'

const read = () => document.documentElement.getAttribute(PAGE_NAME_ATTR)

afterEach(() => {
	document.documentElement.removeAttribute(PAGE_NAME_ATTR)
})

describe('publishPageName', () => {
	it('publishes the trimmed name on the root element', () => {
		publishPageName(' Dashboard ')
		expect(read()).toBe('Dashboard')
	})

	it('takes the name away for an empty or missing name', () => {
		publishPageName('Dashboard')
		publishPageName('')
		expect(read()).toBe(null)
		publishPageName('Dashboard')
		publishPageName(undefined)
		expect(read()).toBe(null)
		publishPageName('Dashboard')
		publishPageName('   ')
		expect(read()).toBe(null)
	})

	it('renames when the page changes', () => {
		publishPageName('Dashboard')
		publishPageName('Team registratie')
		expect(read()).toBe('Team registratie')
	})
})
