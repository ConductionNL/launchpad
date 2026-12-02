/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Status colours used as TEXT read the theme's text variants: on Nextcloud 34
 * `--color-error` and `--color-warning` are pale backgrounds (#FFE7E7,
 * #FFEEC5), so text in them is unreadable on a white card.
 *
 * @spec openspec/changes/attention-when-readable/specs/widgets/spec.md
 */
import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const RENDERERS = path.resolve(__dirname, '..')

/**
 * The declarations of every rule whose selector contains `needle`.
 *
 * @param {string} file A renderer file name.
 * @param {string} needle Part of a selector.
 * @return {string[]} The declaration blocks.
 */
function blocksFor(file, needle) {
	const style = fs.readFileSync(path.join(RENDERERS, file), 'utf8').split('<style')[1] || ''
	const out = []
	for (const match of style.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
		if (match[1].includes(needle)) {
			out.push(match[2])
		}
	}
	return out
}

describe('status colours as text', () => {
	it('the attention list paints an error row\'s "when" in the error text colour', () => {
		const blocks = blocksFor('AttentionWidget.vue', '.attention-widget__item--error .attention-widget__when')
		expect(blocks).toHaveLength(1)
		expect(blocks[0]).toMatch(/color:\s*var\(--color-error-text\)/)
	})

	it('the attention list paints a warning row\'s "when" in the warning text colour', () => {
		const blocks = blocksFor('AttentionWidget.vue', '.attention-widget__item--warning .attention-widget__when')
		expect(blocks).toHaveLength(1)
		expect(blocks[0]).toMatch(/color:\s*var\(--color-warning-text\)/)
	})

	it('the calendar failure note uses the warning text colour', () => {
		const blocks = blocksFor('CalendarWidget.vue', '.calendar-widget__failures')
		expect(blocks).toHaveLength(1)
		expect(blocks[0]).toMatch(/color:\s*var\(--color-warning-text\)/)
	})
})
