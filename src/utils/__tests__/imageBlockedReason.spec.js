/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import { describe, expect, it } from 'vitest'
import { imageBlockedReason } from '../allowedSites.js'

const ORIGIN = 'https://cloud.example.org'

describe('imageBlockedReason (REQ-IMG-006, REQ-ASET-023)', () => {
	it('follows the mode for an external image', () => {
		const url = 'https://example.com/banner.png'
		expect(
			imageBlockedReason(
				url,
				{ mode: 'none', hosts: ['example.com'] },
				ORIGIN,
			),
		).toBe('blocked-none')
		expect(imageBlockedReason(url, { mode: 'all', hosts: [] }, ORIGIN)).toBe('')
		expect(
			imageBlockedReason(
				url,
				{ mode: 'list', hosts: ['Example.com'] },
				ORIGIN,
			),
		).toBe('')
		expect(
			imageBlockedReason(
				'https://example.net/photo.png',
				{ mode: 'list', hosts: ['example.com'] },
				ORIGIN,
			),
		).toBe('blocked-list')
	})

	it('refuses a plain http image in Allow all, as img-src only adds https:', () => {
		expect(
			imageBlockedReason(
				'http://cdn.example.net/x.png',
				{ mode: 'all', hosts: [] },
				ORIGIN,
			),
		).toBe('blocked-list')
	})

	it('leaves images on this server, relative paths and pages without the state alone', () => {
		expect(
			imageBlockedReason(
				`${ORIGIN}/core/img/logo.svg`,
				{ mode: 'none', hosts: [] },
				ORIGIN,
			),
		).toBe('')
		expect(
			imageBlockedReason(
				'/core/img/logo.svg',
				{ mode: 'none', hosts: [] },
				ORIGIN,
			),
		).toBe('')
		expect(imageBlockedReason('https://example.net/x.png', null, ORIGIN)).toBe(
			'',
		)
	})
})
