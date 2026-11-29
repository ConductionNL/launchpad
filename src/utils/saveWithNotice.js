/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One save flow for the admin cards with a Save button (LpBeheer* boards):
 * run the save, say 'Settings saved' or 'The settings could not be saved',
 * and log a failure.
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { logger } from './logger.js'

/**
 * Run a card's save and tell the admin how it went.
 *
 * @param {function(): Promise<void>} run The save.
 * @param {string} failure The log line for a failed save.
 * @return {Promise<boolean>} True when the save succeeded.
 * @spec openspec/specs/admin-settings/spec.md#requirement-admin-settings-ui-req-aset-008
 */
export async function saveWithNotice(run, failure) {
	try {
		await run()
		showSuccess(t('launchpad', 'Settings saved'))
		return true
	} catch (error) {
		logger.error(failure, error)
		showError(t('launchpad', 'The settings could not be saved'))
		return false
	}
}
