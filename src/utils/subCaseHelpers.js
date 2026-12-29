// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
//
// Pure presentation helpers for the deelzaak (sub-case) UI surface.
//
// These functions hold the user-facing string + visibility logic for the
// case-list sub-case count badge (T10) and for what a refused delete says
// (REQ-CM-35). They are deliberately DOM-free and side-effect-free so the
// vitest suite (node environment) can pin the exact rendered copy without a
// browser. formatters.js consumes them.

import { translatePlural as n, translate as t } from '@nextcloud/l10n'

/**
 * Badge label for a sub-case count.
 *
 * Returns an empty string for counts <= 0 so the caller renders NO badge for
 * cases without sub-cases (spec REQ-DZS-005-B). For positive counts it
 * returns "1 sub-case" or "{count} sub-cases" through n(), rendered as
 * "1 deelzaak" or "N deelzaken" in Dutch.
 *
 * @param {number} count Number of sub-cases for the case.
 * @return {string} Badge label, or '' when no badge should be shown.
 * @spec openspec/changes/archive/2026-06-13-deelzaak-support/tasks.md#T10
 */
export function subCaseCountBadge(count) {
	const total = Number(count)
	if (!Number.isFinite(total) || total <= 0) {
		return ''
	}
	return n('dossiq', '{count} sub-case', '{count} sub-cases', total, {
		count: total,
	})
}

/**
 * Whether a sub-case count should render a badge at all.
 *
 * @param {number} count Number of sub-cases for the case.
 * @return {boolean} True when count > 0.
 * @spec openspec/changes/archive/2026-06-13-deelzaak-support/tasks.md#T10
 */
export function hasSubCaseBadge(count) {
	const n = Number(count)
	return Number.isFinite(n) && n > 0
}

/**
 * What a refused delete tells the person who asked for it.
 *
 * REQ-CM-35 refuses the delete of a held case with a sentence naming every
 * rule that holds it, and that sentence is the whole point: a generic "could
 * not be deleted" throws away the only thing the person needs to act on. It
 * is read from the server's refusal body, which OpenRegister nests under
 * `errors` when a guard stopped the write and puts at the top level when the
 * refusal came from a dossiq door.
 *
 * The generic line is the fallback for a failure that carried no sentence at
 * all (a network drop, a 500), never a replacement for one that did.
 *
 * @param {object} err The error the delete threw.
 * @return {string} The refusal sentence, or the generic fallback.
 * @spec openspec/specs/case-management/spec.md
 */
export function refusalMessage(err) {
	const sentence = refusalSentenceOf(err?.response?.data)
	return (
		sentence ?? t('dossiq', 'The case could not be deleted. Please try again.')
	)
}

/**
 * The server's own sentence in a refusal body, or null when it carried none.
 *
 * @param {object|undefined} body The response body.
 * @return {string|null} The sentence.
 * @spec openspec/specs/case-management/spec.md
 */
export function refusalSentenceOf(body) {
	const sentence = body?.errors?.message ?? body?.message ?? body?.detail
	return typeof sentence === 'string' && sentence.trim() !== '' ? sentence : null
}

/**
 * The status a new sub-case starts in: its case type's `initialStatus`.
 *
 * OpenRegister starts a created case in that status and refuses another
 * start state, so a sub-case type without one sends no status at all.
 *
 * @param {object|null} caseType The selected sub-case type.
 * @return {string|null} The status id, or null when the type declares none.
 * @spec openspec/specs/deelzaak-support/spec.md#requirement-sub-case-creation-from-parent-case
 */
export function subCaseInitialStatus(caseType) {
	const initial = caseType?.initialStatus
	const id = typeof initial === 'object' && initial !== null ? initial.id : initial
	return typeof id === 'string' && id !== '' ? id : null
}
