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
 * The writer of one audit row, or null when the row names no run.
 *
 * @param {object} row An audit row.
 * @return {{uuid: string, step: number|null, node: string, created: string}|null} The writer.
 */
function writerOf(row) {
	const uuid = textOf(row?.flowRun)
	if (uuid === '') {
		return null
	}
	return {
		uuid,
		step: Number.isInteger(row.flowStep) ? row.flowStep : null,
		node: textOf(row.flowNode),
		created: textOf(row.created),
	}
}

/**
 * Newest first, ties kept in place.
 *
 * @param {{created: string}} a A writer.
 * @param {{created: string}} b Another writer.
 * @return {number} The comparison.
 */
function newestFirst(a, b) {
	if (a.created === b.created) {
		return 0
	}
	return a.created < b.created ? 1 : -1
}

/**
 * Keeps the writer of a row: the first step of a run, the latest time.
 *
 * @param {Map<string, object>} writers The writers so far, by run.
 * @param {object} row An audit row.
 * @return {void}
 */
function remember(writers, row) {
	const writer = writerOf(row)
	if (writer === null) {
		return
	}
	const known = writers.get(writer.uuid)
	if (!known) {
		writers.set(writer.uuid, writer)
	} else if (writer.created > known.created) {
		known.created = writer.created
	}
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
		remember(writers, row)
	}
	return [...writers.values()].sort(newestFirst)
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
 * The run row OpenRegister still holds, or an empty row for a pruned run.
 *
 * @param {string} uuid The run uuid.
 * @return {Promise<object>} The run row.
 */
async function readRun(uuid) {
	try {
		const { data } = await axios.get(
			generateUrl(
				`/apps/openregister/api/flow-runs/${encodeURIComponent(uuid)}`,
			),
		)
		return data && typeof data === 'object' ? data : {}
	} catch {
		return {}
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
	const run = await readRun(writer.uuid)
	return {
		created: writer.created,
		...run,
		uuid: writer.uuid,
		writtenBy: { node: writer.node, step: writer.step },
	}
}

/**
 * The runs that have the case as their subject, each once, running first.
 *
 * @param {string} caseId The case uuid.
 * @return {Promise<object[]>} The run rows.
 */
async function readSubjectRuns(caseId) {
	const answers = await Promise.all(
		RUN_READS.map((url) =>
			axios.get(generateUrl(url), {
				params: { subject: caseId, limit: RUN_LIMIT },
			}),
		),
	)
	const seen = new Set()
	return answers
		.flatMap(({ data }) => (Array.isArray(data?.results) ? data.results : []))
		.filter((run) => run?.uuid && !seen.has(run.uuid) && seen.add(run.uuid))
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
	const [subjectRuns, rows] = await Promise.all([
		readSubjectRuns(caseId),
		readAuditRows(caseId),
	])
	const subjects = new Set(subjectRuns.map((run) => run.uuid))
	const writers = writingRunsOf(rows)
		.filter((writer) => !subjects.has(writer.uuid))
		.slice(0, WRITER_LIMIT)
	return [...subjectRuns, ...(await Promise.all(writers.map(writingRun)))]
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
