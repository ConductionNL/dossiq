// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * The quick status change on the Cases list (REQ-CM-05): the statuses one
 * case can move to from its row, and the move itself.
 *
 * A status is the output of a transition, not a field, so the row never
 * PATCHes `status`. It asks the engine what is on offer
 * (`/available-transitions`, the question the board and the case page ask)
 * and posts the transition that ends on the chosen status, so guards,
 * the status record, the audit trail and the transition's automatic actions
 * all run exactly as they do on the case page.
 *
 * @spec openspec/specs/case-management/spec.md#req-cm-05-quick-status-change-from-list
 */

import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	buildTransitionPayload,
	refusalMessage,
	transitionBlockReason,
	transitionIsBlocked,
} from './caseLifecycleHelpers.js'

/**
 * The case id of a list row.
 *
 * @param {object|null} row The row.
 * @return {string} The id, or the empty string.
 * @spec openspec/specs/case-management/spec.md
 */
export function quickStatusCaseId(row) {
	return String(row?.id ?? row?.['@self']?.id ?? row?.uuid ?? '')
}

/**
 * One choice per status the engine offers, in the engine's order.
 *
 * Each destination is answered once, from the first transition that ends on
 * it (the one that is posted). A transition a guard holds stays on the list as
 * not allowed with the guard's sentence (CM-05c), so the row says what holds
 * the case instead of leaving the status out. A move that closes the case
 * carries the result types to pick from (CM-05d).
 *
 * @param {Array<object>} offered The `/available-transitions` answer's `transitions`.
 * @param {string} currentStatusId The case's current statusType id.
 * @return {Array<{transitionId: string, statusId: string, name: string, allowed: boolean, reason: string, closesCase: boolean, resultTypes: Array<{id: string, name: string}>}>} The choices.
 * @spec openspec/specs/case-management/spec.md#req-cm-05-quick-status-change-from-list
 */
export function quickStatusChoices(offered, currentStatusId = '') {
	const current = String(currentStatusId ?? '')
	const choices = []
	const seen = new Set()
	for (const transition of Array.isArray(offered) ? offered : []) {
		const statusId = String(transition?.toStatus ?? '')
		if (isSkippedStatus(statusId, { current, seen })) {
			continue
		}
		seen.add(statusId)
		choices.push(quickStatusChoice(transition, statusId))
	}
	return choices
}

/**
 * Whether a destination is left off the list: empty, the current status, or already offered.
 *
 * @param {string} statusId The destination status id.
 * @param {{current: string, seen: Set<string>}} list The current status id and the destinations already on the list.
 * @return {boolean} True when the destination is skipped.
 */
function isSkippedStatus(statusId, list) {
	const { current, seen } = list
	return statusId === '' || statusId === current || seen.has(statusId)
}

/**
 * The reason a blocked transition is shown with.
 *
 * @param {object} transition The transition.
 * @return {string} The guard's sentence, or the fallback.
 */
function blockedReason(transition) {
	return (
		transitionBlockReason(transition)
		|| t('dossiq', 'Something is holding this case here.')
	)
}

/**
 * One choice for a transition that ends on `statusId`.
 *
 * @param {object} transition The transition.
 * @param {string} statusId The destination status id.
 * @return {object} The choice (see quickStatusChoices).
 */
function quickStatusChoice(transition, statusId) {
	const allowed = !transitionIsBlocked(transition)
	return {
		transitionId: String(transition.id ?? ''),
		statusId,
		name: String(transition.toStatusName || transition.label || ''),
		allowed,
		reason: allowed ? '' : blockedReason(transition),
		closesCase: transition.closesCase === true,
		resultTypes: resultTypesOf(transition),
	}
}

/**
 * The result types a transition can end the case with.
 *
 * @param {object} transition The transition.
 * @return {Array<object>} The result types, none when it names none.
 */
function resultTypesOf(transition) {
	return Array.isArray(transition.resultTypes) ? transition.resultTypes : []
}

/**
 * Ask the engine which statuses one case can move to.
 *
 * @param {string} caseId The case id.
 * @param {string} currentStatusId The case's current statusType id.
 * @return {Promise<Array<object>>} The choices (see quickStatusChoices).
 * @spec openspec/specs/case-management/spec.md
 */
export async function loadQuickStatusChoices(caseId, currentStatusId) {
	const { data } = await axios.get(
		generateUrl(
			`/apps/dossiq/api/case/${encodeURIComponent(caseId)}/available-transitions`,
		),
	)
	return quickStatusChoices(data?.transitions, currentStatusId)
}

/**
 * Move a case to the chosen status through its transition.
 *
 * @param {string} caseId The case id.
 * @param {object} choice One entry of quickStatusChoices.
 * @param {string} [resultTypeId] The result a closing move closes with.
 * @return {Promise<object>} The engine's answer.
 * @throws {Error} With the engine's refusal in words, the failure as its cause.
 * @spec openspec/specs/case-management/spec.md
 */
export async function postQuickStatus(caseId, choice, resultTypeId = '') {
	try {
		const { data } = await axios.post(
			generateUrl(
				`/apps/dossiq/api/case/${encodeURIComponent(caseId)}/transition`,
			),
			buildTransitionPayload({
				transitionId: choice.transitionId,
				resultTypeId,
			}),
		)
		return data
	} catch (error) {
		throw new Error(
			refusalMessage(error?.response?.data ?? {}, (s) => t('dossiq', s)),
			{ cause: error },
		)
	}
}
