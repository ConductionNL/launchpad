// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The allowed websites list of the General tab (REQ-ASET-021): each host with
 * its purpose, Embed, Fetch or Embed and fetch. Pure, so the mapping runs
 * under vitest with nothing mocked; the server normalises and checks hosts.
 *
 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
 */

import { translate as t } from '@nextcloud/l10n'

/** @type {string[]} The purposes, in the order the select offers them. */
export const PURPOSES = ['embed', 'fetch', 'both']

/**
 * The purpose of a stored site.
 *
 * @param {{embed?: boolean, fetch?: boolean}} site The site.
 * @return {'embed'|'fetch'|'both'} The purpose; `embed` when neither is set.
 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
 */
export function purposeOf(site) {
	if (site?.embed === true && site?.fetch === true) {
		return 'both'
	}
	return site?.fetch === true ? 'fetch' : 'embed'
}

/**
 * A site as the server stores it.
 *
 * @param {string} host The host.
 * @param {string} purpose `embed`, `fetch` or `both`.
 * @return {{host: string, embed: boolean, fetch: boolean}} The site.
 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
 */
export function siteFor(host, purpose) {
	return {
		host: String(host ?? '').trim(),
		embed: purpose === 'embed' || purpose === 'both',
		fetch: purpose === 'fetch' || purpose === 'both',
	}
}

/** The modes of the allowed websites (REQ-ASET-021): Allow all, Allow none, Only this list. */
export const ALLOWED_SITES_MODES = Object.freeze(['all', 'none', 'list'])

/**
 * The stored mode from the server's answer; 'list', the behaviour of an
 * install from before the mode, when it names none.
 *
 * @param {object} data The `{mode, sites}` answer.
 * @return {'all'|'none'|'list'}
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-behind-a-mode-req-aset-021
 */
export function modeFrom(data) {
	return ALLOWED_SITES_MODES.includes(data?.mode) ? data.mode : 'list'
}

/**
 * The rows the block edits, from a server answer: `{host, purpose}`.
 *
 * @param {object} data The answer, `{sites}`.
 * @return {Array<{host: string, purpose: string}>} The rows.
 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
 */
export function rowsFrom(data) {
	const sites = Array.isArray(data?.sites) ? data.sites : []
	return sites
		.filter((site) => typeof site?.host === 'string' && site.host !== '')
		.map((site) => ({ host: site.host, purpose: purposeOf(site) }))
}

/**
 * Add a row; a host already on the list takes the new purpose instead of
 * appearing twice. A blank host adds nothing.
 *
 * @param {Array<{host: string, purpose: string}>} rows The rows.
 * @param {string} host The entered host.
 * @param {string} purpose The chosen purpose.
 * @return {Array<{host: string, purpose: string}>} The new rows.
 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
 */
export function addRow(rows, host, purpose) {
	const entered = String(host ?? '').trim()
	if (entered === '') {
		return rows
	}
	const key = entered.toLowerCase()
	if (rows.some((row) => row.host.toLowerCase() === key)) {
		return rows.map((row) =>
			row.host.toLowerCase() === key ? { ...row, purpose } : row,
		)
	}
	return [...rows, { host: entered, purpose }]
}

/** The three reasons a widget's website is refused (REQ-ASET-023). */
export const BLOCKED_REASONS = Object.freeze([
	'blocked-none',
	'blocked-list',
	'blocked-private',
])

/** Older refusal codes of the server, and the reason each one is. */
const LEGACY_REASONS = Object.freeze({
	sites_none: 'blocked-none',
	host_not_allowed: 'blocked-list',
	private_address: 'blocked-private',
})

/**
 * The reason a refusal names, from its `reason` or one of its `errors`;
 * '' when it names none of the three.
 *
 * @param {{reason?: string, errors?: string[]}|string|null|undefined} refusal The server's answer, or a reason code.
 * @return {''|'blocked-none'|'blocked-list'|'blocked-private'}
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
 */
export function blockedReason(refusal) {
	for (const code of refusalCodes(refusal)) {
		if (BLOCKED_REASONS.includes(code)) {
			return code
		}
		if (typeof code === 'string' && Object.hasOwn(LEGACY_REASONS, code)) {
			return LEGACY_REASONS[code]
		}
	}
	return ''
}

