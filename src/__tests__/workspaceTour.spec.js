/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * runtime-shell REQ-SHELL-010: the first-visit tour teaches the dashboards in
 * the More menu: open More, switch, star, create, edit. It then points at the
 * Flows menu entry (hydra gate-70), as a stop the person may skip.
 */

import { describe, expect, it } from 'vitest'
import nl from '../../l10n/nl.json'
import manifest from '../manifest.json'

describe('the Workspace tour in src/manifest.json', () => {
	const tour = manifest.walkthrough.tours.find(
		(candidate) => candidate.id === 'launchpad:getting-started',
	)

	it('walks open More, switch, star, create and edit, in that order, then points at Flows', () => {
		expect(tour.steps.map((step) => step.id)).toEqual([
			'open-more',
			'switch',
			'favourite',
			'create',
			'edit',
			'see-flows',
		])
	})

	it('anchors every step on the real control, never the centre of the page', () => {
		expect(tour.steps.map((step) => step.target)).toEqual([
			{ kind: 'element', ref: 'launchpad-more-menu' },
			{ kind: 'element', ref: 'launchpad-more-menu-dashboard-list' },
			{ kind: 'element', ref: 'launchpad-more-menu-star' },
			{ kind: 'element', ref: 'launchpad-more-menu-item-new-dashboard' },
			{ kind: 'element', ref: 'launchpad-more-menu-item-edit' },
			{ kind: 'nav-item', ref: 'Flows' },
		])
		tour.steps.forEach((step) => expect(step.placement).not.toBe('center'))
	})

	it('moves on from step 1 when More is opened, and offers no Next before that', () => {
		const [first] = tour.steps
		expect(first.title).toBe('Your dashboards are under More')
		expect(first.task).toBe('Open More')
		expect(first.advanceOn).toEqual({ type: 'click-target' })
		expect(first.allowManualNext).toBeUndefined()
	})

	it('skips the star, create and edit steps for a person who lacks that control', () => {
		const byId = Object.fromEntries(tour.steps.map((step) => [step.id, step]))
		expect(byId.switch.optional).toBeUndefined()
		expect(byId.favourite.optional).toBe(true)
		expect(byId.create.optional).toBe(true)
		expect(byId.edit.optional).toBe(true)
	})

	it('moves on from Edit when the person chooses it, or with Next', () => {
		const edit = tour.steps.find((step) => step.id === 'edit')
		expect(edit.advanceOn).toEqual({ type: 'click-target' })
		expect(edit.allowManualNext).toBe(true)
	})

	it('ends on an optional Flows stop that never asks the person to build a flow', () => {
		const last = tour.steps[tour.steps.length - 1]
		expect(last.id).toBe('see-flows')
		expect(last.advanceOn).toEqual({ type: 'route-match', route: 'Flows' })
		expect(last.allowManualNext).toBe(true)
		expect(last.optional).toBe(true)
	})

	it('is version 3, so a person who finished the old tour sees this one once', () => {
		expect(manifest.walkthrough.version).toBe(3)
		expect(manifest.walkthrough.completionConfigKey).toBe(
			'walkthrough_completed_version',
		)
	})

	it('has a Dutch line for every title, body and task', () => {
		const strings = tour.steps.flatMap((step) =>
			[step.title, step.body, step.task].filter(Boolean),
		)
		strings.forEach((text) => expect(nl.translations[text], text).toBeTruthy())
	})

	it('writes no em-dash and no Title Case', () => {
		tour.steps.forEach((step) => {
			const text = [step.title, step.body, step.task].filter(Boolean).join(' ')
			expect(text).not.toMatch(/[—]|--/)
			expect(step.title).toMatch(/^[A-Z][^A-Z]*(More)?[^A-Z]*$/)
		})
	})
})
