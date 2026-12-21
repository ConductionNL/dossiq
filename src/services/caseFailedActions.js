/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the app tried to do on its own on one case and could not: the case's
 * failed flow runs (OpenRegister's `failed` and `dead_letter`), each with the
 * reason its log gives, and the case's unmet Awb 4:3a acknowledgement duty.
 * Read from OpenRegister; dossiq keeps no copy.
 *
 * @spec openspec/specs/automatic-actions/spec.md
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import logger from '../logger.js'
import { readCaseFlowRuns } from './caseFlowRuns.js'

/** The run statuses that mean an automatic action did not happen. */
export const FAILED_STATUSES = ['failed', 'dead_letter']

/**
 * The reason a run failed, read from its log: the last failed step's error or
 * reason, else the run's own error, else the empty string.
 *
 * @param {object} run A whole run (GET /api/flow-runs/{uuid}).
 * @return {string} The reason in the engine's words.
 * @spec openspec/specs/automatic-actions/spec.md
 */
export function failureReason(run) {
	const log = Array.isArray(run?.log) ? run.log : []
	for (let index = log.length - 1; index >= 0; index--) {
		const reason = failedStepReason(log[index])
		if (reason !== '') {
			return reason
		}
	}
	return typeof run?.error === 'string' ? run.error.trim() : ''
}

/**
 * The reason a failed log entry gives, or the empty string.
 *
 * @param {object} entry A log entry.
 * @return {string} The trimmed reason.
 */
function failedStepReason(entry) {
	return entry?.status === 'failed'
		? trimmedText(
				[entry.error, entry.reason, entry.message].find(
					(value) => value !== null && value !== undefined,
				),
			)
		: ''
}

/**
 * The text trimmed, or the empty string for anything that is not text.
 *
 * @param {unknown} value The value.
 * @return {string} The trimmed text.
 */
function trimmedText(value) {
	return typeof value === 'string' ? value.trim() : ''
}

/**
 * The case's failed runs, newest first, each with its reason.
 *
 * A reason that cannot be read leaves the line without one rather than
 * dropping the line: that the action failed is the point.
 *
 * @param {string} caseId The case uuid.
 * @return {Promise<object[]>} Rows `{ uuid, flowName, status, created, reason }`.
 * @spec openspec/specs/automatic-actions/spec.md
 */
export async function readFailedActions(caseId) {
	const runs = (await readCaseFlowRuns(caseId)).filter((run) =>
		FAILED_STATUSES.includes(run.status),
	)
	runs.sort((a, b) =>
		String(b.updated || b.created || '').localeCompare(
			String(a.updated || a.created || ''),
		),
	)
	return Promise.all(
		runs.map(async (run) => {
			let reason = ''
			try {
				const { data } = await axios.get(
					generateUrl(
						`/apps/openregister/api/flow-runs/${encodeURIComponent(run.uuid)}`,
					),
				)
				reason = failureReason(data)
			} catch (error) {
				logger.warn('could not read why flow run ' + run.uuid + ' failed', {
					error,
				})
			}
			return {
				uuid: run.uuid,
				flowName: run.flowName || run.flowId || '',
				status: run.status,
				created: run.updated || run.created || '',
				reason,
			}
		}),
	)
}

/**
 * Queue a fresh run of a failed one; the failed run stays as it was.
 *
 * @param {string} runUuid The failed run.
 * @return {Promise<object>} The new run.
 * @spec openspec/specs/automatic-actions/spec.md
 */
export async function retryFailedAction(runUuid) {
	const { data } = await axios.post(
		generateUrl(
			`/apps/openregister/api/flow-runs/${encodeURIComponent(runUuid)}/retry`,
		),
	)
	return data
}

/**
 * The case's acknowledgement duty when it is unmet, else null.
 *
 * @param {string} caseId The case uuid.
 * @return {Promise<object|null>} `{ status, lastError, attempts }` or null.
 * @spec openspec/specs/automatic-actions/spec.md
 */
export async function readUnmetAcknowledgement(caseId) {
	const { data } = await axios.get(
		generateUrl(
			`/apps/openregister/api/objects/dossiq/case/${encodeURIComponent(caseId)}`,
		),
	)
	const duty = data?.acknowledgementDuty
	return duty && duty.status === 'unmet' ? duty : null
}
