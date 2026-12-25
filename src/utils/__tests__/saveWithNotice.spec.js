/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `saveWithNotice.js`.
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { logger } from '../logger.js'
import { saveWithNotice } from '../saveWithNotice.js'

vi.mock('@nextcloud/l10n', () => ({ t: (_app, text) => text }))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn(), showError: vi.fn() }))
vi.mock('../logger.js', () => ({ logger: { error: vi.fn() } }))

beforeEach(() => vi.clearAllMocks())

describe('saveWithNotice', () => {
	it('says saved after a save that succeeds', async () => {
		expect(await saveWithNotice(async () => {}, 'x')).toBe(true)
		expect(showSuccess).toHaveBeenCalledWith('Settings saved')
	})

	it('logs and says so after a save that fails', async () => {
		const error = new Error('nope')
		expect(
			await saveWithNotice(async () => {
				throw error
			}, 'Failed to save it'),
		).toBe(false)
		expect(logger.error).toHaveBeenCalledWith('Failed to save it', error)
		expect(showError).toHaveBeenCalledWith('The settings could not be saved')
	})
})
