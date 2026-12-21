/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Where the public status page reads a case from, and how each answer is read.
 *
 * An access link (OpenRegister `GET /api/public/links/{anchor}`) is read first:
 * it is the scoped, expiring, attributed link the page is declared public for
 * (openregister public-pages-open-without-a-session 6.1). A case token minted
 * before that still resolves through `GET /api/public/case-tokens/{token}`, so a
 * citizen holding an older link keeps their page.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
 */

/** An access-link anchor: letters and digits only (OpenRegister's route requirement). */
const ANCHOR = /^[A-Za-z0-9]+$/

/**
 * The reads to try, in order.
 *
 * @param {string} token The token from the address.
 * @return {Array<{kind: string, url: string}>} The sources.
 */
export function statusSources(token) {
	const sources = []
	if (ANCHOR.test(token)) {
		sources.push({
			kind: 'link',
			url: `/apps/openregister/api/public/links/${token}`,
		})
	}
	sources.push({
		kind: 'case-token',
		url: `/apps/openregister/api/public/case-tokens/${encodeURIComponent(token)}`,
	})
	return sources
}

/**
 * An answer in the case-token shape the page reads: `object`, `label`, `timeline`.
 *
 * An access link answers `{link: {label}, subject, timeline}`.
 *
 * @param {string} kind `link` or `case-token`.
 * @param {object} body The JSON answer.
 * @return {object} The answer as the page reads it.
 */
export function statusAnswer(kind, body) {
	if (kind !== 'link') {
		return body || {}
	}
	return {
		object: body?.subject || {},
		label: body?.link?.label || '',
		timeline: body?.timeline,
	}
}
