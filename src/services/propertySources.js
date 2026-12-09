/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which registers integriq can fill a value from (`bag`, `brp`, `kvk`), asked
 * once per page. The requester picker and the location dialog use integriq's
 * property-source routes for a register it lists, and dossiq's own lookup
 * otherwise. Without integriq, after an error or for an empty list the answer
 * is no registers, never an error: dossiq does not depend on integriq.
 *
 * @spec openspec/changes/registry-backed-fields-take-over-the-fixed-slots/tasks.md
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

let pending = null

/**
 * The provider ids out of integriq's answer: a list of `{id, label}` or of
 * plain ids, bare or under `results`.
 *
 * @param {Array|object|null} data The response body.
 * @return {string[]} The ids, lower case, without duplicates.
 * @spec openspec/changes/registry-backed-fields-take-over-the-fixed-slots/tasks.md
 */
export function providerIdsOf(data) {
	const rows = Array.isArray(data) ? data : (Array.isArray(data?.results) ? data.results : [])
	const ids = rows
		.map((row) => (typeof row === 'string' ? row : row?.id))
		.filter((id) => typeof id === 'string' && id.trim() !== '')
		.map((id) => id.trim().toLowerCase())
	return [...new Set(ids)]
}

/**
 * The registers integriq lists, asked once per page.
 *
 * @return {Promise<string[]>} The provider ids; empty without integriq.
 * @spec openspec/changes/registry-backed-fields-take-over-the-fixed-slots/tasks.md
 */
export function propertySources() {
	if (pending === null) {
		pending = axios.get(generateUrl('/apps/integriq/api/property-sources'))
			.then(({ data }) => providerIdsOf(data))
			.catch(() => [])
	}
	return pending
}

/**
 * Whether integriq lists a register.
 *
 * @param {string} provider The register, such as `brp`.
 * @return {Promise<boolean>} True when integriq can fill values from it.
 * @spec openspec/changes/registry-backed-fields-take-over-the-fixed-slots/tasks.md
 */
export async function hasPropertySource(provider) {
	return (await propertySources()).includes(String(provider ?? '').toLowerCase())
}

/**
 * Forget the answer, so the next call asks again. For tests.
 *
 * @return {void}
 */
export function forgetPropertySources() {
	pending = null
}
