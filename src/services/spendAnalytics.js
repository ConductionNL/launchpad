/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spend-analytics runtime data layer (REQ-SAW-004, REQ-SAW-005).
 *
 * Fetches procurement + financial spend data live at render time from
 * sibling apps via the shared GraphQL client (`graphqlClient.js`) and
 * aggregates it into the shapes the renderer consumes. Two sources:
 *  - financeq → `transactions { totalAmount currency }` (summary, trend,
 *    top categories),
 *  - procest  → `cases { vendor totalCommitted }` (top vendors).
 *
 * Each source is fetched independently so a partially-available fleet
 * (financeq present, procest absent) still renders the parts it can —
 * the caller branches on the per-source `available` flag (REQ-SAW-005
 * "partial sibling availability"). This module never throws on a
 * missing sibling app; it returns `{available: false, reason}` so the
 * widget renders an empty-state, never a 500.
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { GraphQLSourceError, queryGraphql } from './graphqlClient.js'

/**
 * Sibling app ids this widget reads from (REQ-SAW-004).
 *
 * NOT REPOINTED, DELIBERATELY (2026-09-09). `procest` is a retired app id and
 * its successor is `dossiq`, but renaming it here would look like a fix and be
 * none: both ids feed `queryGraphql()`, which builds `/apps/<app>/graphql`, and
 * that route is published by NO fleet app under either name. Read off dossiq
 * `development`: `appinfo/routes.php` has no `graphql` entry at all. OpenRegister
 * serves GraphQL at `/apps/openregister/api/graphql`, so the endpoint this module
 * needs is OR's, not the sibling's, and `resolveGraphqlUrl()` is what has to
 * change. `financeq` is not a fleet app at all.
 *
 * Fix the endpoint first; the id then follows in the same change, resolved
 * through `OC.appswebroots` rather than hardcoded, so an instance on either
 * release keeps working.
 */
export const SPEND_SOURCES = Object.freeze({
	FINANCE: 'financeq',
	PROCEST: 'procest',
})

/**
 * financeq spend query — transactions in the selected period window.
 * The `period` filter is passed as a variable (REQ-SAW-004 scenario:
 * "the query MUST include the period filter as a variable").
 */
export const FINANCE_SPEND_QUERY = `query SpendSummary($period: String!, $categoryIds: [String!], $departmentIds: [String!]) {
  transactions(period: $period, categoryIds: $categoryIds, departmentIds: $departmentIds)
  {
    totalAmount
    currency
    category
    bookedAt
  }
}`

/**
 * procest vendor commitment query — committed spend per vendor on cases.
 */
export const PROCEST_VENDOR_QUERY = `query VendorCommitments($period: String!, $vendorIds: [String!]) {
  cases(period: $period, vendorIds: $vendorIds)
  {
    vendor
    totalCommitted
    caseId
  }
}`

/**
 * Map a thrown {@link GraphQLSourceError} to a stable per-source
 * unavailable envelope. Re-throws anything that is not a source error
 * so genuine programming bugs surface in dev.
 *
 * @param {unknown} err  the caught error
 * @return {{available: false, reason: string, code: string}}
 */
function toUnavailable(err) {
	if (err instanceof GraphQLSourceError) {
		return { available: false, reason: err.message, code: err.code }
	}
	throw err
}

/**
 * Fetch + aggregate the financeq summary for a placement.
 *
 * @param {object} params               aggregation parameters
 * @param {string} params.period        one of month|quarter|ytd|fy
 * @param {string[]} [params.categoryIds]   CPV / category filter
 * @param {string[]} [params.departmentIds] cost-centre filter
 * @return {Promise<object>} `{available, total, currency, byCategory, trend}`
 *   or `{available:false, reason, code}` when financeq is absent/empty
 * @spec openspec/specs/launchpad-spend-analytics-widget/spec.md
 */
export async function fetchFinanceSummary({
	period,
	categoryIds = [],
	departmentIds = [],
}) {
	let data
	try {
		data = await queryGraphql({
			app: SPEND_SOURCES.FINANCE,
			query: FINANCE_SPEND_QUERY,
			variables: { period, categoryIds, departmentIds },
		})
	} catch (err) {
		return toUnavailable(err)
	}

	const rows = Array.isArray(data?.transactions) ? data.transactions : []
	return rows.length === 0 ? emptyFinanceSummary() : summariseTransactions(rows)
}

/**
 * The finance summary for a period without transactions.
 *
 * @return {object} `{available, empty, total, currency, byCategory, trend}`
 */
function emptyFinanceSummary() {
	return {
		available: true,
		empty: true,
		total: 0,
		currency: 'EUR',
		byCategory: [],
		trend: [],
	}
}

