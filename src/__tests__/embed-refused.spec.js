/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The refused embed page answers the SDK's init with launchpad-embed:error,
 * the refusal's code and message and the init's nonce, only to its parent at
 * the origin that asked (embedded-analytics scenario 6.8).
 *
 * @spec openspec/specs/embedded-analytics/spec.md#requirement-req-emb-006--js-sdk-exposes-render-event-and-resize-apis
 */

import { describe, expect, it, vi } from 'vitest'
import { answerRefusal } from '../embed-refused.js'
import { MESSAGES } from '../embed-sdk/src/postMessage.js'

/**
 * A page window with a parent and the refusal element.
 *
 * @param {object} [data] The element's data attributes.
 * @return {{win: object, parent: {postMessage: Function}, send: Function}}
 */
function page(
	data = {
		error: 'token_revoked',
		message: 'The provided token has been revoked',
	},
) {
	const listeners = []
	const parent = { postMessage: vi.fn() }
	const win = {
		parent,
		document: {
			getElementById: (id) =>
				id === 'launchpad-embed-refused' ? { dataset: data } : null,
		},
		addEventListener: (type, handler) => listeners.push(handler),
		removeEventListener: vi.fn(),
	}
	const send = (event) => listeners.forEach((handler) => handler(event))
	return { win, parent, send }
}

describe('embed-refused', () => {
	it('answers the init with the refusal, its nonce, to the origin that asked', () => {
		const { win, parent, send } = page()
		answerRefusal(win)
		send({
			source: parent,
			origin: 'https://www.zeist.nl',
			data: { type: MESSAGES.init, nonce: 'n1', token: 'x' },
		})
		expect(parent.postMessage).toHaveBeenCalledWith(
			{
				type: MESSAGES.error,
				nonce: 'n1',
				error: 'token_revoked',
				message: 'The provided token has been revoked',
			},
			'https://www.zeist.nl',
		)
	})

	it('ignores other windows, other messages and an opaque origin', () => {
		const { win, parent, send } = page()
		answerRefusal(win)
		send({
			source: {},
			origin: 'https://evil.example',
			data: { type: MESSAGES.init, nonce: 'n1' },
		})
		send({
			source: parent,
			origin: 'https://www.zeist.nl',
			data: { type: MESSAGES.resize, nonce: 'n2' },
		})
		send({
			source: parent,
			origin: 'null',
			data: { type: MESSAGES.init, nonce: 'n3' },
		})
		expect(parent.postMessage).not.toHaveBeenCalled()
	})

	it('falls back to a generic refusal without data attributes', () => {
		const { win, parent, send } = page({})
		answerRefusal(win)
		send({
			source: parent,
			origin: 'https://www.zeist.nl',
			data: { type: MESSAGES.init, nonce: 'n4' },
		})
		expect(parent.postMessage.mock.calls[0][0]).toMatchObject({
			error: 'refused',
			nonce: 'n4',
		})
	})
})
