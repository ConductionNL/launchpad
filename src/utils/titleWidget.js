/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard's title widget (board LpTitleWidget): the dashboard's name as
 * the page's h1 with one subline under it, placed in the grid like any widget.
 * Pure helpers shared by the widget, the page and the narrow layout.
 */

import { t } from '@nextcloud/l10n'

/** The widget type of the title. */
export const TITLE_WIDGET_ID = 'title'

/** The rows a title takes when it is added, and the rows the rest moves down. */
export const TITLE_HEIGHT = 2

/** The subline modes, in the order the settings offer them. */
export const SUBLINE_MODES = ['greeting', 'description', 'none']

/**
 * What the title's heading reads: the dashboard's name, or the greeting for
 * the time of day with the date on a line above it (a role start page).
 */
export const HEADING_MODES = ['name', 'greeting']

/** How the page's More menu button can read (`content.menuButton`). */
export const MENU_BUTTON_KINDS = ['more', 'customize']

/** Milliseconds in a day. */
const DAY_MS = 86400000

/**
 * Whether a placement is the title widget.
 *
 * @param {object|null|undefined} placement A placement.
 * @return {boolean}
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-dashboard-title-is-a-widget-req-ttl-001
 */
export function isTitlePlacement(placement) {
	return placement?.widgetId === TITLE_WIDGET_ID
}

/**
 * Whether placements hold the title widget.
 *
 * @param {Array<object>|null|undefined} placements The placements.
 * @return {boolean}
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-route-renders-the-title-widget-the-same-req-ttl-007
 */
export function hasTitlePlacement(placements) {
	return Array.isArray(placements) && placements.some(isTitlePlacement)
}

/**
 * The title's content with every key set: an unknown subline is greeting,
 * a switch that is not false is on.
 *
 * @param {object|null|undefined} content The stored content.
 * @return {{subline: string, greeting: boolean, showDate: boolean, showWeek: boolean, heading?: 'greeting', dateLineContext?: string, dateLineWeek?: true}}
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
 */
export function titleContent(content) {
	const subline = SUBLINE_MODES.includes(content?.subline)
		? content.subline
		: 'greeting'
	return {
		subline,
		greeting: content?.greeting !== false,
		showDate: content?.showDate !== false,
		showWeek: content?.showWeek !== false,
		...keptConfiguration(content),
	}
}

/**
 * Whether a value is a string with text in it.
 *
 * @param {unknown} value The value.
 * @return {boolean} True for a non-blank string.
 */
function isFilledString(value) {
	return typeof value === 'string' && value.trim() !== ''
}

/**
 * The configuration an edit keeps as it was: the greeting heading, the
 * figures and summary beside the title, the date line's extra parts, the kind
 * chip text, the emblem and how the More button reads.
 *
 * @param {object|null|undefined} content The stored content.
 * @return {object} The kept keys that are set.
 */
function keptConfiguration(content) {
	const kept = {}
	// Only a greeting heading is written, so a title by name keeps its content as it was.
	if (content?.heading === 'greeting') {
		kept.heading = 'greeting'
	}
	if (Array.isArray(content?.figures) && content.figures.length > 0) {
		kept.figures = content.figures
	}
	if (content?.summary && typeof content.summary === 'object') {
		kept.summary = content.summary
	}
	if (isFilledString(content?.dateLineContext)) {
		kept.dateLineContext = content.dateLineContext
	}
	if (content?.dateLineWeek === true) {
		kept.dateLineWeek = true
	}
	// A configured kind chip text replaces the computed one; an edit keeps it.
	if (isFilledString(content?.kindText)) {
		kept.kindText = content.kindText
	}
	if (content?.emblem === true || isFilledString(content?.emblem)) {
		kept.emblem = content.emblem
	}
	if (
		MENU_BUTTON_KINDS.includes(content?.menuButton)
		&& content.menuButton !== 'more'
	) {
		kept.menuButton = content.menuButton
	}
	return kept
}

/**
 * How the page's More menu button reads, from the title widget's
 * `content.menuButton`: 'customize' (pencil, "Customize widgets") or the
 * default 'more'. The menu it opens is the same.
 *
 * @param {Array<object>} placements The dashboard's shown placements.
 * @return {string} One of MENU_BUTTON_KINDS.
 * @spec openspec/changes/title-menu-button-customize/specs/dashboard-title-widget/spec.md
 */
export function menuButtonKind(placements) {
	const title = (Array.isArray(placements) ? placements : []).find(
		isTitlePlacement,
	)
	const kind = title?.content?.menuButton
	return MENU_BUTTON_KINDS.includes(kind) ? kind : 'more'
}

/**
 * The ISO 8601 week number: weeks start on Monday, week 1 holds the year's
 * first Thursday.
 *
 * @param {Date} date The date.
 * @return {number} 1 to 53.
 */
export function isoWeek(date) {
	const day = new Date(
		Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()),
	)
	day.setUTCDate(day.getUTCDate() + 4 - (day.getUTCDay() || 7))
	const yearStart = new Date(Date.UTC(day.getUTCFullYear(), 0, 1))
	return Math.ceil(((day - yearStart) / DAY_MS + 1) / 7)
}

