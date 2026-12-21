/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * People in this Nextcloud, found through its sharee search.
 *
 * @spec openspec/specs/advice-management/spec.md
 */

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const SHARE_TYPE_USER = 0

/**
 * The users whose name or id matches what was typed.
 *
 * Fewer than two characters ask nothing and find nobody; a failed search
 * finds nobody too, so a picker shows an empty list rather than an error.
 *
 * @param {string} term What was typed.
 * @return {Promise<Array<{id: string, label: string}>>} The users.
 * @spec openspec/specs/advice-management/spec.md
 */
export async function searchUsers(term) {
	return searchSharees(term, { shareType: SHARE_TYPE_USER, key: 'users' })
}

/**
 * The query a sharee search sends.
 *
 * @param {string} search What was typed, trimmed.
 * @param {number} shareType The sharee type asked for.
 * @return {object} The request parameters.
 */
function shareeParams(search, shareType) {
	return {
		search,
		itemType: 'file',
		perPage: 20,
		shareType: [shareType],
		format: 'json',
	}
}

/**
 * The sharees of one type whose name or id matches what was typed.
 *
 * @param {string} term What was typed.
 * @param {{shareType: number, key: string}} kind The sharee type asked for and the key (`users` or `groups`) the answer lists them under.
 * @return {Promise<Array<{id: string, label: string}>>} The sharees; none for a short term or a failed search.
 */
async function searchSharees(term, kind) {
	const search = String(term ?? '').trim()
	if (search.length < 2) {
		return []
	}
	try {
		const { data } = await axios.get(
			generateOcsUrl('apps/files_sharing/api/v1/sharees'),
			{ params: shareeParams(search, kind.shareType) },
		)
		return shareesOf(data?.ocs?.data ?? {}, kind)
	} catch {
		return []
	}
}

/**
 * The sharees of one type in a sharee answer, exact matches first.
 *
 * @param {object} result The answer's `ocs.data`.
 * @param {{shareType: number, key: string}} kind The sharee type asked for and the key the answer lists them under.
 * @return {Array<{id: string, label: string}>} The sharees with a type and an id.
 */
function shareesOf(result, kind) {
	const { shareType, key } = kind
	return [...(result.exact?.[key] ?? []), ...(result[key] ?? [])]
		.filter(
			(entry) =>
				entry?.value?.shareType === shareType && entry.value.shareWith,
		)
		.map((entry) => ({
			id: String(entry.value.shareWith),
			label: String(entry.label || entry.value.shareWith),
		}))
}

const SHARE_TYPE_GROUP = 1

/**
 * The groups whose name or id matches what was typed.
 *
 * The same sharee search as `searchUsers`, asked for groups: a group the
 * reader may not share with is not offered, which is Nextcloud's own answer
 * to who may hand work to which team. Fewer than two characters and a failed
 * search both find nothing.
 *
 * @param {string} term What was typed.
 * @return {Promise<Array<{id: string, label: string}>>} The groups.
 * @spec openspec/changes/archive/2026-12-07-capability-rows-say-the-whole-capability/tasks.md
 */
export async function searchGroups(term) {
	return searchSharees(term, { shareType: SHARE_TYPE_GROUP, key: 'groups' })
}
