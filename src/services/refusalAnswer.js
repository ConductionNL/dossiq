/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec exclude shared request plumbing, no behaviour of its own
 */

/**
 * The answer of a request, or the server's own refusal body when it refused,
 * or `unknown_error` when there was no answer at all.
 *
 * @param {Promise<{data: object}>} request The request in flight.
 * @return {Promise<{ok: boolean, reason?: string}>} What the server said.
 * @spec exclude shared request plumbing, no behaviour of its own
 */
export async function answerOf(request) {
	try {
		const { data } = await request
		return data
	} catch (err) {
		if (err?.response?.data) {
			return err.response.data
		}
		return { ok: false, reason: 'unknown_error' }
	}
}
