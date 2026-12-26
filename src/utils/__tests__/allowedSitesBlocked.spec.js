/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The one set of texts a widget shows when its website is blocked, and the
 * reason a server refusal names (REQ-ASET-023).
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
 */

import { describe, expect, it } from 'vitest'
import { blockedMessage, blockedReason } from '../allowedSites.js'

describe('blocked website texts', () => {
	it('reads the reason from `reason`, from `errors`, or from an older code', () => {
		expect(blockedReason({ reason: 'blocked-private' })).toBe('blocked-private')
		expect(blockedReason({ errors: ['invalid_url', 'host_not_allowed'] })).toBe(
			'blocked-list',
		)
		expect(blockedReason('sites_none')).toBe('blocked-none')
		expect(blockedReason({ reason: 'private_address' })).toBe('blocked-private')
		expect(blockedReason({ errors: ['invalid_url'] })).toBe('')
		expect(blockedReason(null)).toBe('')
	})

	it('names the host and the purpose, and says where an administrator changes it', () => {
		expect(
			blockedMessage('blocked-none', 'https://app.powerbi.com/view'),
		).toEqual({
			sentence: 'Your organisation allows no websites in widgets',
			line: 'An administrator changes this under Security',
		})
		expect(
			blockedMessage('blocked-list', 'https://status.example.net/board')
				.sentence,
		).toBe(
			'status.example.net is not on the list of allowed websites for embedding',
		)
		expect(
			blockedMessage(
				'blocked-list',
				'https://kcc-api.zuiddrecht.nl/wachttijd',
				'fetch',
			).sentence,
		).toBe(
			'kcc-api.zuiddrecht.nl is not on the list of allowed websites for fetching',
		)
		expect(
			blockedMessage('blocked-private', 'http://169.254.169.254/latest')
				.sentence,
		).toBe(
			'169.254.169.254 is a private or local address, which Launchpad never fetches',
		)
		expect(blockedMessage('unreachable', 'https://x.example')).toBeNull()
	})
})
