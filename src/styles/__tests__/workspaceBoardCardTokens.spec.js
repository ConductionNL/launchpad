/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A widget card in the board look reads its header, title, body inset and
 * link rows from tokens, so a token set draws its own card (board
 * officeeu/LpWorkspace: a 20px header, an 18px semibold title in the heading
 * colour, a rule under it, link rows under a rule). Without the tokens every
 * value is the board look's own.
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const css = readFileSync(resolve(__dirname, '../workspace.css'), 'utf8')
	.replace(/\/\*[\s\S]*?\*\//g, '')
	.replace(/\s+/g, ' ')

const title = readFileSync(
	resolve(__dirname, '../../components/Widgets/Renderers/TitleWidget.vue'),
	'utf8',
).replace(/\s+/g, ' ')

/**
 * The declarations of the first rule whose selector ends with `selectorEnd`.
 *
 * @param {string} source The stylesheet, whitespace collapsed.
 * @param {string} selectorEnd The end of the rule's selector.
 * @return {string} The rule's body, or '' when there is none.
 */
function body(source, selectorEnd) {
	const blocks = source.match(/[^{}]+\{[^}]*\}/g) ?? []
	const block = blocks.find((b) =>
		b.slice(0, b.indexOf('{')).trim().endsWith(selectorEnd),
	)
	return block ? block.slice(block.indexOf('{')) : ''
}

describe('workspace.css board card tokens', () => {
	it('reads the card header from tokens with the board look as default', () => {
		const head = body(
			css,
			'.cn-look-board .launchpad-container .cn-widget-wrapper--nc-dashboard .cn-widget-wrapper__header',
		)
		expect(head).toContain(
			'padding: var(--cn-board-card-head-padding, 16px 18px 8px)',
		)
		expect(head).toContain('border-bottom: var(--cn-board-card-head-rule, none)')
	})

	it('reads the card title from tokens', () => {
		const rule = body(
			css,
			'.cn-look-board .launchpad-container .cn-widget-wrapper--nc-dashboard .cn-widget-wrapper__title',
		)
		expect(rule).toContain('font-size: var(--cn-board-card-title-size, 16px)')
		expect(rule).toContain('font-weight: var(--cn-board-card-title-weight, 700)')
		expect(rule).toContain('color: var(--cn-board-card-title-color, inherit)')
	})

	it('reads the card body inset from a token', () => {
		const rule = body(
			css,
			'.cn-look-board .launchpad-container .cn-widget-wrapper--nc-dashboard .cn-widget-wrapper__content',
		)
		expect(rule).toContain(
			'padding: var(--cn-board-card-content-padding, 0 18px 12px)',
		)
	})

	it('reads the link rows and their widget inset from tokens', () => {
		const row = body(
			css,
			'.cn-look-board .launchpad-container .cn-links-widget__link--card-row',
		)
		expect(row).toContain('padding: var(--cn-board-link-row-padding, 10px 12px)')
		expect(row).toContain(
			'border-width: var(--cn-board-link-row-border-width, 1px)',
		)
		expect(row).toContain('border-radius: var(--cn-board-link-row-radius, 8px)')
		expect(row).toContain('--cn-board-link-row-background')
		const widget = body(
			css,
			'.launchpad-widget:not(.launchpad-widget--ground) .cn-widget-wrapper--nc-dashboard .cn-links-widget--card-row',
		)
		expect(widget).toContain('padding: var(--cn-board-links-padding, 12px)')
		expect(
			body(css, '.cn-links-widget--card-row .cn-links-widget__items'),
		).toContain('gap: var(--cn-board-link-row-gap, 10px)')
	})

	it('reads the recent work header gap from a token', () => {
		expect(
			body(css, '.recent-work__list ) > .cn-widget-wrapper__header'),
		).toContain('padding-bottom: var(--cn-board-recent-work-head-gap, 4px)')
		expect(
			body(css, '.recent-work__list ) > .cn-widget-wrapper__header'),
		).toContain('border-bottom: none')
	})

	it('reads the greeting weight and colour from tokens', () => {
		const rule = body(
			title,
			'.lp-title-widget--greeting-heading .lp-title-widget__title',
		)
		expect(rule).toContain('font-weight: var(--lp-title-greeting-weight, 700)')
		expect(rule).toContain(
			'color: var(--lp-title-greeting-color, var(--color-main-text))',
		)
	})
})
