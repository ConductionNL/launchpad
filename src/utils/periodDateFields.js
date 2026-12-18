/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The date fields of a register source, for the "Date field for the period"
 * choice in a widget form (dashboard-period-and-download REQ-DPD-002). A few
 * records are sampled and a field counts as a date when every value it holds
 * reads as an ISO date (`YYYY-MM-DD`, with or without a time).
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** How many records are sampled. */
const SAMPLE = 5

/** An ISO date, with or without a time. */
const ISO_DATE =
	/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/

/** @type {Map<string, Promise<Array<object>>>} */
const cache = new Map()

/**
 * The fields that hold a date in every sampled record that has a value for them.
 *
 * @param {Array<object>} records The sampled records.
 * @return {string[]} The field names, sorted.
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
 */
export function dateFieldsOf(records) {
	const verdict = new Map()
	const valued = (Array.isArray(records) ? records : [])
		.filter((record) => record && typeof record === 'object')
		.flatMap((record) => Object.entries(record))
		.filter(([field, value]) => !field.startsWith('@') && !isEmpty(value))
	for (const [field, value] of valued) {
		verdict.set(field, (verdict.get(field) ?? true) && isDate(value))
	}
	return [...verdict.entries()]
		.filter(([, date]) => date)
		.map(([field]) => field)
		.sort()
}

/**
 * Whether a value is empty: null, undefined or ''.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isEmpty(value) {
	return value === null || value === undefined || value === ''
}

/**
 * Whether a value reads as an ISO date.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isDate(value) {
	return (
		typeof value === 'string'
		&& ISO_DATE.test(value)
		&& !Number.isNaN(Date.parse(value))
	)
}

/**
 * Every field the sampled records hold, `@`-prefixed metadata left out.
 *
 * @param {Array<object>} records The sampled records.
 * @return {string[]} The field names, sorted.
 */
export function fieldsOf(records) {
	const fields = new Set(
		(Array.isArray(records) ? records : [])
			.filter((record) => record && typeof record === 'object')
			.flatMap((record) => Object.keys(record))
			.filter((field) => !field.startsWith('@')),
	)
	return [...fields].sort()
}

/**
 * A sample of a register and schema's records; empty when either is unset or
 * the records cannot be read. Cached per page; a failed read is not cached.
 *
 * @param {string} register The register.
 * @param {string} schema The schema.
 * @return {Promise<Array<object>>} The sampled records.
 */
function sampleRecords(register, schema) {
	if (!register || !schema) {
		return Promise.resolve([])
	}
	const key = `${register}/${schema}`
	if (!cache.has(key)) {
		const url = generateUrl(
			'/apps/openregister/api/objects/{register}/{schema}',
			{ register, schema },
		)
		cache.set(
			key,
			axios
				.get(url, { params: { _limit: SAMPLE } })
				.then((response) => {
					const results = response?.data?.results
					// An empty sample is asked again next time: the schema may have
					// items by then, and a form must not stay on plain text boxes (#3736).
					if (!Array.isArray(results) || results.length === 0) {
						cache.delete(key)
						return []
					}
					return results
				})
				.catch(() => {
					cache.delete(key)
					return []
				}),
		)
	}
	return cache.get(key)
}

/**
 * The date fields of a register and schema, from a sample of its records;
 * empty when either is unset or the records cannot be read. Cached per page.
 *
 * @param {string} register The register.
 * @param {string} schema The schema.
 * @return {Promise<string[]>} The date field names.
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
 */
export function fetchDateFields(register, schema) {
	return sampleRecords(register, schema).then(dateFieldsOf)
}

/**
 * Every field of a register and schema, from the same sample as
 * {@link fetchDateFields}, for a form that names a property of its records.
 *
 * @param {string} register The register.
 * @param {string} schema The schema.
 * @return {Promise<string[]>} The field names.
 */
export function fetchFieldNames(register, schema) {
	return sampleRecords(register, schema).then(fieldsOf)
}
