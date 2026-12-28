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
 * The web address and source name of one contract link, or null when it has no web address.
 *
 * @param {object} link One entry of the links answer.
 * @return {{url: string, source: string}|null} The link to show.
 *
 * @spec openspec/changes/case-contract-link/specs/case-management/spec.md
 */
function toShownLink(link) {
	const url = link?.originUrl
	if (typeof url !== 'string' || !/^https?:\/\//i.test(url)) return null
	return { url, source: link.source?.name || '' }
}

/**
 * The links of one case that carry a web address.
 *
 * @param {string} caseId The case uuid.
 * @return {Promise<Array<{url: string, source: string}>>} One entry per contract with an `originUrl`; empty when there is none or integriq cannot answer.
 *
 * @spec openspec/changes/case-contract-link/specs/case-management/spec.md
 */
export async function readCaseLinks(caseId) {
	try {
		const response = await axios.get(
			generateUrl(
				`/apps/integriq/api/contracts/links/${encodeURIComponent(caseId)}`,
			),
		)
		const results = response?.data?.results
		return (Array.isArray(results) ? results : [])
			.map(toShownLink)
			.filter(Boolean)
	} catch {
		// Not installed, not readable or any failure reads as no link.
		return []
	}
}
