/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The sentence a server refusal carries, for a dialog to show in the server's
 * own words (dossiq #5392). Endpoints answer `{message}` or, older ones,
 * `{error: '<sentence>'}`; an `error` that is a slug (`remedy-no-decision`)
 * is not a sentence and is never shown.
 *
 * @spec openspec/specs/case-management/spec.md
 */

/**
 * The server's sentence, or the dialog's own fallback when it gave none.
 *
 * @param {object} failure An axios error, or a response body already unpacked.
 * @param {string} fallback What to say when the server said nothing usable.
 * @return {string} One sentence.
 *
 * @spec openspec/specs/case-management/spec.md
 */
export function serverSentence(failure, fallback) {
	// An Error's own message ("Network Error") is never the server's sentence.
	const body =
		failure?.response?.data ?? (failure instanceof Error ? {} : failure) ?? {}
	return (
		[body?.message, body?.error]
			.map(sentenceOf)
			.find((sentence) => sentence !== '') ?? fallback
	)
}

/**
 * A candidate as a sentence: trimmed text with a space in it, else ''.
 *
 * @param {unknown} candidate A message the server sent.
 * @return {string} The sentence, or ''.
 */
function sentenceOf(candidate) {
	const text = typeof candidate === 'string' ? candidate.trim() : ''
	return /\s/.test(text) ? text : ''
}

/**
 * Whether a Nextcloud app is known to be missing on this instance, as
 * Nextcloud tells the page through `OC.appswebroots`. Without that list (a
 * page outside Nextcloud, a test) nothing is known missing.
 *
 * @param {string} appId The app id.
 * @return {boolean} True only when the page lists its apps and this one is absent.
 */
export function appMissing(appId) {
	const roots = globalThis.OC?.appswebroots
	if (roots === undefined || roots === null) {
		return false
	}
	return Boolean(roots[appId]) === false
}
