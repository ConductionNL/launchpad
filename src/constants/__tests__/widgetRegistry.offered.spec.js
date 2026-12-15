/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Add widget offers a widget only where the app it reads from is enabled
 * (#3485, #3733).
 *
 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-picker-offers-the-wiki-only-where-it-can-work-req-wiki-004
 */

import { describe, expect, it } from 'vitest'
import {
	getWidgetTypeEntry,
	offeredForViewer,
	shownForViewer,
} from '../widgetRegistry.js'

describe('offeredForViewer (#3485, #3733)', () => {
	it('offers the Activity widgets only with Activity, Communities only with Talk', () => {
		for (const type of [
			'colleague-activity',
			'recent-work',
			'activity-report',
		]) {
			expect(offeredForViewer(getWidgetTypeEntry(type), {}), type).toBe(false)
			expect(
				offeredForViewer(getWidgetTypeEntry(type), { activity: true }),
				type,
			).toBe(true)
		}
		expect(
			offeredForViewer(getWidgetTypeEntry('communities'), { activity: true }),
		).toBe(false)
		expect(
			offeredForViewer(getWidgetTypeEntry('communities'), { spreed: true }),
		).toBe(true)
	})

	it('offers the Assistant only with Hermiq (#3733)', () => {
		expect(offeredForViewer(getWidgetTypeEntry('ai-assistant'), {})).toBe(false)
		expect(
			offeredForViewer(getWidgetTypeEntry('ai-assistant'), { hermiq: false }),
		).toBe(false)
		expect(
			offeredForViewer(getWidgetTypeEntry('ai-assistant'), { hermiq: true }),
		).toBe(true)
	})

	it('offers a GraphQL widget when one of its apps is enabled, also under a renamed id', () => {
		// As nextcloud-vue registers spend-analytics (the test stub leaves `requires` out).
		const spend = { requires: { graphql: ['financeq', 'procest'] } }
		expect(offeredForViewer(spend, {})).toBe(false)
		expect(offeredForViewer(spend, { financeq: true })).toBe(true)
		expect(offeredForViewer(spend, { dossiq: 'procest' })).toBe(true)
		expect(offeredForViewer(spend, { dossiq: false, financeq: false })).toBe(
			false,
		)
	})

	it('reads the app of a GraphQL source named app:source or app.source (#3907)', () => {
		// As nextcloud-vue registers tasks, and as the specs write sources (openregister.auditTrail).
		const tasks = { requires: { graphql: ['openregister:flow-tasks'] } }
		expect(offeredForViewer(tasks, { openregister: true })).toBe(true)
		expect(offeredForViewer(tasks, { openregister: false })).toBe(false)
		expect(offeredForViewer(tasks, {})).toBe(false)
		const audit = {
			requires: {
				graphql: ['openregister.auditTrail', 'shillinq.retentionRules'],
			},
		}
		expect(offeredForViewer(audit, { shillinq: true })).toBe(true)
		expect(
			offeredForViewer(audit, { openregister: false, shillinq: false }),
		).toBe(false)
		expect(
			offeredForViewer(
				{ requires: { graphql: ['procest:cases'] } },
				{ dossiq: 'procest' },
			),
		).toBe(true)
	})

	it('keeps a placed widget of a GraphQL source on the page while its app is enabled (#3907)', () => {
		const sharedWithMe = {
			requires: { graphql: ['openregister:shared-with-me'] },
		}
		expect(shownForViewer(sharedWithMe, { openregister: true })).toBe(true)
		expect(shownForViewer(sharedWithMe, {})).toBe(false)
	})

	it('still offers a widget that needs no app', () => {
		expect(offeredForViewer(getWidgetTypeEntry('clock'), {})).toBe(true)
		expect(offeredForViewer(null, {})).toBe(true)
		expect(offeredForViewer({ requires: { graphql: [] } }, undefined)).toBe(true)
	})
})

describe('shownForViewer: a placed widget that explains itself stays', () => {
	it('keeps a placed Recent work and Communities without their app, and still does not offer them', () => {
		// widgets "Without the Activity app"; communities-widget REQ-COMM-004.
		for (const type of ['recent-work', 'communities']) {
			expect(shownForViewer(getWidgetTypeEntry(type), {}), type).toBe(true)
			expect(offeredForViewer(getWidgetTypeEntry(type), {}), type).toBe(false)
		}
	})

	it('keeps a placed Assistant without Hermiq and a placed Spend analytics without financeq, offering neither', () => {
		// launchpad-ai-dashboard-assistant REQ-ADA-004; launchpad-spend-analytics-widget REQ-SAW-005.
		for (const type of ['ai-assistant', 'spend-analytics']) {
			expect(getWidgetTypeEntry(type)?.explainsWithoutApp, type).toBe(true)
			expect(shownForViewer(getWidgetTypeEntry(type), {}), type).toBe(true)
		}
		expect(offeredForViewer(getWidgetTypeEntry('ai-assistant'), {})).toBe(false)
		expect(
			offeredForViewer(
				{
					...getWidgetTypeEntry('spend-analytics'),
					requires: { graphql: ['financeq', 'procest'] },
				},
				{},
			),
		).toBe(false)
	})

	it('leaves out a placed widget of a missing app that does not explain itself', () => {
		for (const type of ['colleague-activity', 'activity-report', 'wiki-pages']) {
			expect(shownForViewer(getWidgetTypeEntry(type), {}), type).toBe(false)
		}
		expect(
			shownForViewer(getWidgetTypeEntry('wiki-pages'), { openregister: true }),
		).toBe(true)
	})

	it('shows every widget that needs no app', () => {
		expect(shownForViewer(getWidgetTypeEntry('clock'), {})).toBe(true)
		expect(shownForViewer(null, {})).toBe(true)
	})
})

describe('one Title field (#3488)', () => {
	it('lets Communities and Container own their title, so Set up widget shows no second one', () => {
		const entry = getWidgetTypeEntry
		expect(entry('communities').ownsTitle).toBe(true)
		expect(entry('container').ownsTitle).toBe(true)
		expect(entry('tabs').ownsTitle).toBe(true)
		expect(entry('clock').ownsTitle).toBeUndefined()
	})
})
