/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The toasts of `@nextcloud/dialogs`, loaded on first use: nothing loads until
 * a toast is asked for, the first toast loads the package and shows, and calls
 * made while it loads show in the order they were made.
 *
 * @spec openspec/specs/runtime-shell/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const shown = []
const loaded = vi.fn()

vi.mock('@nextcloud/dialogs-package', () => {
	loaded()
	const record =
		(name) =>
		(...args) => {
			shown.push([name, ...args])
			return { hideToast: () => shown.push(['hidden', ...args]) }
		}
	return {
		showError: record('showError'),
		showSuccess: record('showSuccess'),
		showInfo: record('showInfo'),
		showWarning: record('showWarning'),
		showUndo: record('showUndo'),
		showLoading: record('showLoading'),
	}
})

/**
 * Let the dynamic import and the queued calls settle.
 *
 * @return {Promise<void>}
 */
async function settle() {
	for (let i = 0; i < 5; i++) {
		await new Promise((resolve) => setTimeout(resolve, 0))
	}
}

describe('lazy toasts', () => {
	beforeEach(() => {
		shown.length = 0
	})

	it('loads the package only at the first toast, then shows the toasts in the order they were called', async () => {
		const toasts = await import('../lazyToasts.js')
		await settle()
		expect(loaded).not.toHaveBeenCalled()

		toasts.showError('first')
		toasts.showSuccess('second')
		toasts.showInfo('third')
		await settle()

		expect(loaded).toHaveBeenCalledTimes(1)
		expect(shown).toEqual([
			['showError', 'first'],
			['showSuccess', 'second'],
			['showInfo', 'third'],
		])

		toasts.showWarning('later')
		await settle()
		expect(loaded).toHaveBeenCalledTimes(1)
		expect(shown.at(-1)).toEqual(['showWarning', 'later'])
	})

	it('a loading toast hidden before it shows is never shown', async () => {
		const toasts = await import('../lazyToasts.js')
		toasts.showLoading('hidden early').hideToast()
		const kept = toasts.showLoading('kept')
		await settle()

		expect(shown).toEqual([['showLoading', 'kept']])
		kept.hideToast()
		expect(shown.at(-1)).toEqual(['hidden', 'kept'])
	})
})
