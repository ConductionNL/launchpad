/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `footerForm.js`: the Footer card's fields to and
 * from the structured footer config (REQ-FTR-003).
 */

import { describe, expect, it } from 'vitest'
import {
	footerConfigFromForm,
	footerFormFromConfig,
	footerHasContent,
	footerPreview,
	formatFooterLinks,
	parseFooterLinks,
} from '../footerForm.js'

describe('footer links', () => {
	it('reads Label | URL lines, uses the URL without a label, drops lines without a web address', () => {
		expect(
			parseFooterLinks(
				'Privacy | https://x.nl/privacy\n\n https://x.nl/a11y \nBroken | ftp://x\nNo url',
			),
		).toEqual([
			{ label: 'Privacy', url: 'https://x.nl/privacy' },
			{ label: 'https://x.nl/a11y', url: 'https://x.nl/a11y' },
		])
		expect(parseFooterLinks(undefined)).toEqual([])
	})

	it('writes them back as lines', () => {
		expect(
			formatFooterLinks([
				{ label: 'Privacy', url: 'https://x.nl/p' },
				{ url: 'https://x.nl/b' },
				null,
			]),
		).toBe('Privacy | https://x.nl/p\nhttps://x.nl/b | https://x.nl/b')
		expect(formatFooterLinks('nope')).toBe('')
	})
})

describe('footer form and config', () => {
	const form = {
		contact: ' Servicedesk 0180 123 456 ',
		email: 'servicedesk@x.nl',
		links: 'Privacy | https://x.nl/p\nAccessibility | https://x.nl/a',
		disclaimer: 'Internal use',
	}

	it('builds the inline config, keeping a stored logo and year', () => {
		expect(
			footerConfigFromForm(form, {
				logoUrl: 'https://x.nl/logo.svg',
				copyrightYear: 2026,
			}),
		).toEqual({
			organisation: 'Servicedesk 0180 123 456',
			address: 'servicedesk@x.nl',
			links: [
				{ label: 'Privacy', url: 'https://x.nl/p' },
				{ label: 'Accessibility', url: 'https://x.nl/a' },
			],
			legal: 'Internal use',
			layoutMode: 'inline',
			logoUrl: 'https://x.nl/logo.svg',
			copyrightYear: 2026,
		})
	})

	it('reads the fields back from a config, and empty fields from nothing', () => {
		const config = footerConfigFromForm(form)
		expect(footerFormFromConfig(config)).toEqual({
			contact: 'Servicedesk 0180 123 456',
			email: 'servicedesk@x.nl',
			links: 'Privacy | https://x.nl/p\nAccessibility | https://x.nl/a',
			disclaimer: 'Internal use',
		})
		expect(footerFormFromConfig(null)).toEqual({
			contact: '',
			email: '',
			links: '',
			disclaimer: '',
		})
		expect(footerFormFromConfig([1])).toEqual({
			contact: '',
			email: '',
			links: '',
			disclaimer: '',
		})
	})

	it('previews the board line and knows when there is nothing to show', () => {
		const config = footerConfigFromForm(form)
		expect(footerPreview(config)).toBe(
			'Servicedesk 0180 123 456 · Privacy · Accessibility · Internal use',
		)
		expect(footerHasContent(config)).toBe(true)
		const empty = footerConfigFromForm({
			contact: '',
			email: '',
			links: '',
			disclaimer: '',
		})
		expect(footerHasContent(empty)).toBe(false)
		expect(footerPreview(empty)).toBe('')
	})
})
