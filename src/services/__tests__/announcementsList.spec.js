/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The announcements list is read once while the page loads: the notice
 * banner and the announcements widget share it, each with its own copy, and
 * a write that changes the list drops it.
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-widget-only-shows-req-ann-010
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const get = vi.fn()
const post = vi.fn()
const del = vi.fn()
const put = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...args) => get(...args),
		post: (...args) => post(...args),
		delete: (...args) => del(...args),
		put: (...args) => put(...args),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))

import { announcementsApi, forgetList, LIST_SHARE_MS } from '../announcementsApi.js'

const LIST = {
	announcements: [{ uuid: 'a', kind: 'notice' }],
	reactions: {},
	followedCategories: [],
	canAuthor: false,
}

beforeEach(() => {
	for (const fn of [get, post, del, put]) {
		fn.mockReset()
	}
	forgetList()
})

afterEach(() => {
	vi.useRealTimers()
})

describe('announcementsApi.list', () => {
	it('asks the server once for the banner and the widget, each with its own copy', async () => {
		get.mockResolvedValue({ data: LIST })
		const [banner, widget] = await Promise.all([
			announcementsApi.list(),
			announcementsApi.list(),
		])
		expect(banner).toEqual(LIST)
		expect(widget).toEqual(LIST)
		expect(banner).not.toBe(widget)
		banner.announcements.push({ uuid: 'b' })
		expect((await announcementsApi.list()).announcements).toHaveLength(1)
		expect(get).toHaveBeenCalledTimes(1)
		expect(get).toHaveBeenCalledWith(
			'/index.php/apps/launchpad/api/announcements',
		)
	})

	it('asks again once the page has loaded', async () => {
		vi.useFakeTimers()
		get.mockResolvedValue({ data: LIST })
		await announcementsApi.list()
		vi.advanceTimersByTime(LIST_SHARE_MS + 1)
		await announcementsApi.list()
		expect(get).toHaveBeenCalledTimes(2)
	})

	it('asks again after a write that changes the list, also when it fails', async () => {
		get.mockResolvedValue({ data: LIST })
		await announcementsApi.list()
		post.mockResolvedValueOnce({ data: { likes: 1, liked: true } })
		await announcementsApi.like('a')
		await announcementsApi.list()
		expect(get).toHaveBeenCalledTimes(2)

		post.mockRejectedValueOnce(new Error('403'))
		await expect(announcementsApi.follow('news')).rejects.toThrow('403')
		await announcementsApi.list()
		expect(get).toHaveBeenCalledTimes(3)

		del.mockResolvedValueOnce({ data: {} })
		await announcementsApi.remove('a')
		await announcementsApi.list()
		expect(get).toHaveBeenCalledTimes(4)
	})

	it('keeps the list when only the read state changes', async () => {
		get.mockResolvedValue({ data: LIST })
		await announcementsApi.list()
		post.mockResolvedValueOnce({ data: { recorded: ['a'] } })
		await announcementsApi.markSeen(['a'])
		await announcementsApi.list()
		expect(get).toHaveBeenCalledTimes(1)
	})

	it('asks again after a failed read', async () => {
		get.mockRejectedValueOnce(new Error('offline'))
		await expect(announcementsApi.list()).rejects.toThrow('offline')
		get.mockResolvedValueOnce({ data: LIST })
		expect(await announcementsApi.list()).toEqual(LIST)
		expect(get).toHaveBeenCalledTimes(2)
	})
})
