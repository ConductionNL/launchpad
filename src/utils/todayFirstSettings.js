/*!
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
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-005-the-widget-is-configuration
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

// How each setting is cleaned; the hex wave keys also mark the content as using them.
const NORMALISE = {
	limit: (v) => (LIMIT_OPTIONS.includes(v) ? v : DEFAULT_LIMIT),
	firstTitle: (v) => String(v ?? ''),
	hexWave: (v) => v === true,
	hexWaveEmblem: (v) => String(v ?? ''),
}
const HEX_WAVE_KEYS = ['hexWave', 'hexWaveEmblem']

/**
 * Apply one change to the settings.
 *
 * @param {object} settings The current settings.
 * @param {object} change The changed setting(s).
 * @return {object} The new settings.
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-005-the-widget-is-configuration
 */
export function applyChange(settings, change) {
	const next = { ...settings }
	for (const key of Object.keys(NORMALISE).filter((k) => k in change)) {
		next[key] = NORMALISE[key](change[key])
		next.hexWaveTouched ||= HEX_WAVE_KEYS.includes(key)
	}
	return next
}

/**
 * The content to send: the rest of the content with the settings on top.
 *
 * @param {object} base The content the form started from.
 * @param {object} settings The settings.
 * @return {object}
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-005-the-widget-is-configuration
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
