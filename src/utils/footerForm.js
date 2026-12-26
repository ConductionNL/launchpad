/*!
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
	return String(text ?? '')
		.split('\n')
		.map(parseFooterLink)
		.filter((link) => link !== null)
}

/**
 * One 'Label | URL' line as a link, or null when it holds no web address.
 *
 * @param {string} raw The line.
 * @return {{label: string, url: string}|null} The link.
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-003-structured-mode-form-based-configuration
 */
export function parseFooterLink(raw) {
	const line = raw.trim()
	const bar = line.lastIndexOf('|')
	const url = line.slice(bar + 1).trim()
	if (!/^https?:\/\/\S+$/i.test(url)) {
		return null
	}
	const label = bar >= 0 ? line.slice(0, bar).trim() : ''
	return { label: label || url, url }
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
	const c =
		config && typeof config === 'object' && !Array.isArray(config) ? config : {}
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
	return {
		organisation: trimmed(form.contact),
		address: trimmed(form.email),
		links: parseFooterLinks(form.links),
		legal: trimmed(form.disclaimer),
		layoutMode: 'inline',
		...keptFooterKeys(stored),
	}
}

/**
 * A form value as trimmed text.
 *
 * @param {unknown} value The value.
 * @return {string} The text.
 */
function trimmed(value) {
	return String(value ?? '').trim()
}

/**
 * The stored keys the form does not show: the logo and the year.
 *
 * @param {object|null} stored The stored `footerConfig`.
 * @return {object} The kept keys.
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-003-structured-mode-form-based-configuration
 */
export function keptFooterKeys(stored) {
	const kept = {}
	if (typeof stored?.logoUrl === 'string' && stored.logoUrl !== '') {
		kept.logoUrl = stored.logoUrl
	}
	if (Number.isInteger(stored?.copyrightYear)) {
		kept.copyrightYear = stored.copyrightYear
	}
	return kept
}

/**
 * Read the footer settings answer into the card's state: the stored config
 * and whether an HTML footer (which keeps precedence) is set.
 *
 * @param {object} body The settings answer, possibly wrapped in `data`.
 * @return {{stored: object|null, htmlFooter: boolean}} The state.
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-002-html-mode--raw-html-input-and-sanitisation
 */
export function footerSettingsState(body) {
	const settings = body?.data ?? body ?? {}
	const config = settings.footerConfig
	return {
		stored: config && typeof config === 'object' ? config : null,
		htmlFooter: hasHtml(settings.footerHtml),
	}
}

/**
 * Whether a stored footer HTML (a string or a language map) holds anything.
 *
 * @param {unknown} html The stored footer HTML.
 * @return {boolean} True when set.
 */
function hasHtml(html) {
	if (typeof html === 'string') {
		return html.trim() !== ''
	}
	return html !== null && typeof html === 'object' && Object.keys(html).length > 0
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
	return (
		config.organisation !== ''
		|| config.address !== ''
		|| config.links.length > 0
		|| config.legal !== ''
	)
}

/**
 * The board's preview line: contact · link labels · disclaimer.
 *
 * @param {object} config The `footerConfig` from the form.
 * @return {string} The preview text, empty when there is nothing to show.
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-004-footer-rendering--global-content
 */
export function footerPreview(config) {
	return [
		config.organisation,
		...config.links.map((link) => link.label),
		config.legal,
	]
		.filter((part) => part !== '')
		.join(' · ')
}