/**
 * A transaction's amount, with a missing or non-numeric amount read as 0.
 *
 * @param {object} row A transaction.
 * @return {number} The amount.
 */
function amountOf(row) {
	return Number(row.totalAmount) || 0
}

/**
 * A transaction's category, `uncategorised` when it has none.
 *
 * @param {object} row A transaction.
 * @return {string} The category.
 */
function categoryOf(row) {
	return typeof row.category === 'string' && row.category
		? row.category
		: 'uncategorised'
}

/**
 * A transaction's booking month (`YYYY-MM`), `unknown` when it has no date.
 *
 * @param {object} row A transaction.
 * @return {string} The month.
 */
function monthOf(row) {
	return typeof row.bookedAt === 'string' ? row.bookedAt.slice(0, 7) : 'unknown'
}

/**
 * Sum the transaction amounts per key, in the order the keys first appear.
 *
 * @param {Array<object>} rows The transactions.
 * @param {(row: object) => string} keyOf Reads the key of a transaction.
 * @return {Array<[string, number]>} The key and amount pairs.
 */
function sumAmountsBy(rows, keyOf) {
	const totals = new Map()
	for (const row of rows) {
		const key = keyOf(row)
		totals.set(key, (totals.get(key) || 0) + amountOf(row))
	}
	return [...totals.entries()]
}

/**
 * The finance summary of a non-empty list of transactions: the total, the
 * first currency named, the amount per category (largest first) and per
 * booking month (oldest first).
 *
 * @param {Array<object>} rows The transactions.
 * @return {object} `{available, empty, total, currency, byCategory, trend}`
 */
function summariseTransactions(rows) {
	const currency =
		rows.find((row) => typeof row.currency === 'string')?.currency || 'EUR'
	const total = rows.reduce((sum, row) => sum + amountOf(row), 0)
	const byCategory = sumAmountsBy(rows, categoryOf)
		.map(([category, amount]) => ({ category, amount }))
		.sort((a, b) => b.amount - a.amount)
	const trend = sumAmountsBy(rows, monthOf)
		.map(([month, amount]) => ({ month, amount }))
		.sort((a, b) => a.month.localeCompare(b.month))

	return { available: true, empty: false, total, currency, byCategory, trend }
}

/**
 * Fetch + aggregate the procest vendor commitments for a placement.
 *
 * @param {object} params             aggregation parameters
 * @param {string} params.period      one of month|quarter|ytd|fy
 * @param {string[]} [params.vendorIds]  supplier filter
 * @return {Promise<object>} `{available, topVendors}` or
 *   `{available:false, reason, code}` when procest is absent
 * @spec openspec/specs/launchpad-spend-analytics-widget/spec.md
 */
export async function fetchVendorCommitments({ period, vendorIds = [] }) {
	let data
	try {
		data = await queryGraphql({
			app: SPEND_SOURCES.PROCEST,
			query: PROCEST_VENDOR_QUERY,
			variables: { period, vendorIds },
		})
	} catch (err) {
		return toUnavailable(err)
	}

	const rows = Array.isArray(data?.cases) ? data.cases : []
	if (rows.length === 0) {
		return { available: true, empty: true, topVendors: [] }
	}

	return { available: true, empty: false, topVendors: topVendorsOf(rows) }
}

/**
 * The committed amount per vendor, largest first.
 *
 * @param {Array<object>} rows The procest cases.
 * @return {Array<{vendor: string, committed: number}>}
 */
function topVendorsOf(rows) {
	const vendorMap = new Map()
	for (const row of rows) {
		const vendor = vendorName(row.vendor)
		vendorMap.set(
			vendor,
			(vendorMap.get(vendor) || 0) + (Number(row.totalCommitted) || 0),
		)
	}
	return [...vendorMap.entries()]
		.map(([vendor, committed]) => ({ vendor, committed }))
		.sort((a, b) => b.committed - a.committed)
}

/**
 * A row's vendor name, `unknown` without one.
 *
 * @param {unknown} vendor The vendor field.
 * @return {string}
 */
function vendorName(vendor) {
	return typeof vendor === 'string' && vendor ? vendor : 'unknown'
}

/**
 * The openconnector LLM source alias the AI-insight path routes through
 * (REQ-SAW-006). Per `reference_llphant-ollama-think-false`, this is the
 * local Ollama + Qwen source registered in openconnector as `local-llm`
 * — launchpad never talks to Ollama directly and imports no LLM SDK.
 */
export const LLM_SOURCE_ALIAS = 'local-llm'

