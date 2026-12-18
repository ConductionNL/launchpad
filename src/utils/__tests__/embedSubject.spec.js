/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One name for an embed token's widget (#3863) and its revocation reason in
 * the Revoke dialog's words (#3865).
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	embedWidgetName,
	embedWidgetOptions,
	ensureWidgetCatalog,
	revokeReasonLabel,
	widgetCatalog,
} from '../embedSubject.js'

const CATALOG = [{ id: 'user_status', title: 'Recent statuses' }]

describe('embedSubject', () => {
	it('names a widget from another app by its catalog title, not its ids', () => {
		const placements = [{ id: 97, widgetId: 'user_status' }]
		expect(embedWidgetName(97, placements, CATALOG)).toBe('Recent statuses')
		expect(embedWidgetName('97', placements, CATALOG)).toBe('Recent statuses')
	})

	it('prefers the title the author gave', () => {
		expect(
			embedWidgetName(
				5,
				[{ id: 5, widgetId: 'user_status', customTitle: 'Status' }],
				CATALOG,
			),
		).toBe('Status')
	})

	it('names a widget inside a container by its trail', () => {
		const placements = [
			{
				id: 43,
				widgetId: 'container',
				customTitle: 'Werk',
				content: {
					placements: [{ type: 'tile', uuid: '43-0', tileTitle: 'Mail' }],
				},
			},
		]
		expect(embedWidgetOptions(placements, [])).toEqual([
			{ id: 43, label: 'Werk' },
			{ id: '43.43-0', label: 'Werk › Mail' },
		])
		expect(embedWidgetName('43.43-0', placements, [])).toBe('Werk › Mail')
	})

	it('names a Launchpad widget by its type once the registry is in, where no dashboard loaded it (#3863)', async () => {
		const placements = [{ id: 7, widgetId: 'recent-work' }]
		await ensureWidgetCatalog()
		expect(embedWidgetName(7, placements, [])).toBe('Recent work')
	})

	it('answers empty for a widget not among the placements', () => {
		expect(embedWidgetName(1, [], CATALOG)).toBe('')
	})

	it('labels every revocation reason as the Revoke dialog does, an unknown code as is', () => {
		expect(revokeReasonLabel('compromised')).toBe('The token was exposed')
		expect(revokeReasonLabel('no_longer_needed')).toBe('No longer needed')
		expect(revokeReasonLabel('host_decommissioned')).toBe(
			'The embedding site is gone',
		)
		expect(revokeReasonLabel('other')).toBe('Other')
		expect(revokeReasonLabel('re-issued')).toBe('re-issued')
		expect(revokeReasonLabel(null)).toBe('')
	})

	it('has no catalog where no store runs', () => {
		expect(widgetCatalog()).toEqual([])
	})
})
