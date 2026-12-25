/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Readable names for the action ids of the ADR-023 matrix, shown under
 * "Show every action" in "Who may do what" (launchpad #3467). One entry per
 * id in lib/actions.seed.json; an id without an entry (an action a newer
 * server added) falls back to the id itself.
 *
 * @spec openspec/specs/action-authorization/spec.md
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * The translated name per action id. Built on each call, so the reader's
 * language applies.
 *
 * @return {Record<string, string>} Action id to readable name.
 * @spec openspec/specs/action-authorization/spec.md
 */
export function actionNames() {
	return {
		'admin-org-navigation.get-org-navigation': t(
			'launchpad',
			'View the organisation navigation',
		),
		'admin.get-my-role': t('launchpad', 'View own administration role'),
		'analytics.dashboard-detail': t(
			'launchpad',
			'View usage statistics of a dashboard',
		),
		'analytics.export-csv': t('launchpad', 'Export usage statistics as CSV'),
		'analytics.get-retention': t(
			'launchpad',
			'View how long usage statistics are kept',
		),
		'analytics.instance-summary': t(
			'launchpad',
			'View the usage summary of this Nextcloud',
		),
		'analytics.set-retention': t(
			'launchpad',
			'Change how long usage statistics are kept',
		),
		'analytics.top-dashboards': t('launchpad', 'View the most used dashboards'),
		'announcement.comment': t('launchpad', 'Comment on announcements'),
		'announcement.follow': t('launchpad', 'Follow announcements'),
		'announcement.manage': t('launchpad', 'Manage announcements'),
		'announcement.read': t('launchpad', 'Read announcements'),
		'catalogue.decide': t('launchpad', 'Approve or reject catalogue requests'),
		'catalogue.list': t('launchpad', 'View the catalogue'),
		'catalogue.manage': t('launchpad', 'Manage the catalogue'),
		'catalogue.request': t('launchpad', 'Request a catalogue item'),
		'dashboard-lock.acquire': t('launchpad', 'Lock a dashboard for editing'),
		'dashboard-lock.force-release': t(
			'launchpad',
			'Force-unlock a dashboard someone else is editing',
		),
		'dashboard-lock.get': t('launchpad', 'See who is editing a dashboard'),
		'dashboard-lock.heartbeat': t('launchpad', 'Keep an editing lock alive'),
		'dashboard-lock.release': t('launchpad', 'Unlock a dashboard after editing'),
		'dashboard-metadata.get-metadata': t('launchpad', 'View dashboard metadata'),
		'dashboard-metadata.set-metadata': t(
			'launchpad',
			'Change dashboard metadata',
		),
		'dashboard-presence.join': t('launchpad', 'Show presence on a dashboard'),
		'dashboard-presence.leave': t('launchpad', 'Leave a dashboard (presence)'),
		'dashboard-reaction.add-reaction': t('launchpad', 'React to a dashboard'),
		'dashboard-reaction.get-reactions': t(
			'launchpad',
			'View reactions on a dashboard',
		),
		'dashboard-reaction.get-reactors-by-emoji': t(
			'launchpad',
			'See who reacted with an emoji',
		),
		'dashboard-reaction.remove-reaction': t(
			'launchpad',
			'Remove own reaction from a dashboard',
		),
		'dashboard-translation.create': t(
			'launchpad',
			'Add a dashboard translation',
		),
		'dashboard-translation.destroy': t(
			'launchpad',
			'Delete a dashboard translation',
		),
		'dashboard-translation.list': t('launchpad', 'View dashboard translations'),
		'dashboard-translation.resolved': t(
			'launchpad',
			"Open a dashboard in the reader's language",
		),
		'dashboard-translation.set-primary': t(
			'launchpad',
			'Set the main language of a dashboard',
		),
		'dashboard-translation.update': t(
			'launchpad',
			'Change a dashboard translation',
		),
		'dashboard-version.create-version': t(
			'launchpad',
			'Save a dashboard version',
		),
		'dashboard-version.fetch-version': t(
			'launchpad',
			'Open an earlier dashboard version',
		),
		'dashboard-version.list-versions': t(
			'launchpad',
			'View the version history of a dashboard',
		),
		'dashboard-version.restore-version': t(
			'launchpad',
			'Restore an earlier dashboard version',
		),
		'dashboard.activate': t('launchpad', 'Switch to a dashboard'),
		'dashboard.by-path': t('launchpad', 'Open a dashboard by its address'),
		'dashboard.compute-path': t(
			'launchpad',
			'Work out the address of a dashboard',
		),
		'dashboard.create': t('launchpad', 'Create dashboard'),
		'dashboard.delete': t('launchpad', 'Delete dashboard'),
		'dashboard.get-active': t('launchpad', 'Open the current dashboard'),
		'dashboard.get-default-dashboard': t(
			'launchpad',
			'View the default dashboard',
		),
		'dashboard.get-group': t('launchpad', 'View a group dashboard'),
		'dashboard.list': t('launchpad', 'View own dashboards'),
		'dashboard.list-group': t('launchpad', 'View group dashboards'),
		'dashboard.publish': t('launchpad', 'Publish dashboard'),
		'dashboard.schedule': t('launchpad', 'Schedule publication of a dashboard'),
		'dashboard.set-active-dashboard': t(
			'launchpad',
			'Choose the current dashboard',
		),
		'dashboard.set-default-dashboard': t(
			'launchpad',
			'Set the default dashboard',
		),
		'dashboard.show': t('launchpad', 'Open a dashboard'),
		'dashboard.tree': t('launchpad', 'View the dashboard tree'),
		'dashboard.unpublish': t('launchpad', 'Unpublish dashboard'),
		'dashboard.update': t('launchpad', 'Change dashboard'),
		'dashboard.view-event': t('launchpad', 'Record a dashboard view'),
		'dashboard.visible': t('launchpad', 'View the dashboards one may see'),
		'manifest.index': t('launchpad', 'Load the app configuration'),
		'metadata-admin.create-field': t('launchpad', 'Add a metadata field'),
		'metadata-admin.delete-field': t('launchpad', 'Delete a metadata field'),
		'metadata-admin.get-field': t('launchpad', 'View a metadata field'),
		'metadata-admin.list-fields': t('launchpad', 'View metadata fields'),
		'metadata-admin.update-field': t('launchpad', 'Change a metadata field'),
		'office-tiles.create': t(
			'launchpad',
			'Create an Office document from a tile',
		),
		'office-tiles.list': t('launchpad', 'View Office tiles'),
		'people-widget.get-users': t(
			'launchpad',
			'View colleagues in the people widget',
		),
		'profile-fields.get-definitions': t(
			'launchpad',
			'View profile field definitions',
		),
		'profile-fields.get-own': t('launchpad', 'View own profile fields'),
		'profile-fields.save-definitions': t(
			'launchpad',
			'Change profile field definitions',
		),
		'profile-fields.save-own': t('launchpad', 'Change own profile fields'),
		'resource-serve.get-resource': t('launchpad', 'Open an uploaded resource'),
		'resource-serve.list-resources': t('launchpad', 'View uploaded resources'),
		'rule.add-rule': t('launchpad', 'Add a display rule'),
		'rule.delete-rule': t('launchpad', 'Delete a display rule'),
		'rule.get-rules': t('launchpad', 'View display rules'),
		'rule.update-rule': t('launchpad', 'Change a display rule'),
		'scheduled-exports.create': t('launchpad', 'Create a scheduled export'),
		'scheduled-exports.delete': t('launchpad', 'Delete a scheduled export'),
		'scheduled-exports.list': t('launchpad', 'View scheduled exports'),
		'scheduled-exports.preview': t('launchpad', 'Preview a scheduled export'),
		'scheduled-exports.read': t('launchpad', 'Open a scheduled export'),
		'scheduled-exports.retry': t('launchpad', 'Retry a failed scheduled export'),
		'scheduled-exports.run': t('launchpad', 'Run a scheduled export now'),
		'scheduled-exports.runs': t(
			'launchpad',
			'View the runs of a scheduled export',
		),
		'scheduled-exports.update': t('launchpad', 'Change a scheduled export'),
		'search-shortcut.list': t('launchpad', 'View search shortcuts'),
		'search-shortcut.save': t('launchpad', 'Save search shortcuts'),
		'template.gallery': t('launchpad', 'View the template gallery'),
		'tile-analytics.dashboard-breakdown': t(
			'launchpad',
			'View tile clicks per dashboard',
		),
		'tile-analytics.export-csv': t('launchpad', 'Export tile clicks as CSV'),
		'tile-analytics.record-click': t('launchpad', 'Record a tile click'),
		'tile-analytics.top-tiles': t('launchpad', 'View the most used tiles'),
		'tile.create': t('launchpad', 'Create a tile'),
		'tile.destroy': t('launchpad', 'Delete a tile'),
		'tile.discover': t('launchpad', 'Discover tiles'),
		'tile.index': t('launchpad', 'View tiles'),
		'tile.update': t('launchpad', 'Change a tile'),
		'widget.add-tile': t('launchpad', 'Add a tile to a dashboard'),
		'widget.add-widget': t('launchpad', 'Add a widget to a dashboard'),
		'widget.calendar-events': t(
			'launchpad',
			'View events in the calendar widget',
		),
		'widget.get-items': t('launchpad', 'View items in a widget'),
		'widget.import-bookmarks': t('launchpad', 'Import bookmarks into a widget'),
		'widget.list-available': t('launchpad', 'View available widgets'),
		'widget.news-items': t('launchpad', 'View items in the news widget'),
		'widget.remove-placement': t(
			'launchpad',
			'Remove a widget from a dashboard',
		),
		'widget.update-placement': t('launchpad', 'Move or resize a widget'),
	}
}

/**
 * The readable name of one action id, or the id when it has none.
 *
 * @param {string} id Action id, e.g. `widget.add-widget`.
 * @return {string} The name to show.
 * @spec openspec/specs/action-authorization/spec.md
 */
export function actionName(id) {
	return actionNames()[id] ?? id
}