/**
 * The codes a refusal names: the code itself, or its reason and errors.
 *
 * @param {{reason?: string, errors?: string[]}|string|null|undefined} refusal The refusal.
 * @return {Array<unknown>}
 */
function refusalCodes(refusal) {
	if (typeof refusal === 'string') {
		return [refusal]
	}
	return [
		refusal?.reason,
		...(Array.isArray(refusal?.errors) ? refusal.errors : []),
	]
}

/**
 * The host of a URL, or the text itself when it is not one.
 *
 * @param {string} url The URL.
 * @return {string}
 */
function hostOf(url) {
	try {
		return new URL(url).host || String(url ?? '')
	} catch {
		return String(url ?? '')
	}
}

/**
 * The sentence per blocked reason, given the refused host and the purpose.
 */
const BLOCKED_SENTENCES = Object.freeze({
	'blocked-none': () =>
		t('launchpad', 'Your organisation allows no websites in widgets'),
	'blocked-list': (host, purpose) =>
		purpose === 'fetch'
			? t(
					'launchpad',
					'{host} is not on the list of allowed websites for fetching',
					{ host },
				)
			: t(
					'launchpad',
					'{host} is not on the list of allowed websites for embedding',
					{ host },
				),
	'blocked-private': (host) =>
		t(
			'launchpad',
			'{host} is a private or local address, which Launchpad never fetches',
			{
				host,
			},
		),
})

/**
 * The sentence a widget shows in place of its content when its website is
 * refused, and the line that says where an administrator changes it. Every
 * widget that embeds or fetches shows these same texts (REQ-ASET-023).
 *
 * @param {string} reason One of BLOCKED_REASONS.
 * @param {string} url The refused URL.
 * @param {'embed'|'fetch'} [purpose] What the widget does with it.
 * @return {{sentence: string, line: string}|null} The texts, or null for another reason.
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
 */
export function blockedMessage(reason, url, purpose = 'embed') {
	if (!Object.hasOwn(BLOCKED_SENTENCES, reason)) {
		return null
	}
	return {
		sentence: BLOCKED_SENTENCES[reason](hostOf(url), purpose),
		line: t('launchpad', 'An administrator changes this under Security'),
	}
}

/**
 * Why the page's `img-src` refuses an image (REQ-IMG-006, REQ-ASET-023), from
 * the mode and the Embed hosts the page carries; '' when it loads, when the
 * image is on this server, or when the page does not say.
 *
 * @param {string} url The image URL.
 * @param {{mode: string, hosts: string[]}|null} sites What image widgets may load from.
 * @param {string} [origin] This page's origin.
 * @return {''|'blocked-none'|'blocked-list'}
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
 */
export function imageBlockedReason(url, sites, origin = window.location.origin) {
	const parsed = sites ? httpUrl(url) : null
	if (!parsed || parsed.origin === origin) {
		return ''
	}
	return siteRefusal(parsed, sites)
}

/**
 * A URL when it is an http(s) address, else null.
 *
 * @param {unknown} url The text.
 * @return {URL|null}
 */
function httpUrl(url) {
	if (typeof url !== 'string' || !/^https?:\/\//i.test(url.trim())) {
		return null
	}
	try {
		return new URL(url.trim())
	} catch {
		return null
	}
}

/**
 * Why the allowed sites refuse a foreign image URL, '' when they allow it.
 *
 * @param {URL} parsed The URL.
 * @param {{mode: string, hosts: string[]}} sites What image widgets may load from.
 * @return {''|'blocked-none'|'blocked-list'}
 */
function siteRefusal(parsed, sites) {
	if (sites.mode === 'none') {
		return 'blocked-none'
	}
	if (parsed.protocol !== 'https:') {
		return 'blocked-list'
	}
	if (sites.mode === 'all') {
		return ''
	}
	const host = parsed.hostname.toLowerCase()
	return sites.hosts.some((entry) => String(entry).toLowerCase() === host)
		? ''
		: 'blocked-list'
}
