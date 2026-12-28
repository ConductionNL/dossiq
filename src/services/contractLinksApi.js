/**
 * The outside links of a case, read from the contracts that link it.
 *
 * The case stores no URL. The link lives on the contract, and integriq answers
 * it after a read check under OpenRegister's rights. An unlinked case, a case
 * the reader may not open and a missing integriq all read as no link.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/case-contract-link/specs/case-management/spec.md
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The links of one case that carry a web address.
 *
 * @param {string} caseId The case uuid.
 * @return {Promise<Array<{url: string, source: string}>>} One entry per contract with an `originUrl`; empty when there is none or integriq cannot answer.
 */
export async function readCaseLinks(caseId) {
	try {
		const response = await axios.get(
			generateUrl(
				`/apps/integriq/api/contracts/links/${encodeURIComponent(caseId)}`,
			),
		)
		const results = Array.isArray(response?.data?.results)
			? response.data.results
			: []
		return results
			.filter(
				(link) =>
					typeof link?.originUrl === 'string'
					&& /^https?:\/\//i.test(link.originUrl),
			)
			.map((link) => ({
				url: link.originUrl,
				source: link.source?.name || '',
			}))
	} catch {
		// 404 (not installed, not readable) and any failure read as no link: a missing link is not an error state of the case.
		return []
	}
}