/**
 * The greeting for the time of day, with the first name when known.
 *
 * @param {Date} now The moment.
 * @param {string} displayName The reader's display name.
 * @return {string}
 */
function greetingFor(now, displayName) {
	const name =
		String(displayName ?? '')
			.trim()
			.split(/\s+/)[0] ?? ''
	const hour = now.getHours()
	if (hour < 12) {
		return name
			? t('launchpad', 'Good morning, {name}', { name })
			: t('launchpad', 'Good morning')
	}
	if (hour < 18) {
		return name
			? t('launchpad', 'Good afternoon, {name}', { name })
			: t('launchpad', 'Good afternoon')
	}
	return name
		? t('launchpad', 'Good evening, {name}', { name })
		: t('launchpad', 'Good evening')
}

/**
 * The subline in greeting mode: the greeting, the date and the week, each
 * when switched on, joined by " · " (lpvandaag-start-page).
 *
 * @param {object} content The title's content (see {@link titleContent}).
 * @param {{displayName?: string, now: Date, locale?: string}} reader Who reads it, when and in which locale.
 * @return {string}
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
 */
export function greetingLine(content, reader) {
	const { greeting, showDate, showWeek } = titleContent(content)
	const parts = []
	if (greeting) {
		parts.push(greetingFor(reader.now, reader.displayName))
	}
	if (showDate) {
		parts.push(
			reader.now.toLocaleDateString(reader.locale || undefined, {
				weekday: 'long',
				day: 'numeric',
				month: 'long',
				year: 'numeric',
			}),
		)
	}
	if (showWeek) {
		parts.push(t('launchpad', 'week {number}', { number: isoWeek(reader.now) }))
	}
	return parts.join(' · ')
}

/**
 * The heading and the line above it when the greeting is the heading
 * (`heading: 'greeting'`): "Good morning, Sanne" with the date written out
 * above it when `showDate` is on. With the date on, `dateLineContext` (a
 * text, e.g. the team) and `dateLineWeek` (the ISO week) follow it on that
 * line, joined by " · "; both are off by default.
 *
 * @param {object} content The title's content (see {@link titleContent}).
 * @param {{displayName?: string, now: Date, locale?: string}} reader Who reads it, when and in which locale.
 * @return {{heading: string, dateLine: string}}
 * @spec openspec/changes/archive/2026-12-04-title-widget-greeting-heading/specs/dashboard-title-widget/spec.md
 * @spec openspec/changes/archive/2026-12-04-title-date-line-parts/specs/dashboard-title-widget/spec.md
 */
export function greetingHeading(content, reader) {
	const { showDate, dateLineContext, dateLineWeek } = titleContent(content)
	const parts = []
	if (showDate) {
		parts.push(
			reader.now.toLocaleDateString(reader.locale || undefined, {
				weekday: 'long',
				day: 'numeric',
				month: 'long',
				year: 'numeric',
			}),
		)
		// The extra parts follow the date: who the page is for, then the week.
		if (dateLineContext) {
			parts.push(dateLineContext.trim())
		}
		if (dateLineWeek) {
			parts.push(
				t('launchpad', 'week {number}', { number: isoWeek(reader.now) }),
			)
		}
	}
	return {
		heading: greetingFor(reader.now, reader.displayName),
		dateLine: parts.join(' · '),
	}
}

/**
 * What kind of dashboard this is, for the description line: personal (and
 * whether it opens first), the group it belongs to, or shared; '' for the
 * organisation-wide one.
 *
 * @param {object} dashboard The dashboard (`groupId`, `groupDisplayName`).
 * @param {string} source `user`, `group`, `default` or `shared`.
 * @param {boolean} isDefault Whether it opens first for the reader.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-the-header-says-what-dashboard-this-is-and-what-the-reader-may-do-req-dpd-001
 */
export function dashboardKindText(dashboard, source, isDefault) {
	if (source === 'user') {
		return isDefault
			? t('launchpad', 'Personal dashboard · opens first')
			: t('launchpad', 'Personal dashboard')
	}
	if (source === 'shared') {
		return t('launchpad', 'Shared with you')
	}
	const id = String(dashboard?.groupId ?? '').trim()
	if (source === 'group' && id !== '' && id !== 'default') {
		const display = String(dashboard?.groupDisplayName ?? '').trim()
		return t('launchpad', 'Group dashboard of {group}', {
			group: display !== '' ? display : id,
		})
	}
	return ''
}

/**
 * What the reader may do on the dashboard: "view only" or "you may add
 * widgets"; nothing with full rights. The organisation's start page says
 * nothing: everyone reads it, and its description already says what it is
 * (#3445).
 *
 * @param {string} permissionLevel `full`, `add_only` or `view_only`.
 * @param {object} [dashboard] The dashboard (`slug`, `groupId`).
 * @return {string}
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-the-header-says-what-dashboard-this-is-and-what-the-reader-may-do-req-dpd-001
 */
