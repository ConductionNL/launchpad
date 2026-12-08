/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Each Notepad keeps its own note, under `notepad.<dashboard id>.<widget id>`
 * (#3755). Before, every Notepad shared `notepad.dashboard.notepad`; the first
 * Notepad that loads empty takes that note over, so it is not lost.
 */

/** The key every Notepad shared before it had its own. */
export const LEGACY_NOTEPAD_KEY = 'notepad.dashboard.notepad'

let claim = null

/**
 * Forget which Notepad took the shared note over; for tests.
 *
 * @return {void}
 * @spec openspec/specs/widgets/spec.md
 */
export function resetNotepadClaim() {
	claim = null
}

/**
 * The reader's preference group as a Notepad reads it: unchanged, except
 * that an empty note of its own takes over the shared note once (#3755).
 *
 * @param {object|null} group The preference group (`read`, `write`, ...) from CnAppRoot.
 * @return {object|null} The wrapped group, or null without one.
 * @spec openspec/specs/widgets/spec.md
 */
export function withLegacyNotepad(group) {
	if (!group) {
		return null
	}
	return {
		...group,
		read: (key, fallback = null) => readWithLegacy(group, key, fallback),
		write: (key, value) => group.write(key, value),
	}
}

/**
 * Read a preference; an empty note of a Notepad falls back to the shared note
 * the first Notepad takes over.
 *
 * @param {object} group The preference group.
 * @param {string} key The preference key.
 * @param {string|number|boolean|Array|object|null} fallback What to answer without a value.
 * @return {Promise<string|number|boolean|Array|object|null>}
 * @spec openspec/specs/widgets/spec.md
 */
async function readWithLegacy(group, key, fallback) {
	const value = await group.read(key, null)
	if (value !== null && value !== undefined) {
		return value
	}
	const moved = isOwnNotepadKey(key) ? await claimLegacyNote(group, key) : null
	return moved ?? fallback
}

/**
 * @param {string} key A preference key.
 * @return {boolean} Whether it is one Notepad's own note.
 * @spec openspec/specs/widgets/spec.md
 */
function isOwnNotepadKey(key) {
	return String(key).startsWith('notepad.') && key !== LEGACY_NOTEPAD_KEY
}

/**
 * The shared note, for the one Notepad that took it over; null for any other.
 *
 * @param {object} group The preference group.
 * @param {string} key The Notepad's own key.
 * @return {Promise<object|null>}
 * @spec openspec/specs/widgets/spec.md
 */
async function claimLegacyNote(group, key) {
	if (claim === null) {
		claim = moveLegacyNote(group, key)
	}
	const result = await claim
	return result?.key === key ? result.note : null
}

/**
 * Copy the shared note to one Notepad's own key and empty the shared one.
 *
 * @param {object} group The preference group.
 * @param {string} key The Notepad's own key.
 * @return {Promise<{key: string, note: object}|null>}
 * @spec openspec/specs/widgets/spec.md
 */
async function moveLegacyNote(group, key) {
	const note = await group.read(LEGACY_NOTEPAD_KEY, null)
	if (typeof note?.text !== 'string' || note.text.trim() === '') {
		return null
	}
	if (!(await group.write(key, note))) {
		return null
	}
	await group.write(LEGACY_NOTEPAD_KEY, null)
	return { key, note }
}
