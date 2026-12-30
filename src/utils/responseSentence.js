/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The text a failed request's body carries (`message`, else `error`), or the
 * caller's fallback. Unlike serverSentence it shows any non-empty text,
 * slugs included.
 *
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/document-assessment/spec.md
 */

/**
 * The text a failed request carries, or the fallback.
 *
 * @param {object} failure The axios error.
 * @param {string} fallback What to say when the server said nothing.
 * @return {string} The text.
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/document-assessment/spec.md
 */
export function responseSentence(failure, fallback) {
	const data = failure?.response?.data
	return String(data?.message || data?.error || fallback)
}
