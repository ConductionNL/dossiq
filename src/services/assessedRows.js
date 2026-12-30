/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The assessment rows of one case, read for the assessment and publish dialogs.
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The assessment rows of one case.
 *
 * @param {{register: string, schema: string, caseField?: string}} source Where the assessments live.
 * @param {string} caseId The case.
 * @return {Promise<Array<object>>} The rows.
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/document-assessment/spec.md#requirement-a-case-is-decided-from-its-assessments-in-one-dialog-req-das-003
 */
export async function readAssessedRows(source, caseId) {
	const { data } = await axios.get(
		generateUrl(
			`/apps/openregister/api/objects/${encodeURIComponent(source.register)}/${encodeURIComponent(source.schema)}`,
		),
		{ params: { [source.caseField || 'case']: caseId, _limit: 500 } },
	)
	return data?.results || []
}
