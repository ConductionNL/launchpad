/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The publication helpers: how a version's moment is worded, the
 * publication fields read from a dashboard (with the old status-only shape),
 * and the state of a row in the Versions tab (publication-is-a-version).
 */

import { describe, expect, it, vi } from 'vitest'
import {
	publicationState,
	versionDay,
	versionMoment,
	versionState,
} from '../publication.js'

vi.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'en-GB',
	t: (_app, text) => text,
}))

describe('versionDay and versionMoment', () => {
	const now = new Date('2026-10-05T12:00:00Z')

	it('words today as today and another day by weekday, day and month', () => {
		expect(versionDay('2026-10-05 08:12:00', now)).toBe('today')
		expect(versionDay('2026-10-02 14:40:00', now)).toBe('Friday 2 October')
		expect(versionMoment('2026-10-02 14:40:00', now)).toMatch(
			/^Friday 2 October, \d\d:40$/,
		)
		expect(versionMoment('2026-10-05 08:12:00', now)).toMatch(/^today, \d\d:12$/)
	})

	it('words an empty or unreadable stamp as nothing', () => {
		expect(versionDay(null, now)).toBe('')
		expect(versionMoment('not a date', now)).toBe('')
	})
})

describe('publicationState', () => {
	it('reads the version fields the server sends', () => {
		const state = publicationState({
			publishedVersion: { versionNumber: 4 },
			draftVersion: { versionNumber: 5 },
			scheduledVersion: { versionNumber: 5, publishAt: '2099-01-01 08:00:00' },
			hasDraft: true,
			canPublish: true,
			hasReaders: true,
		})
		expect(state.published.versionNumber).toBe(4)
		expect(state.draft.versionNumber).toBe(5)
		expect(state.scheduled.publishAt).toBe('2099-01-01 08:00:00')
		expect(state).toMatchObject({
			hasDraft: true,
			canPublish: true,
			hasReaders: true,
			legacy: false,
		})
	})

	it('a scheduled version without a moment and a draft flag without a draft count as none', () => {
		const state = publicationState({
			publishedVersion: null,
			draftVersion: null,
			scheduledVersion: { versionNumber: 2 },
			hasDraft: true,
		})
		expect(state.scheduled).toBeNull()
		expect(state.hasDraft).toBe(false)
	})

	it('maps the old status-only shape: published, draft and scheduled', () => {
		const published = publicationState({
			publicationStatus: 'published',
			publishedAt: '2026-10-02 15:00:00',
			userId: 'femke',
		})
		expect(published.legacy).toBe(true)
		expect(published.published.publishedAt).toBe('2026-10-02 15:00:00')
		expect(published.hasDraft).toBe(false)

		expect(
			publicationState({ publicationStatus: null }).published,
		).not.toBeNull()

		const draft = publicationState({
			publicationStatus: 'draft',
			updatedAt: '2026-10-05 08:00:00',
		})
		expect(draft.published).toBeNull()
		expect(draft.hasDraft).toBe(true)
		expect(draft.canPublish).toBe(false)

		const scheduled = publicationState({
			publicationStatus: 'scheduled',
			publishAt: '2099-01-01 08:00:00',
		})
		expect(scheduled.scheduled.publishAt).toBe('2099-01-01 08:00:00')
	})
})

describe('versionState', () => {
	const fields = {
		publishedVersion: { versionNumber: 14 },
		scheduledVersion: null,
	}

	it('takes the server state when it sends one', () => {
		expect(
			versionState({ versionNumber: 3, state: 'published' }, fields, 15),
		).toBe('published')
	})

	it('derives published, draft, scheduled and history from the dashboard', () => {
		expect(versionState({ versionNumber: 14 }, fields, 15)).toBe('published')
		expect(versionState({ versionNumber: 15 }, fields, 15)).toBe('draft')
		expect(versionState({ versionNumber: 13 }, fields, 15)).toBe('history')
		const scheduled = {
			...fields,
			scheduledVersion: {
				versionNumber: 15,
				publishAt: '2099-01-01 08:00:00',
			},
		}
		expect(versionState({ versionNumber: 15 }, scheduled, 15)).toBe('scheduled')
	})

	it('marks nothing as draft for a server without versions', () => {
		expect(
			versionState(
				{ versionNumber: 15 },
				{ publicationStatus: 'published' },
				15,
			),
		).toBe('history')
		expect(versionState({ versionNumber: 15 }, null, 15)).toBe('history')
	})
})
