/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/widget-menu-actions/specs/widgets/spec.md#requirement-a-placement-adds-its-own-actions-to-its-reader-menu
 */

import { describe, expect, it, vi } from 'vitest'
import { linkAvailable, linkedApp, placementMenuActions } from '../placementMenuActions.js'

const roots = { humaniq: '/apps/humaniq', pipelinq: '/custom_apps/pipelinq' }

const placement = (menuActions) => ({ id: 7, content: { menuActions } })

describe('placementMenuActions', () => {
	it('lists a link action and opens its link when chosen', () => {
		const navigate = vi.fn()
		const entries = placementMenuActions(
			placement([{ label: 'Uren boeken', icon: 'ClockPlusOutline', href: '/apps/humaniq/mijn/uren' }]),
			{ navigate, roots },
		)
		expect(entries.map(({ label, icon }) => ({ label, icon }))).toEqual([{ label: 'Uren boeken', icon: 'ClockPlusOutline' }])
		entries[0].run()
		expect(navigate).toHaveBeenCalledWith('/apps/humaniq/mijn/uren')
	})

	it('hands an event action to the dispatch through the header-action resolver', () => {
		const dispatch = vi.fn()
		const entries = placementMenuActions(placement([{ label: 'Vandaag', event: 'calendar:today' }]), { dispatch, roots })
		expect(entries).toHaveLength(1)
		entries[0].run()
		expect(dispatch).toHaveBeenCalledTimes(1)
		expect(dispatch.mock.calls[0][0]).toEqual({ type: 'event', event: 'calendar:today', payload: null })
	})

	it('adds nothing for a placement without menu actions', () => {
		expect(placementMenuActions({ id: 1, content: {} }, { roots })).toEqual([])
		expect(placementMenuActions(null, { roots })).toEqual([])
	})

	it('resolves a language-map label for the reader', () => {
		const text = (value) => (typeof value === 'object' ? value.en : value)
		const entries = placementMenuActions(
			placement([{ label: { nl: 'Nieuwe lead', en: 'New lead' }, href: '/apps/pipelinq/leads?new=1' }]),
			{ text, roots },
		)
		expect(entries[0].label).toBe('New lead')
	})

	it('hides a link into an app the reader does not have', () => {
		const entries = placementMenuActions(
			placement([
				{ label: 'Issue melden', href: '/apps/dossiq/cases?new=1' },
				{ label: 'Nieuwe lead', href: '/apps/pipelinq/leads?new=1' },
			]),
			{ roots },
		)
		expect(entries.map((entry) => entry.label)).toEqual(['Nieuwe lead'])
	})

	it('keeps declared order and skips entries without a label or a target', () => {
		const entries = placementMenuActions(
			placement([
				{ label: '', href: '/apps/humaniq/x' },
				{ label: 'Geen doel' },
				{ label: 'B', event: 'b' },
				{ label: 'A', href: '/apps/humaniq/a' },
			]),
			{ roots },
		)
		expect(entries.map((entry) => entry.label)).toEqual(['B', 'A'])
	})
})

describe('linkedApp and linkAvailable', () => {
	it('reads the app from a Nextcloud link', () => {
		expect(linkedApp('/apps/pipelinq/leads?new=1')).toBe('pipelinq')
		expect(linkedApp('/index.php/apps/calendar/new')).toBe('calendar')
		expect(linkedApp('https://example.org/apps/mail/compose')).toBe('mail')
		expect(linkedApp('/settings/user')).toBe('')
	})

	it('shows a link whose app is unknown or listed, and hides one that is not listed', () => {
		expect(linkAvailable('/settings/user', roots)).toBe(true)
		expect(linkAvailable('/apps/mail/compose', null)).toBe(true)
		expect(linkAvailable('/apps/humaniq/mijn', roots)).toBe(true)
		expect(linkAvailable('/apps/mail/compose', roots)).toBe(false)
	})
})
