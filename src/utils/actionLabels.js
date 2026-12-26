/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The drawn rows of "Who may do what" (board LpAdminRoles): seven
 * human-labelled actions, each grouping the action ids of the ADR-023 matrix
 * it stands for. A label whose capability is not part of the matrix names
 * the admin tab where it is set instead (`elsewhere`).
 *
 * @spec openspec/specs/action-authorization/spec.md
 */

/**
 * Label rows in the drawn order. `key` is stable (test ids); the visible text
 * is translated in the component.
 */
export const ACTION_LABELS = [
	{ key: 'create-dashboard', ids: ['dashboard.create'] },
	{ key: 'share-dashboard', ids: [], elsewhere: 'sharing' },
	{ key: 'create-public-link', ids: [], elsewhere: 'sharing' },
	{ key: 'add-widgets', ids: ['widget.add-widget', 'widget.add-tile'] },
	{
		key: 'edit-layout',
		ids: [
			'dashboard.update',
			'widget.update-placement',
			'widget.remove-placement',
		],
	},
	{ key: 'manage-templates', ids: [], elsewhere: 'templates' },
	{ key: 'manage-announcements', ids: ['announcement.manage'] },
]

/**
 * The ids of a label row that the matrix actually knows.
 *
 * @param {{ids: Array<string>}} label Label row.
 * @param {Array<string>} actions Action ids the matrix lists.
 * @return {Array<string>} The label's ids present in `actions`.
 * @spec openspec/specs/action-authorization/spec.md
 */
export function presentIds(label, actions) {
	return label.ids.filter((id) => actions.includes(id))
}

/**
 * Whether a group holds all, some or none of a label row's ids.
 *
 * @param {Record<string, Array<string>>} matrix Action id to allowed groups.
 * @param {Array<string>} ids The label row's ids.
 * @param {string} group Column key.
 * @return {'all'|'some'|'none'} The cell state.
 * @spec openspec/specs/action-authorization/spec.md
 */
export function labelState(matrix, ids, group) {
	if (ids.length === 0) {
		return 'none'
	}
	const held = ids.filter((id) => (matrix[id] || []).includes(group)).length
	if (held === ids.length) {
		return 'all'
	}
	return held === 0 ? 'none' : 'some'
}

/**
 * Grant or revoke every id of a label row for one group, together.
 *
 * @param {Record<string, Array<string>>} matrix Action id to allowed groups.
 * @param {Array<string>} ids The label row's ids.
 * @param {string} group Column key.
 * @param {boolean} checked True grants, false revokes.
 * @return {Record<string, Array<string>>} A new matrix.
 * @spec openspec/specs/action-authorization/spec.md
 */
export function applyLabel(matrix, ids, group, checked) {
	const next = { ...matrix }
	for (const id of ids) {
		const allowed = (next[id] || []).filter((g) => g !== group)
		next[id] = checked === true ? [...allowed, group] : allowed
	}
	return next
}
