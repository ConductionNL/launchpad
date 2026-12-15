/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The refused embed page (templates/embed-refused.php, embedded-analytics
 * scenario 6.8): answers the SDK's init handshake with
 * `launchpad-embed:error` and the refusal's code and message, so the host's
 * `LaunchPadEmbed.render()` rejects with that code at once instead of
 * waiting for its timeout. It answers only its parent window, at the origin
 * that asked; the page holds nothing but the refusal.
 */

import { MESSAGES, post } from './embed-sdk/src/postMessage.js'

/**
 * Listen for the SDK's init and answer it with the refusal.
 *
 * @param {Window} win The page's window.
 * @return {() => void} Stops listening.
 */
export function answerRefusal(win = window) {
	const element = win.document.getElementById('launchpad-embed-refused')
	const refusal = {
		error: element?.dataset?.error || 'refused',
		message: element?.dataset?.message || 'The embed was refused.',
	}
	const onMessage = (event) => {
		if (
			win.parent === win
			|| event?.source !== win.parent
			|| event?.data?.type !== MESSAGES.init
			|| !event.origin
			|| event.origin === 'null'
		) {
			return
		}
		post(win.parent, event.origin, MESSAGES.error, {
			nonce: event.data.nonce,
			...refusal,
		})
	}
	win.addEventListener('message', onMessage)
	return () => win.removeEventListener('message', onMessage)
}

if (
	typeof window !== 'undefined'
	&& window.document?.getElementById('launchpad-embed-refused')
) {
	answerRefusal(window)
}