export function rightsText(permissionLevel, dashboard = null) {
	if (isStartPage(dashboard)) {
		return ''
	}
	if (permissionLevel === 'view_only') {
		return t('launchpad', 'view only')
	}
	if (permissionLevel === 'add_only') {
		return t('launchpad', 'you may add widgets')
	}
	return ''
}

/**
 * Whether a dashboard is the organisation's start page: the `default`
 * group's dashboard with the slug `start`.
 *
 * @param {object|null} dashboard The dashboard.
 * @return {boolean}
 */
export function isStartPage(dashboard) {
	return (
		dashboard?.slug === 'start' && String(dashboard?.groupId ?? '') === 'default'
	)
}

/**
 * When the dashboard was last changed: the time for today, the weekday
 * within the last week, the date before that.
 *
 * @param {string|null} updatedAt ISO date of the last change.
 * @param {Date} now The current moment.
 * @param {string} locale BCP 47 locale.
 * @return {string} The moment, or '' without a usable date.
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-the-header-says-what-dashboard-this-is-and-what-the-reader-may-do-req-dpd-001
 */
export function lastChangedText(updatedAt, now, locale) {
	const changed = new Date(updatedAt ?? '')
	if (Number.isNaN(changed.getTime())) {
		return ''
	}
	const startOfToday = new Date(
		now.getFullYear(),
		now.getMonth(),
		now.getDate(),
	).getTime()
	if (changed.getTime() >= startOfToday) {
		return t('launchpad', 'Last changed today {time}', {
			time: changed.toLocaleTimeString(locale, {
				hour: '2-digit',
				minute: '2-digit',
			}),
		})
	}
	if (changed.getTime() >= startOfToday - 6 * DAY_MS) {
		return t('launchpad', 'Last changed {when}', {
			when: changed.toLocaleDateString(locale, { weekday: 'long' }),
		})
	}
	return t('launchpad', 'Last changed {when}', {
		when: changed.toLocaleDateString(locale, { day: 'numeric', month: 'long' }),
	})
}

/**
 * The subline in description mode: the description when there is one, then
 * the kind of dashboard, what the reader may do and the last change
 * (dashboards REQ-DPD-001), joined by " · ". Without the kind when the
 * title widget draws it as a chip.
 *
 * @param {{dashboard: object, source?: string, isDefault?: boolean, permissionLevel?: string}} context The dashboard and the reader's relation to it.
 * @param {Date} now The current moment.
 * @param {string} locale BCP 47 locale.
 * @param {boolean} [withKind] Whether the kind of dashboard is part of the line.
 * @return {string}
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
 * @spec openspec/changes/archive/2026-11-29-title-widget-holds-more/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
 */
export function descriptionLine(context, now, locale, withKind = true) {
	const dashboard = context?.dashboard ?? {}
	return [
		String(dashboard.description ?? '').trim(),
		withKind
			? dashboardKindText(
					dashboard,
					context?.source ?? 'user',
					context?.isDefault === true,
				)
			: '',
		rightsText(context?.permissionLevel ?? 'full', dashboard),
		lastChangedText(dashboard.updatedAt ?? null, now, locale),
	]
		.filter((part) => part !== '')
		.join(' · ')
}

/**
 * The placements with a title at the top when they hold none, the rest moved
 * down by its height: a dashboard that reaches the page without one (an old
 * version, a path that did not add it) still opens with its title, and the
 * next save stores it. Returns the same array when a title is there.
 *
 * @param {Array<object>} placements The placements.
 * @param {number} columns The grid's column count.
 * @return {Array<object>}
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-dashboard-has-exactly-one-title-widget-req-ttl-002
 */
export function withTitlePlacement(placements, columns) {
	const list = Array.isArray(placements) ? placements : []
	if (list.some(isTitlePlacement)) {
		return list
	}
	return [
		{
			widgetId: TITLE_WIDGET_ID,
			gridX: 0,
			gridY: 0,
			gridWidth: Math.max(1, Number(columns) || 12),
			gridHeight: TITLE_HEIGHT,
			isCompulsory: 1,
			isVisible: 1,
			showTitle: 0,
			content: {
				subline: 'description',
				greeting: true,
				showDate: true,
				showWeek: true,
			},
		},
		...list.map((placement) => ({
			...placement,
			gridY: (Number(placement.gridY) || 0) + TITLE_HEIGHT,
		})),
	]
}

/**
 * The dashboard with its name and description in the reader's language
 * when a translation was resolved (dashboard-language-content
 * REQ-LANGUI-002), so the title widget shows those and the page draws no
 * second heading.
 *
 * @param {object|null} dashboard The open dashboard.
 * @param {{name?: string, description?: string}|null} translation The resolved translation.
 * @return {object|null}
 * @spec openspec/changes/archive/2026-11-29-title-widget-holds-more/specs/dashboard-title-widget/spec.md#requirement-the-dashboard-title-is-a-widget-req-ttl-001
 */
export function translatedDashboard(dashboard, translation) {
	if (!dashboard || !translation) {
		return dashboard
	}
	const name = String(translation.name ?? '').trim()
	const description = String(translation.description ?? '').trim()
	return {
		...dashboard,
		name: name !== '' ? name : dashboard.name,
		description: description !== '' ? description : dashboard.description,
	}
}
