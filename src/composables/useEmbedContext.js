/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The iframe side of an embed (embedded-analytics tasks 14, 23): which
 * subject this page shows and with which token, the subject's data with the
 * token's scope and theme, and the conversation with the host page.
 *
 * The token comes from the page URL (`?token=`, the plain-iframe form) or
 * from the SDK's `init` message. A message is answered only when it comes
 * from the parent window at an origin the token lists, and everything is
 * posted to that origin only. The scope hides what the token does not allow
 * (`canRun`); the server refuses it regardless.
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-006--js-sdk-exposes-render-event-and-resize-apis
 */

import { computed, ref } from 'vue'
import { decodeClaims, MESSAGES, post } from '../embed-sdk/src/postMessage.js'

/**
 * The subject this page shows, from `/embed/{subjectType}/{subjectId}`.
 *
 * @param {string} pathname The page path.
 * @return {{subjectType: string, subjectId: string, base: string}}
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md
 */
export function subjectOf(pathname) {
	const match = /^(.*)\/embed\/(widget|dashboard)\/([^/]+)\/?$/.exec(
		String(pathname || ''),
	)
	if (!match) {
		return { subjectType: '', subjectId: '', base: '' }
	}
	return {
		subjectType: match[2],
		subjectId: decodeURIComponent(match[3]),
		base: match[1],
	}
}

/**
 * A query parameter of the page's address, '' without one.
 *
 * @param {Window} win The iframe's window.
 * @param {string} name The parameter.
 * @return {string}
 */
function queryParam(win, name) {
	return new URLSearchParams(win.location.search).get(name) || ''
}

/**
 * The load parameters of the page's `?viewport=`, {} without one.
 *
 * @param {Window} win The iframe's window.
 * @return {object}
 */
function viewportParams(win) {
	const viewport = queryParam(win, 'viewport')
	return viewport ? { viewport } : {}
}

/**
 * An origin as compared with the token's host origins: lower case.
 *
 * @param {unknown} origin The origin.
 * @return {string}
 */
function lowerOrigin(origin) {
	return String(origin || '').toLowerCase()
}

/**
 * The host origins a token's claims list, without trailing slashes, lower case.
 *
 * @param {object} claims The token's claims.
 * @return {Array<string>}
 */
function hostOriginsOf(claims) {
	return (Array.isArray(claims.hostOrigins) ? claims.hostOrigins : []).map(
		(origin) => String(origin).replace(/\/+$/, '').toLowerCase(),
	)
}

/**
 * The error a failed subject load shows: the server's own, else "unavailable".
 *
 * @param {unknown} failure The rejection.
 * @return {{error: string, message: string}}
 */
function loadFailure(failure) {
	return failure?.response?.data?.error
		? failure.response.data
		: {
				error: 'unavailable',
				message: 'The embed could not be loaded.',
			}
}

/**
 * Whether a message comes from the parent window of an embedded page and names its type.
 *
 * @param {MessageEvent} event The message.
 * @param {Window} win The iframe's window.
 * @return {boolean}
 */
function isFromParent(event, win) {
	return (
		event?.source === win.parent
		&& win.parent !== win
		&& typeof event?.data?.type === 'string'
	)
}

/**
 * Take the token from the SDK's `init` message when the URL carried none.
 *
 * @param {object} data The message data.
 * @param {{value: string}} token The token ref.
 * @return {void}
 */
function adoptInitToken(data, token) {
	if (
		data.type === MESSAGES.init
		&& !token.value
		&& typeof data.token === 'string'
	) {
		token.value = data.token
	}
}

/**
 * The answer to a resize request: the page's size, the asked size as fallback.
 *
 * @param {Window} win The iframe's window.
 * @param {object} data The message data.
 * @return {{nonce: unknown, width: number, height: number}}
 */
function resizeAnswer(win, data) {
	const root = win.document.documentElement
	return {
		nonce: data.nonce,
		width: Math.round(Number(data.width) || root.scrollWidth || 0),
		height: Math.round(root.scrollHeight || Number(data.height) || 0),
	}
}

/**
 * The embed context of this page.
 *
 * @param {object} options The environment.
 * @param {Window} options.win The iframe's window.
 * @param {(url: string, token: string, params: object) => Promise<object>} options.load Fetches the subject.
 * @return {object} The context.
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md
 */
