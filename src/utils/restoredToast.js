/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The message after a restore (board LpRestoreVersion): which version is now
 * the draft, which version holds the layout it replaced, and Undo.
 */

import { showSuccess, showUndo } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'

/**
 * Say the restore happened. With the number the previous layout was kept as,
 * the message names it and offers Undo, which restores that version.
 *
 * @param {number} number The restored version.
 * @param {number|null} keptAs The version that holds the layout before the restore.
 * @param {(previous: number) => void} undo Called with `keptAs` when Undo is pressed.
 * @return {void}
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
 */
export function showRestored(number, keptAs, undo) {
	if (!Number.isFinite(Number(keptAs)) || Number(keptAs) <= 0) {
		showSuccess(
			t(
				'launchpad',
				'Version {number} restored as a draft. Publish the draft to show it to colleagues.',
				{ number },
			),
		)
		return
	}
	showUndo(
		t(
			'launchpad',
			'Version {number} restored as a draft. The previous layout is version {previous}; publish the draft to show it to colleagues.',
			{ number, previous: keptAs },
		),
		() => undo(Number(keptAs)),
	)
}
