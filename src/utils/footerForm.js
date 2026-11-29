/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Footer card of board LpBeheerNavigatie as the structured footer config
 * (REQ-FTR-003): Contact is the organisation line, E-mail the address line,
 * each 'Label | https://…' line of the links field a link, the disclaimer the
 * legal line, laid out inline as the board's preview shows.
 */

/**
 * Read 'Label | URL' lines into links; a line without a label uses its URL,
 * a line without an http(s) URL is left out.
 *
 * @param {string} text The links field.
 * @return {Array<{label: string, url: string}>} The links.
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-003-structured-mode-form-based-configuration
 */
export function parseFooterLinks(text) {
	const links = []
	for (const raw of String(text ?? '').split('\n')) {
		const line = raw.trim()
		if (line === '') {
			continue
		}
		const bar = line.lastIndexOf('|')
		const label = bar >= 0 ? line.slice(0, bar).trim() : ''
		const url = (bar >= 0 ? line.slice(bar + 1) : line).trim()
		if (!/^https?:\/\/\S+$/i.test(url)) {
			continue
		}
		links.push({ label: label || url, url })
	}
	return links
}

/**
 * Write links back as 'Label | URL' lines.
 *
 * @param {Array<{label: string, url: string}>} links The links.
 * @return {string} The links field.
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-003-structured-mode-form-based-configuration
 */
export function formatFooterLinks(links) {
	return (Array.isArray(links) ? links : [])
		.filter((link) => link && typeof link.url === 'string')
		.map((link) => `${link.label || link.url} | ${link.url}`)
		.join('\n')
}

/**
 * The form's fields from a stored footer config.
 *
 * @param {object|null} config The stored `footerConfig`.
 * @return {{contact: string, email: string, links: string, disclaimer: string}} The fields.
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-003-structured-mode-form-based-configuration
 */
export function footerFormFromConfig(config) {
	const c = config && typeof config === 'object' && !Array.isArray(config) ? config : {}
	const text = (value) => (typeof value === 'string' ? value : '')
	return {
		contact: text(c.organisation),
		email: text(c.address),
		links: formatFooterLinks(c.links),
		disclaimer: text(c.legal),
	}
}

/**
 * The structured config the form stores, keeping a stored logo and year.
 *
 * @param {{contact: string, email: string, links: string, disclaimer: string}} form The fields.
 * @param {object|null} stored The stored `footerConfig`, for the keys the form does not show.
 * @return {object} The `footerConfig`.
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-003-structured-mode-form-based-configuration
 */
export function footerConfigFromForm(form, stored = null) {
	const config = {
		organisation: String(form.contact ?? '').trim(),
		address: String(form.email ?? '').trim(),
		links: parseFooterLinks(form.links),
		legal: String(form.disclaimer ?? '').trim(),
		layoutMode: 'inline',
	}
	if (stored && typeof stored.logoUrl === 'string' && stored.logoUrl !== '') {
		config.logoUrl = stored.logoUrl
	}
	if (stored && Number.isInteger(stored.copyrightYear)) {
		config.copyrightYear = stored.copyrightYear
	}
	return config
}

/**
 * Whether the form holds anything to show (an empty form switches the
 * footer off, REQ-FTR-001).
 *
 * @param {object} config The `footerConfig` from the form.
 * @return {boolean} True when the footer has content.
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-001-global-footer-enabledisable
 */
export function footerHasContent(config) {
	return config.organisation !== '' || config.address !== '' || config.links.length > 0 || config.legal !== ''
}

/**
 * The board's preview line: contact · link labels · disclaimer.
 *
 * @param {object} config The `footerConfig` from the form.
 * @return {string} The preview text, empty when there is nothing to show.
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-004-footer-rendering--global-content
 */
export function footerPreview(config) {
	return [config.organisation, ...config.links.map((link) => link.label), config.legal]
		.filter((part) => part !== '')
		.join(' · ')
}
