/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The one list of a widget's edit-mode actions (#3858). The ⋮ Widget menu
 * (WidgetEditMenu) and the right-click menu (WidgetContextMenu) both draw
 * from it, so they offer the same actions in the same order under the same
 * names: the names of board LpEdit's ⋮ menu. Cancel is not an action; the
 * right-click popover adds it to close itself (REQ-WDG-015).
 *
 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
 */

import { translate as t } from '@nextcloud/l10n'

/** Every action, in menu order. Labels are translated when read. */
export const WIDGET_MENU_ACTIONS = Object.freeze([
	'edit',
	'move',
	'whoSees',
	'readConfirmation',
	'duplicate',
	'embed',
	'remove',
])

/**
 * The label of an action.
 *
 * @param {string} id The action id.
 * @return {string} The translated label, '' for an unknown id.
 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
 */
export function widgetMenuLabel(id) {
	switch (id) {
		case 'edit':
			return t('launchpad', 'Edit widget')
		case 'move':
			return t('launchpad', 'Move')
		case 'whoSees':
			return t('launchpad', 'Who sees this widget?')
		case 'readConfirmation':
			return t('launchpad', 'Read confirmation…')
		case 'duplicate':
			return t('launchpad', 'Duplicate')
		case 'embed':
			return t('launchpad', 'Create embed token')
		case 'remove':
			return t('launchpad', 'Remove widget')
		default:
			return ''
	}
}

/**
 * The actions a menu offers for one widget, in menu order.
 *
 * @param {object} [options] What the widget allows.
 * @param {boolean} [options.hideEdit] No edit form here.
 * @param {boolean} [options.showMove] Offer Move (the keyboard move panel).
 * @param {boolean} [options.showWhoSees] Offer "Who sees this widget?".
 * @param {boolean} [options.showReadConfirmation] Offer "Read confirmation…".
 * @param {boolean} [options.hideDuplicate] The widget is on a dashboard once.
 * @param {boolean} [options.showEmbed] The person may create embed tokens.
 * @param {boolean} [options.removeLocked] The widget may not be removed.
 * @return {Array<string>} The action ids.
 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
 */
export function widgetMenuActions(options = {}) {
	const offered = {
		edit: options.hideEdit !== true,
		move: options.showMove === true,
		whoSees: options.showWhoSees === true,
		readConfirmation: options.showReadConfirmation === true,
		duplicate: options.hideDuplicate !== true,
		embed: options.showEmbed === true,
		remove: options.removeLocked !== true,
	}
	return WIDGET_MENU_ACTIONS.filter((id) => offered[id])
}
