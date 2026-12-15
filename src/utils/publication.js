/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { t } from '@nextcloud/l10n'
import { readerDateLocale } from './readerDateLocale.js'
import { parseServerStamp } from './serverStamp.js'

/**
 * The day of a version as the boards word it: "today", else "Friday 2 October".
 *
 * @param {string|null|undefined} value The server's timestamp.
 * @param {Date} [now] The present, for tests.
 * @return {string} The day, or empty when the stamp is unreadable.
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
 */
export function versionDay(value, now = new Date()) {
	const parsed = parseServerStamp(value)
	if (parsed === null) {
		return ''
	}
	if (parsed.toDateString() === now.toDateString()) {
		return t('launchpad', 'today')
	}
	return parsed.toLocaleDateString(readerDateLocale(), {
		weekday: 'long',
		day: 'numeric',
		month: 'long',
	})
}

/**
 * The day and time of a version: "today, 10:12" or "Friday 2 October, 16:40".
 *
 * @param {string|null|undefined} value The server's timestamp.
 * @param {Date} [now] The present, for tests.
 * @return {string} The moment, or empty when the stamp is unreadable.
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
 */
export function versionMoment(value, now = new Date()) {
	const parsed = parseServerStamp(value)
	if (parsed === null) {
		return ''
	}
	const time = parsed.toLocaleTimeString(readerDateLocale(), {
		hour: '2-digit',
		minute: '2-digit',
	})
	return `${versionDay(value, now)}, ${time}`
}

/**
 * The publication fields from a server that does not send `publishedVersion`
 * yet: only the dashboard's own status and moments are known, so the
 * working copy stands for both the published version and the draft.
 *
 * @param {object} dashboard The dashboard.
 * @return {object} The same shape as publicationState().
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-upgrade-keeps-every-dashboard-as-readers-saw-it-req-pub-006
 */
function legacyState(dashboard) {
	const status = dashboard.publicationStatus || 'published'
	const at = dashboard.publishedAt ?? dashboard.updatedAt ?? null
	const working = {
		versionNumber: null,
		createdAt: dashboard.updatedAt ?? at,
		createdBy: dashboard.userId ?? '',
	}
	return {
		published:
			status === 'published'
				? { ...working, createdAt: at, publishedAt: at }
				: null,
		draft: status === 'published' ? null : working,
		scheduled:
			status === 'scheduled' && dashboard.publishAt
				? { versionNumber: null, publishAt: dashboard.publishAt }
				: null,
		unpublishAt: dashboard.unpublishAt ?? null,
		hasDraft: status !== 'published',
		canPublish: false,
		hasReaders: false,
		legacy: true,
	}
}

/**
 * The publication fields of a dashboard as the server sends them
 * (publication-is-a-version design: published, draft and scheduled version).
 *
 * @param {object|null|undefined} dashboard The dashboard.
 * @return {{published: (object|null), draft: (object|null), scheduled: (object|null), unpublishAt: (string|null), hasDraft: boolean, canPublish: boolean, hasReaders: boolean, legacy: boolean}}
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
 */
export function publicationState(dashboard) {
	if (
		dashboard
		&& typeof dashboard === 'object'
		&& !('publishedVersion' in dashboard)
	) {
		return legacyState(dashboard)
	}
	const published = dashboard?.publishedVersion ?? null
	const draft = dashboard?.draftVersion ?? null
	const scheduled = dashboard?.scheduledVersion ?? null
	return {
		published,
		draft,
		scheduled: scheduled?.publishAt ? scheduled : null,
		unpublishAt: dashboard?.unpublishAt ?? null,
		hasDraft: dashboard?.hasDraft === true && draft !== null,
		canPublish: dashboard?.canPublish === true,
		hasReaders: dashboard?.hasReaders === true,
		legacy: false,
	}
}

/**
 * The state of one row in the Versions tab: the server's `state` when it
 * sends one, else derived from the dashboard's published and scheduled
 * version and the newest number.
 *
 * @param {object} version The version row.
 * @param {object|null|undefined} dashboard The dashboard.
 * @param {number|null} newestNumber The newest version's number.
 * @return {'published'|'draft'|'scheduled'|'history'}
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-the-owner-sees-the-version-history-req-versui-001
 */
export function versionState(version, dashboard, newestNumber) {
	if (['published', 'draft', 'scheduled', 'history'].includes(version?.state)) {
		return version.state
	}
	const number = version?.versionNumber
	const { published, scheduled } = publicationState(dashboard)
	if (published && published.versionNumber === number) {
		return 'published'
	}
	if (scheduled && scheduled.versionNumber === number) {
		return 'scheduled'
	}
	const knowsPublication =
		dashboard !== null
		&& typeof dashboard === 'object'
		&& 'publishedVersion' in dashboard
	if (knowsPublication && number === newestNumber) {
		return 'draft'
	}
	return 'history'
}
