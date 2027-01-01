/*!
 * Finding a case by the key it has outside, such as its Jira key CON-1845.
 *
 * The case does not hold that key: integriq's synchronization contract does
 * (`originKey`). So the case list's search handler asks integriq which cases
 * the contracts holding the typed key link, kept to the cases the reader may
 * read, and narrows the list to those. A term that is not shaped like a key,
 * a key no contract holds, a failed read or an instance without integriq all
 * send the term as typed.
 *
 * Kept out of `registry.js` for the reason `caseUnread.js` gives; the
 * `kind: 'handler'` entry is declared there.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-is-found-by-its-outside-key
 */

import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

/** An issue key: a project key, a dash and a number (CON-1845). */
const OUTSIDE_KEY = /^[A-Z][A-Z0-9_]*-[1-9][0-9]*$/

/**
 * The typed term as an outside key, or '' when it is not shaped like one.
 *
 * @param {string} term The typed search.
 * @return {string} The key in upper case, or ''.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-is-found-by-its-outside-key
 */
export function outsideKeyOf(term) {
	const key = String(term ?? '')
		.trim()
		.replace(/^#/, '')
		.toUpperCase()
	return OUTSIDE_KEY.test(key) ? key : ''
}

/**
 * The case list's search handler: a typed outside key becomes a filter on
 * the cases its contracts link.
 *
 * @param {string} term    The typed search.
 * @param {object} [roots] The app web roots; defaults to `OC.appswebroots`.
 * @return {Promise<{search: string, filters: {_ids: string}, note: string}|null>} The reading, or null to send the term as typed.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-is-found-by-its-outside-key
 */
export async function caseOutsideKeySearch(term, roots) {
	const key = outsideKeyOf(term)
	if (key === '' || hasIntegriq(roots) === false) {
		return null
	}
	const uuids = await casesLinkedTo(key)
	if (uuids.length === 0) {
		return null
	}
	return {
		search: '',
		filters: { _ids: uuids.join(',') },
		note: t('dossiq', 'Cases linked to {key}', { key }),
	}
}

/**
 * The uuids of the cases the contracts holding an outside key link, kept to
 * the cases the reader may read; empty when the read fails.
 *
 * @param {string} key The outside key.
 * @return {Promise<Array<string>>} The case uuids.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-is-found-by-its-outside-key
 */
async function casesLinkedTo(key) {
	try {
		const { data } = await axios.get(
			generateUrl('/apps/integriq/api/contracts/by-key/{key}', { key }),
		)
		return Array.isArray(data?.results)
			? data.results.filter((id) => typeof id === 'string' && id !== '')
			: []
	} catch {
		return []
	}
}

/**
 * Whether integriq is installed: `OC.appswebroots` is keyed by installed app id.
 *
 * @param {object} [roots] The app web roots; defaults to `OC.appswebroots`.
 * @return {boolean} True when integriq is installed.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-is-found-by-its-outside-key
 */
function hasIntegriq(roots = globalThis.OC?.appswebroots ?? {}) {
	return Object.hasOwn(roots || {}, 'integriq')
}
