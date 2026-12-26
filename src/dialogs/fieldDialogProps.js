/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The props every admin field dialog takes (ProfileFieldDialog,
 * MetadataFieldDialog): the stored field, whether the tab is storing the
 * change, and the message of a failed save.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
 */

import {
	FLAG_PROP,
	REQUIRED_OBJECT_PROP,
	TEXT_PROP,
} from '../constants/propDefinitions.js'

export const FIELD_DIALOG_PROPS = Object.freeze({
	/** The field as it is stored. */
	field: REQUIRED_OBJECT_PROP,
	/** Whether the tab is storing the change. */
	saving: FLAG_PROP,
	/** The message of a failed save. */
	error: TEXT_PROP,
})
