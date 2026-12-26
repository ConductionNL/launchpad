/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * Whether a register and schema exist on this instance, asked once per
 * page and remembered (admin-templates REQ-TMPL-022).
 *
 * A ready-made template lists objects of several apps. On an instance
 * without one of those apps, OpenRegister answers 404 ("Register not
 * found") and the list widget would show "Could not load these records"
 * to every employee. The page asks first, with the cheapest request there
 * is, and hides a list that asked to be hidden when its source is not
 * there. Any other failure (403, 500, no network) is NOT "not here": the
 * widget then renders and shows its own error line, because that is a
 * fault someone has to see.
 *
 * @type {Map<string, Promise<boolean|null>>}
 */
const probes = new Map()

/**
 * The widget types that read one register and schema and can hide when it
 * is not here: a list, and a number (the app tiles of Mijn werkdag v4), and
 * the chart, meter and table of board conduction/LpCommercial.
 */
const HIDEABLE_TYPES = ['object-list', 'stat', 'chart', 'gauge', 'object-table']

/**
 * The key a placement's source is remembered under.
 *
 * @param {object} content The object-list widget's content.
 * @return {string} `register/schema`, or '' when either is missing.
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
 */
export function sourceKey(content) {
	// An object-list names its source at the top of its content; a stat,
	// gauge or object-table names it under `source`, a chart under
	// `dataSource`, and a gauge that sums segments under its first segment.
	const from = sourceOf(content)
	const register = from && from.register
	const schema = from && from.schema
	if (!register || !schema) {
		return ''
	}
	return `${register}/${schema}`
}

/**
 * The part of a widget's content that names its register and schema.
 *
 * @param {object} content The widget's content.
 * @return {object|null} The object carrying `register` and `schema`.
 */
function sourceOf(content) {
	if (!content || content.register) {
		return content || null
	}
	if (content.source && typeof content.source === 'object') {
		return content.source
	}
	if (content.dataSource && typeof content.dataSource === 'object') {
		return content.dataSource
	}
	const first = Array.isArray(content.segments) ? content.segments[0] : null
	return first && first.source ? first.source : content
}

/**
 * Whether a placement asks to be hidden when its source is not here.
 *
 * @param {object} placement A widget placement.
 * @return {boolean} True for an object-list, stat, chart, gauge or object-table with `hideWhenUnavailable`.
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
 */
export function hidesWhenUnavailable(placement) {
	return (
		!!placement
		&& HIDEABLE_TYPES.includes(placement.widgetId)
		&& !!placement.content
		&& placement.content.hideWhenUnavailable === true
		&& sourceKey(placement.content) !== ''
	)
}

/**
 * Ask OpenRegister whether the source exists. One request per source per
 * page; later callers share the answer.
 *
 * @param {string} register The register slug.
 * @param {string} schema The schema slug.
 * @param {boolean} [alone] Send it as its own request now, not in the next
 *   shared read batch (at boot that batch waits for the app's first render).
 * @return {Promise<boolean|null>} true: there; false: OpenRegister says
 *   404; null: could not tell (any other failure).
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
 */
export function isSourceAvailable(register, schema, alone = false) {
	const key = `${register}/${schema}`
	if (!probes.has(key)) {
		probes.set(key, probe(register, schema, alone))
	}
	return probes.get(key)
}

/**
 * Ask, at boot, about every hideable source of the dashboard the page
 * carries (`dashboardFirstLoad.active.placements`), so the answer is in or
 * under way when the grid renders. The widgets still wait for it
 * (REQ-TMPL-022); they no longer wait for a question sent only after the
 * first render. Each question leaves at once, outside nextcloud-vue's read
 * batch (whose timer fires only after the boot's first render).
 * {@link isSourceAvailable} shares the answer with the view.
 *
 * A source the page already answered as not here (`sourceAnswers`, set
 * when its register does not exist on the instance) is not asked: the view
 * gets `false` at once.
 *
 * @param {object|null} firstLoad The page's `dashboardFirstLoad` initial state.
 * @return {number} How many sources were asked.
 * @spec openspec/changes/archive/2026-12-04-hideable-sources-asked-at-boot/specs/admin-templates/spec.md
 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-022c-the-page-answers-a-source-whose-register-does-not-exist
 */
export function probeFirstLoadSources(firstLoad) {
	const placements = firstLoad && firstLoad.active && firstLoad.active.placements
	if (!Array.isArray(placements)) {
		return 0
	}
	const keys = new Set(
		placements
			.filter(hidesWhenUnavailable)
			.map((placement) => sourceKey(placement.content)),
	)
	const asked = [...keys].filter(
		(key) => !takeCarriedAnswer(firstLoad.sourceAnswers, key),
	)
	for (const key of asked) {
		const [register, schema] = key.split('/')
		isSourceAvailable(register, schema, true)
	}
	return asked.length
}

/**
 * Remember a source the page answered as not here (REQ-TMPL-022c), so the
 * view gets `false` without a question.
 *
 * @param {object|undefined} answers The page's `sourceAnswers`.
 * @param {string} key The source key.
 * @return {boolean} True when the page answered it.
 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-022c-the-page-answers-a-source-whose-register-does-not-exist
 */
function takeCarriedAnswer(answers, key) {
	if (!answers || answers[key] !== false) {
		return false
	}
	if (!probes.has(key)) {
		probes.set(key, Promise.resolve(false))
	}
	return true
}

/**
 * Forget every answer (tests, and a page that re-reads after an install).
 *
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
 */
export function resetSourceAvailability() {
	probes.clear()
}

/**
 * The request options of one probe. `cnObjectReadBatch: false` sends it on
 * its own: nextcloud-vue's read batch flushes on a timer, which at boot fires
 * only after the first render, and a boot question leaves now.
 *
 * @param {boolean} alone Whether it leaves at once, outside the read batch.
 * @return {object} The axios options.
 * @spec openspec/changes/archive/2026-12-04-hideable-sources-asked-at-boot/specs/admin-templates/spec.md
 */
function probeOptions(alone) {
	const options = { params: { _limit: 1 } }
	if (alone) {
		options.cnObjectReadBatch = false
	}
	return options
}

/**
 * The request behind {@link isSourceAvailable}.
 *
 * @param {string} register The register slug.
 * @param {string} schema The schema slug.
 * @param {boolean} alone Whether it leaves at once, outside the read batch.
 * @return {Promise<boolean|null>} See {@link isSourceAvailable}.
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
 */
async function probe(register, schema, alone) {
	try {
		await axios.get(
			generateUrl('/apps/openregister/api/objects/{register}/{schema}', {
				register,
				schema,
			}),
			probeOptions(alone),
		)
		return true
	} catch (error) {
		const status = error && error.response && error.response.status
		if (status === 404) {
			return false
		}
		return null
	}
}
