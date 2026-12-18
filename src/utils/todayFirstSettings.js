/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The settings of the `today-first` widget form, read from and written to
 * the placement content.
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-005-the-widget-is-configuration
 */

export const DEFAULT_LIMIT = 3
export const LIMIT_OPTIONS = [1, 2, 3, 4, 5]
export const DEFAULT_EMBLEM = '/apps/launchpad/img/conduction-logo-white.svg'

/**
 * Read the settings out of a placement's content.
 *
 * @param {object} initial The content.
 * @return {object} limit, firstTitle, hexWave, hexWaveEmblem and whether the hex wave keys are in use.
 */
export function readSettings(initial) {
	const limit = Number(initial.limit)
	return {
		limit: LIMIT_OPTIONS.includes(limit) ? limit : DEFAULT_LIMIT,
		firstTitle: typeof initial.firstTitle === 'string' ? initial.firstTitle : '',
		hexWave: initial.hexWave === true,
		hexWaveEmblem:
			typeof initial.hexWaveEmblem === 'string'
				? initial.hexWaveEmblem
				: DEFAULT_EMBLEM,
		// The hex wave keys travel only once the content has them or the reader changed them.
		hexWaveTouched: 'hexWave' in initial || 'hexWaveEmblem' in initial,
	}
}

/**
 * Apply one change to the settings.
 *
 * @param {object} settings The current settings.
 * @param {object} change The changed setting(s).
 * @return {object} The new settings.
 */
export function applyChange(settings, change) {
	const next = { ...settings }
	if ('limit' in change) {
		next.limit = LIMIT_OPTIONS.includes(change.limit)
			? change.limit
			: DEFAULT_LIMIT
	}
	if ('firstTitle' in change) {
		next.firstTitle = String(change.firstTitle ?? '')
	}
	if ('hexWave' in change) {
		next.hexWave = change.hexWave === true
		next.hexWaveTouched = true
	}
	if ('hexWaveEmblem' in change) {
		next.hexWaveEmblem = String(change.hexWaveEmblem ?? '')
		next.hexWaveTouched = true
	}
	return next
}

/**
 * The content to send: the rest of the content with the settings on top.
 *
 * @param {object} base The content the form started from.
 * @param {object} settings The settings.
 * @return {object}
 */
export function toContent(base, settings) {
	return {
		...base,
		limit: settings.limit,
		firstTitle: settings.firstTitle,
		...(settings.hexWaveTouched
			? { hexWave: settings.hexWave, hexWaveEmblem: settings.hexWaveEmblem }
			: {}),
	}
}
