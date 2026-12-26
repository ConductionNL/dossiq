// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The documents of a case's review, as a reviewer opens and marks them.
 *
 * Generic (decision 182): names no procedure. The review keeps documents by
 * reference; this module gives them their titles, finds the ones a triage rule
 * decided, and marks one relevant or not (REQ-WRT-001/002). Marking goes
 * through dossiq's relevance route, which records a rule the reviewer
 * overturned; nothing here writes a review directly.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
 */
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** OpenRegister's object API for dossiq's register. */
const OBJECTS = '/apps/openregister/api/objects/dossiq'

/** How many documents one title read asks for. */
const TITLE_BATCH = 50

/** How many of a rule's documents are listed. */
export const RULE_DOCUMENT_LIMIT = 100

/**
 * The titles of documents, by reference, read in batches.
 *
 * A document that cannot be read keeps no title, and its reference stands in.
 *
 * @param {Array<string>} refs The documents.
 * @return {Promise<Record<string, string>>} Title per reference.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
 */
export async function documentTitles(refs) {
	const wanted = [...new Set((refs || []).map(String).filter((ref) => ref !== ''))]
	const titles = {}
	for (let start = 0; start < wanted.length; start += TITLE_BATCH) {
		const ids = wanted.slice(start, start + TITLE_BATCH)
		const { data } = await axios.get(
			generateUrl(`${OBJECTS}/informatieobject`),
			{
				params: { _ids: ids, _limit: ids.length, _fields: 'title' },
			},
		)
		for (const row of Array.isArray(data?.results) ? data.results : []) {
			addTitle(titles, row)
		}
	}
	return titles
}

/**
 * Record the title of one document row, when it has an id and a title.
 *
 * @param {Record<string, string>} titles The titles so far (mutated).
 * @param {object|null|undefined} row One document row.
 * @return {void}
 */
function addTitle(titles, row) {
	const id = rowId(row)
	const title = String(row?.title ?? '')
	if (id !== '' && title !== '') {
		titles[id] = title
	}
}

/**
 * The id of a document row, from `id` or `@self`.
 *
 * @param {object|null|undefined} row One document row.
 * @return {string} The id, or ''.
 */
function rowId(row) {
	return String(row?.id ?? row?.['@self']?.id ?? '')
}

/**
 * The documents a triage rule decided on a case, and still holds.
 *
 * A document a reviewer marked since is the reviewer's, not the rule's, so it
 * is not listed.
 *
 * @param {string} caseId   The case.
 * @param {string} ruleName The rule, by the name the review records.
 * @return {Promise<{refs: Array<string>, total: number}>} The documents (at most RULE_DOCUMENT_LIMIT) and how many there are.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
 */
export async function ruleDocuments(caseId, ruleName) {
	const { data } = await axios.get(generateUrl(`${OBJECTS}/documentReview`), {
		params: {
			case: caseId,
			rule: ruleName,
			relevanceSource: 'rule',
			_limit: RULE_DOCUMENT_LIMIT,
			_fields: 'documentRef',
		},
	})
	const rows = Array.isArray(data?.results) ? data.results : []
	return {
		refs: rows
			.map((row) => String(row?.documentRef ?? ''))
			.filter((ref) => ref !== ''),
		total: Number(data?.total ?? rows.length),
	}
}

/**
 * Mark a document relevant or not.
 *
 * @param {string} caseId      The case.
 * @param {string} documentRef The document.
 * @param {'in-scope'|'out-of-scope'} relevance The marking.
 * @return {Promise<object>} The saved review.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
 */
export async function markRelevance(caseId, documentRef, relevance) {
	const { data } = await axios.post(
		generateUrl(
			`/apps/dossiq/api/cases/${encodeURIComponent(caseId)}/review/documents/${encodeURIComponent(documentRef)}/relevance`,
		),
		{ relevance },
	)
	return data
}
