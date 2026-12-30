/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The flow runs of one case: the runs on it as their subject (still running
 * first, then finished) and the runs that wrote it, named by the flowRun,
 * flowNode and flowStep of the case's audit rows (a sync run has no subject).
 * Also the address of
 * OpenRegister's page of one run, whose Steps and Context tabs hold the steps
 * it took and its variables. dossiq keeps no copy of a run.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** OpenRegister's subject-scoped run reads, still running first. */
const RUN_READS = [
	'/apps/openregister/api/flow-runs/active',
	'/apps/openregister/api/flow-runs/completed',
]

/** The most rows OpenRegister answers per read. */
const RUN_LIMIT = 50

/** The most runs read one by one when the audit rows name runs without a subject. */
const WRITER_LIMIT = 20

/**
 * A value when it is text, else the empty string.
 *
 * @param {unknown} value The value.
 * @return {string} The text.
 */
function textOf(value) {
	return typeof value === 'string' ? value.trim() : ''
}

/**
 * The runs the case's audit rows name, newest first, each with the step that
 * wrote the case (the first step kept, as OpenRegister's own list does).
 *
 * @param {object[]} rows The case's audit rows.
 * @return {{uuid: string, step: number|null, node: string, created: string}[]} The writers.
 * @spec openspec/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
 */
export function writingRunsOf(rows) {
	const writers = new Map()
	for (const row of Array.isArray(rows) ? rows : []) {
		const uuid = textOf(row?.flowRun)
		if (uuid === '') {
			continue
		}
		const created = textOf(row.created)
		const step = Number.isInteger(row.flowStep) ? row.flowStep : null
		const entry = writers.get(uuid) || {
			uuid,
			step,
			node: textOf(row.flowNode),
			created,
		}
		if (created > entry.created) {
			entry.created = created
		}
		writers.set(uuid, entry)
	}
	return [...writers.values()].sort((a, b) =>
		a.created === b.created ? 0 : a.created < b.created ? 1 : -1,
	)
}

/**
 * The case's audit rows, or none when they cannot be read.
 *
 * @param {string} caseId The case uuid.
 * @return {Promise<object[]>} The rows.
 */
async function readAuditRows(caseId) {
	try {
		const { data } = await axios.get(
			generateUrl(
				`/apps/openregister/api/objects/dossiq/case/${encodeURIComponent(caseId)}/audit-trails`,
			),
		)
		return Array.isArray(data) ? data : (data?.results ?? [])
	} catch {
		return []
	}
}

/**
 * One run the audit rows name, completed with its flow name and status when
 * OpenRegister still has the run; a pruned run is listed from the rows alone.
 *
 * @param {{uuid: string, step: number|null, node: string, created: string}} writer The writer.
 * @return {Promise<object>} The run row, with the writing step.
 */
async function writingRun(writer) {
	let run = {}
	try {
		const { data } = await axios.get(
			generateUrl(
				`/apps/openregister/api/flow-runs/${encodeURIComponent(writer.uuid)}`,
			),
		)
		run = data && typeof data === 'object' ? data : {}
	} catch {
		// A run OpenRegister no longer has is listed from the audit rows alone.
	}
	return {
		created: writer.created,
		...run,
		uuid: writer.uuid,
		writtenBy: { node: writer.node, step: writer.step },
	}
}

/**
 * Every run on the case or that wrote it, each once, still running first.
 * A run that is both the case's subject and a writer is listed once, as a
 * subject run.
 *
 * @param {string} caseId The case uuid.
 * @return {Promise<object[]>} The run rows.
 * @spec openspec/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
 */
export async function readCaseFlowRuns(caseId) {
	const [answers, rows] = await Promise.all([
		Promise.all(
			RUN_READS.map((url) =>
				axios.get(generateUrl(url), {
					params: { subject: caseId, limit: RUN_LIMIT },
				}),
			),
		),
		readAuditRows(caseId),
	])
	const seen = new Set()
	const subjectRuns = answers
		.flatMap(({ data }) => (Array.isArray(data?.results) ? data.results : []))
		.filter((run) => run?.uuid && !seen.has(run.uuid) && seen.add(run.uuid))
	const writers = writingRunsOf(rows)
		.filter((writer) => !seen.has(writer.uuid))
		.slice(0, WRITER_LIMIT)
	const written = await Promise.all(writers.map(writingRun))
	return [...subjectRuns, ...written]
}

/**
 * OpenRegister's page of one run: its steps, objects, tasks, context and log.
 *
 * @param {object} run A run row.
 * @return {string} The address of the run page.
 * @spec openspec/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
 */
export function flowRunPageUrl(run) {
	return generateUrl(
		`/apps/openregister/flow-runs/${encodeURIComponent(String(run.uuid))}`,
	)
}