export function useEmbedContext({ win, load }) {
	const subject = subjectOf(win.location.pathname)
	const token = ref(queryParam(win, 'token'))
	const loadParams = viewportParams(win)
	const parentOrigin = ref('')
	const payload = ref(null)
	const error = ref(null)
	const loading = ref(false)
	let loaded = null

	const claims = computed(() => decodeClaims(token.value))
	const hostOrigins = computed(() => hostOriginsOf(claims.value))
	const scope = computed(
		() =>
			payload.value?.scope || {
				mode: 'read',
				allowedActions: [],
				allowedFilters: [],
			},
	)
	const themeCss = computed(() => payload.value?.themeCss || '')
	const filters = computed(() => payload.value?.filters || {})
	const placements = computed(() =>
		Array.isArray(payload.value?.placements) ? payload.value.placements : [],
	)

	/**
	 * Whether the token lets the embed run an action (interact, export, drillDown).
	 *
	 * @param {string} action The action.
	 * @return {boolean}
	 */
	const canRun = (action) =>
		scope.value.mode === 'read-with-interactions'
		&& Array.isArray(scope.value.allowedActions)
		&& scope.value.allowedActions.includes(action)

	/**
	 * Load the subject once per token.
	 *
	 * @return {Promise<void>}
	 */
	const fetchSubject = () => {
		if (!token.value || !subject.subjectType) {
			error.value = { error: 'missing_token', message: 'No token provided.' }
			return Promise.resolve()
		}
		if (loaded) {
			return loaded
		}
		loading.value = true
		const url = `${subject.base}/embed/${encodeURIComponent(subject.subjectType)}/${encodeURIComponent(subject.subjectId)}/data`
		loaded = load(url, token.value, loadParams)
			.then((data) => {
				payload.value = data
				error.value = null
			})
			.catch((failure) => {
				error.value = loadFailure(failure)
			})
			.finally(() => {
				loading.value = false
			})
		return loaded
	}

	/**
	 * Relay an event to the host page, once it has introduced itself.
	 *
	 * @param {string} eventType filterApplied, drillDown, export, …
	 * @param {unknown} eventPayload The event's payload.
	 * @return {boolean} Whether it was posted.
	 */
	const relay = (eventType, eventPayload) => {
		if (!parentOrigin.value) {
			return false
		}
		post(win.parent, parentOrigin.value, MESSAGES.event, {
			event: eventType,
			payload: eventPayload,
		})
		return true
	}

	/**
	 * Answer the init handshake: ready once the subject loaded, else its error.
	 *
	 * @param {object} data The message data.
	 * @param {string} origin The host page's origin.
	 * @return {Promise<void>}
	 */
	const answerInit = async (data, origin) => {
		await fetchSubject()
		if (error.value) {
			post(win.parent, origin, MESSAGES.error, {
				nonce: data.nonce,
				...error.value,
			})
		} else {
			post(win.parent, origin, MESSAGES.ready, { nonce: data.nonce })
		}
	}

	/**
	 * Answer the SDK: the init handshake and resize requests.
	 *
	 * @param {MessageEvent} event The message.
	 * @return {Promise<void>}
	 */
	const onMessage = async (event) => {
		if (!isFromParent(event, win)) {
			return
		}
		const data = event.data
		adoptInitToken(data, token)
		const origin = lowerOrigin(event.origin)
		if (!hostOrigins.value.includes(origin)) {
			// Not one of the token's pages: no answer at all, so nothing leaks.
			return
		}
		parentOrigin.value = origin

		if (data.type === MESSAGES.init) {
			await answerInit(data, origin)
		} else if (data.type === MESSAGES.resize) {
			post(win.parent, origin, MESSAGES.resized, resizeAnswer(win, data))
		}
	}

	/**
	 * Start: listen for the host and load the subject when the URL has the token.
	 *
	 * @return {() => void} Stops listening.
	 */
	const start = () => {
		win.addEventListener('message', onMessage)
		if (token.value) {
			fetchSubject()
		}
		return () => win.removeEventListener('message', onMessage)
	}

	return {
		subject,
		token,
		claims,
		scope,
		themeCss,
		filters,
		placements,
		payload,
		error,
		loading,
		parentOrigin,
		canRun,
		relay,
		onMessage,
		fetchSubject,
		start,
	}
}