/**
 * Request an AI-generated spend narrative through openconnector's LLM
 * source endpoint (REQ-SAW-006). launchpad MUST NOT call `localhost:11434`
 * or any Ollama / hosted-LLM URL directly — the request always targets
 * openconnector, which owns the model hand-off. When openconnector (or
 * the `local-llm` source) is absent the call 404s and we surface a typed
 * unavailable envelope so the widget disables the AI panel gracefully
 * (REQ-SAW-006 scenario "openconnector absent disables AI panel").
 *
 * @param {object} params              inference parameters
 * @param {object} params.summary      the spend summary used as context
 * @param {number} [params.timeoutMs]  per-call timeout
 * @return {Promise<object>} `{available:true, narrative}` or
 *   `{available:false, reason, code}`
 * @spec openspec/specs/launchpad-spend-analytics-widget/spec.md
 */
export async function fetchSpendNarrative({ summary, timeoutMs = 5000 }) {
	// NOT REPOINTED, DELIBERATELY (2026-09-09). `openconnector` is retired and
	// its successor is `integriq`, but `/api/sources/{source}/call` is not a
	// route integriq publishes, and `git log -S` over openconnector's full
	// history finds it was never added under the old name either. Integriq's
	// SourcesController exposes only `test`, `logs` and the two circuit-breaker
	// actions, and the app has no LLM/inference endpoint at all: no `local-llm`,
	// no Ollama reference anywhere in the repo.
	//
	// Renaming the segment would turn one 404 into another while the diff read
	// as a fix, and would hide the real gap: REQ-SAW-006 depends on a connector
	// surface that does not exist. The nearest published thing is
	// `POST /api/datasource/{sourceId}/resolve`, a read-only dashboard value
	// resolver that dispatches a GET, which is not an inference call. This needs
	// an integriq-side endpoint before the name here means anything.
	//
	// @stale-fleet-app-id exclude the route exists under NEITHER name. Re-verified
	// 2026-09-10 against integriq `development`: SourcesController publishes only
	// test, logs, tripCircuitBreaker and resetCircuitBreaker, and
	// `git log -S "sources/{source}/call"` and `git log -S "sources#call"` over its
	// full 3,960-commit history, which spans the whole openconnector era, both
	// return nothing. The app has no inference endpoint at all. REQ-SAW-006 waits
	// on an integriq surface that has never been built, so repointing the segment
	// would turn one 404 into another while hiding that gap.
	const url = generateUrl('/apps/openconnector/api/sources/{source}/call', {
		source: LLM_SOURCE_ALIAS,
	})
	try {
		const response = await axios.post(
			url,
			{
				// Conduction local-LLM defaults per reference_llphant-ollama-think-false.
				think: false,
				keep_alive: -1,
				context: { spendSummary: summary },
			},
			{ timeout: timeoutMs },
		)
		return { available: true, narrative: narrativeOf(response?.data) }
	} catch (err) {
		return narrativeUnavailable(err)
	}
}

/**
 * The narrative text of an inference answer, '' without one.
 *
 * @param {object|undefined} data The answer.
 * @return {string}
 */
function narrativeOf(data) {
	return String(data?.narrative ?? data?.message ?? '')
}

/**
 * The unavailable envelope of a failed inference call: not installed (404),
 * timed out, or a network error.
 *
 * @param {unknown} err What the call rejected with.
 * @return {{available: false, reason: string, code: string}}
 */
function narrativeUnavailable(err) {
	if (err?.response?.status === 404) {
		return {
			available: false,
			reason: 'openconnector local-llm source is not configured',
			code: 'not_installed',
		}
	}
	if (err?.code === 'ECONNABORTED') {
		return {
			available: false,
			reason: 'The LLM source did not respond in time',
			code: 'timeout',
		}
	}
	return {
		available: false,
		reason: err?.message || 'Inference failed',
		code: 'network_error',
	}
}

/**
 * Resolve a deep-link to a sibling app's detail surface (REQ-SAW-007).
 * launchpad MUST NOT mirror sibling-app pages — clicking a row navigates
 * to the owning app's detail URL, resolved here via the Nextcloud route
 * helper (the OR deep-link registry contract). Returns an absolute path
 * the caller assigns to `window.location` / an anchor `href`.
 *
 * @param {string} app    the owning sibling app id (e.g. `financeq`)
 * @param {string} kind   the entity kind segment (e.g. `transaction`)
 * @param {string} id     the entity identifier
 * @return {string} the sibling app's detail URL
 * @spec openspec/specs/launchpad-spend-analytics-widget/spec.md
 */
export function resolveDeepLink(app, kind, id) {
	return generateUrl('/apps/{app}/{kind}/{id}', { app, kind, id: String(id) })
}
