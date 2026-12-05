/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { inFirstViewport } from '../utils/firstViewport.js'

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
 * Sources whose first-screen list's own rows read answers the question
 * (REQ-TMPL-022d), by key: `{ settle, seen }`. Removed once settled.
 *
 * @type {Map<string, {settle: function((boolean|null)): void, seen: boolean}>}
 */
const awaitingReads = new Map()

/**
 * How long a source waits for its list's rows read to start before the page
 * asks the question itself (a list that did not mount at once or does not
 * read on mount). The question then leaves as it did before.
 */
export const LIST_READ_FALLBACK_MS = 1000

/**
 * An OpenRegister list read: `/apps/openregister/api[/v1]/objects/{register}/{schema}`.
 */
const LIST_READ_PATH = /\/apps\/openregister\/api\/(?:v1\/)?objects\/([^/?#]+)\/([^/?#]+)\/?(?:[?#]|$)/

/** Segments after `objects/{register}/` that are actions, not schemas. */
const NOT_A_SCHEMA = ['reads', 'counts', 'aggregations', 'batch']

/**
 * The widget types that read one register and schema and can hide when it
 * is not here: a list, and a number (the app tiles of Mijn werkdag v4).
 */
const HIDEABLE_TYPES = ['object-list', 'stat']

/**
 * The key a placement's source is remembered under.
 *
 * @param {object} content The object-list widget's content.
 * @return {string} `register/schema`, or '' when either is missing.
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
 */
export function sourceKey(content) {
	// An object-list names its source at the top of its content; a stat
	// widget names it under `source`.
	const from =
		content && !content.register && content.source ? content.source : content
	const register = from && from.register
	const schema = from && from.schema
	if (!register || !schema) {
		return ''
	}
	return `${register}/${schema}`
}

/**
 * Whether a placement asks to be hidden when its source is not here.
 *
 * @param {object} placement A widget placement.
 * @return {boolean} True for an object-list or a stat with `hideWhenUnavailable`.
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
 * @spec openspec/changes/absent-registers-answered-in-page/tasks.md#task-2
 */
export function probeFirstLoadSources(firstLoad) {
	const placements = firstLoad && firstLoad.active && firstLoad.active.placements
	if (!Array.isArray(placements)) {
		return 0
	}
	const hideable = placements.filter(hidesWhenUnavailable)
	const keys = new Set(hideable.map((placement) => sourceKey(placement.content)))
	const answeredByRead = new Set(hideable.filter(readsOnFirstScreen).map((placement) => sourceKey(placement.content)))
	const asked = [...keys].filter((key) => !takeCarriedAnswer(firstLoad.sourceAnswers, key))
	let sent = 0
	for (const key of asked) {
		const [register, schema] = key.split('/')
		if (answeredByRead.has(key) && !probes.has(key)) {
			awaitListRead(key, register, schema)
			continue
		}
		isSourceAvailable(register, schema, true)
		sent++
	}
	return sent
}

/**
 * Whether a placement is an object list that reads its rows as soon as the
 * page mounts it: on the first screen (mounted at once, REQ-WDG-047) and
 * without a context token in its content (such a list waits for the token
 * before it reads).
 *
 * @param {object} placement A hideable placement.
 * @return {boolean}
 * @spec openspec/changes/list-read-answers-the-source-question/tasks.md#task-1
 */
export function readsOnFirstScreen(placement) {
	return placement.widgetId === 'object-list'
		&& inFirstViewport(placement)
		&& !JSON.stringify(placement.content).includes('@')
}

/**
 * Let the list's own rows read answer the source question: OpenRegister
 * answers it through the same index() action as the question, for the same
 * reader, so a 404 there means the same "not here" (REQ-TMPL-022d). When
 * no such read has started after {@link LIST_READ_FALLBACK_MS}, the question
 * is asked as before.
 *
 * @param {string} key The source key.
 * @param {string} register The register slug.
 * @param {string} schema The schema slug.
 * @spec openspec/changes/list-read-answers-the-source-question/tasks.md#task-1
 */
function awaitListRead(key, register, schema) {
	let settle
	probes.set(key, new Promise((resolve) => {
		settle = resolve
	}))
	const entry = { settle, seen: false }
	awaitingReads.set(key, entry)
	setTimeout(() => {
		if (awaitingReads.get(key) === entry && !entry.seen) {
			awaitingReads.delete(key)
			probe(register, schema, true).then(settle)
		}
	}, LIST_READ_FALLBACK_MS)
}

/**
 * The source key of an OpenRegister list read, or ''.
 *
 * @param {object} config An axios request config.
 * @return {string} `register/schema`, or ''.
 * @spec openspec/changes/list-read-answers-the-source-question/tasks.md#task-1
 */
export function listReadKey(config) {
	if (!config || (config.method || 'get').toLowerCase() !== 'get' || typeof config.url !== 'string') {
		return ''
	}
	const match = LIST_READ_PATH.exec(config.url)
	if (!match || NOT_A_SCHEMA.includes(match[2])) {
		return ''
	}
	return `${decodeURIComponent(match[1])}/${decodeURIComponent(match[2])}`
}

/**
 * Settle a source that waits for its list's read: true for an answer, false
 * for a 404, null for any other failure (the list then renders and shows its
 * own error line, as after an unclear question).
 *
 * @param {string} key The source key.
 * @param {boolean|null} answer The answer.
 */
function settleRead(key, answer) {
	const entry = awaitingReads.get(key)
	if (entry) {
		awaitingReads.delete(key)
		entry.settle(answer)
	}
}

/**
 * Watch the app's OpenRegister list reads so a first-screen list's own read
 * answers its source question (REQ-TMPL-022d). Idempotent per client.
 *
 * @param {object} [client] The axios client; the app's `@nextcloud/axios` by default.
 * @return {boolean} True when the watch is installed.
 * @spec openspec/changes/list-read-answers-the-source-question/tasks.md#task-1
 */
export function observeListReads(client = axios) {
	if (!client || !client.interceptors || client.__lpListReadsObserved === true) {
		return false
	}
	client.interceptors.request.use((config) => {
		const entry = awaitingReads.get(listReadKey(config))
		if (entry) {
			entry.seen = true
		}
		return config
	})
	client.interceptors.response.use((response) => {
		settleRead(listReadKey(response && response.config), true)
		return response
	}, (error) => {
		const status = error && error.response && error.response.status
		settleRead(listReadKey(error && error.config), status === 404 ? false : null)
		return Promise.reject(error)
	})
	Object.defineProperty(client, '__lpListReadsObserved', { value: true, enumerable: false })
	return true
}

/**
 * Remember a source the page answered as not here (REQ-TMPL-022c), so the
 * view gets `false` without a question.
 *
 * @param {object|undefined} answers The page's `sourceAnswers`.
 * @param {string} key The source key.
 * @return {boolean} True when the page answered it.
 * @spec openspec/changes/absent-registers-answered-in-page/tasks.md#task-2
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
	awaitingReads.clear()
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
