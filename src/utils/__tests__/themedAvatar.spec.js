/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3438: Find a colleague draws Nextcloud's dark avatar on a dark theme.
 */

import axios from '@nextcloud/axios'
import { afterEach, describe, expect, it, vi } from 'vitest'
import {
	fetchNewPeople,
	fetchPeoplePage,
} from '../../services/widgetDataAdapters.js'
import { isDarkTheme, themedAvatarUrl, withThemedAvatars } from '../themedAvatar.js'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn() },
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
}))

function setDark(dark) {
	if (dark) {
		document.body.style.setProperty(
			'--background-invert-if-dark',
			'invert(100%)',
		)
	} else {
		document.body.style.removeProperty('--background-invert-if-dark')
	}
}

afterEach(() => setDark(false))

describe('themedAvatarUrl', () => {
	it("adds /dark to Nextcloud's avatar route on a dark theme", () => {
		expect(
			themedAvatarUrl('https://nc.test/index.php/avatar/alice/128', true),
		).toBe('https://nc.test/index.php/avatar/alice/128/dark')
		expect(themedAvatarUrl('/avatar/bob/64?v=3', true)).toBe(
			'/avatar/bob/64/dark?v=3',
		)
	})

	it('keeps the URL on a light theme', () => {
		expect(
			themedAvatarUrl('https://nc.test/index.php/avatar/alice/128', false),
		).toBe('https://nc.test/index.php/avatar/alice/128')
	})

	it('leaves other URLs and a URL that already names the dark variant alone', () => {
		expect(
			themedAvatarUrl('https://nc.test/index.php/avatar/alice/128/dark', true),
		).toBe('https://nc.test/index.php/avatar/alice/128/dark')
		expect(themedAvatarUrl('https://cdn.test/pictures/alice.png', true)).toBe(
			'https://cdn.test/pictures/alice.png',
		)
		expect(themedAvatarUrl('', true)).toBe('')
		expect(themedAvatarUrl(null, true)).toBe(null)
	})
})

describe('isDarkTheme', () => {
	it("reads Nextcloud's --background-invert-if-dark", () => {
		expect(isDarkTheme()).toBe(false)
		setDark(true)
		expect(isDarkTheme()).toBe(true)
	})
})

describe('withThemedAvatars', () => {
	it('returns the same list on a light theme', () => {
		const users = [{ id: 'a', avatarUrl: '/avatar/a/128' }]
		expect(withThemedAvatars(users, false)).toBe(users)
	})

	it('changes only users with an avatar URL', () => {
		const plain = { id: 'b' }
		expect(
			withThemedAvatars(
				[{ id: 'a', avatarUrl: '/avatar/a/128' }, plain, null],
				true,
			),
		).toEqual([{ id: 'a', avatarUrl: '/avatar/a/128/dark' }, plain, null])
	})
})

describe('people adapters', () => {
	const answer = {
		data: {
			configured: true,
			users: [
				{
					id: 'alice',
					avatarUrl: 'https://nc.test/index.php/avatar/alice/128',
				},
			],
			total: 1,
			hasMore: false,
		},
	}

	it('Find a colleague gets the dark avatars on a dark theme', async () => {
		setDark(true)
		axios.get.mockResolvedValue(answer)
		const page = await fetchPeoplePage({})
		expect(page.users[0].avatarUrl).toBe(
			'https://nc.test/index.php/avatar/alice/128/dark',
		)
		const fresh = await fetchNewPeople({ since: 30, until: 0 })
		expect(fresh.users[0].avatarUrl).toBe(
			'https://nc.test/index.php/avatar/alice/128/dark',
		)
	})

	it('keeps the light avatars on a light theme', async () => {
		axios.get.mockResolvedValue(answer)
		const page = await fetchPeoplePage({})
		expect(page.users[0].avatarUrl).toBe(
			'https://nc.test/index.php/avatar/alice/128',
		)
	})
})
