/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The flow runs of one case, read from OpenRegister's subject-scoped run
 * reads (still running first, then finished), and the address of
 * OpenRegister's page of one run, whose Steps and Context tabs hold the steps
 * it took and its variables. dossiq keeps no copy of a run.
 *
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** OpenRegister's subject-scoped run reads, still running first. */
const RUN_READS = ['/apps/openregister/api/flow-runs/active', '/apps/openregister/api/flow-runs/completed']

/** The most rows OpenRegister answers per read. */
const RUN_LIMIT = 50

/**
 * Every run on the case, each once, still running first.
 *
 * @param {string} caseId The case uuid.
 * @return {Promise<object[]>} The run rows.
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
 */
export async function readCaseFlowRuns(caseId) {
	const answers = await Promise.all(
		RUN_READS.map((url) => axios.get(generateUrl(url), { params: { subject: caseId, limit: RUN_LIMIT } })),
	)
	const seen = new Set()
	return answers
		.flatMap(({ data }) => (Array.isArray(data?.results) ? data.results : []))
		.filter((run) => run?.uuid && !seen.has(run.uuid) && seen.add(run.uuid))
}

/**
 * OpenRegister's page of one run: its steps, objects, tasks, context and log.
 *
 * @param {object} run A run row.
 * @return {string} The address of the run page.
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
 */
export function flowRunPageUrl(run) {
	return generateUrl(`/apps/openregister/flow-runs/${encodeURIComponent(String(run.uuid))}`)
}
