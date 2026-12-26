/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The numbers beside the admin page's Integrations and Map layers tabs
 * (board DqSettingsGeneral): how many connections dossiq has in
 * integriq's registry and how many map layers are set up.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import { getRequestToken } from '@nextcloud/auth'
import { generateUrl } from '@nextcloud/router'

/** The OpenRegister lists each counted tab reads, with the filter it applies. */
const SOURCES = {
	integrations: {
		path: '/apps/openregister/api/objects/integriq/app_connection',
		params: { app: 'dossiq' },
	},
	'map-layers': {
		path: '/apps/openregister/api/objects/dossiq/wmsLayer',
		params: {},
	},
}

/**
 * Count one list: OpenRegister reports the total beside the first page.
 *
 * Sent with `fetch`, which puts the request on the wire at once. The page
 * asks for the counts before it mounts its sections; through the app's axios
 * client the GET only left once the first render was done (~200 ms later on
 * the reference stack, admin-settings-tabs 2.3), so the counts were the last
 * reads of every load.
 *
 * @param {{path: string, params: object}} source The list.
 * @return {Promise<number|null>} The total, or null when it could not be read.
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
 */
async function countOf(source) {
	try {
		const query = new URLSearchParams({
			...source.params,
			_limit: '1',
		}).toString()
		const response = await fetch(generateUrl(source.path) + '?' + query, {
			headers: {
				Accept: 'application/json',
				requesttoken: getRequestToken() ?? '',
			},
			credentials: 'same-origin',
		})
		// Read the body either way: an unread error body keeps the request open.
		const data = await response.json().catch(() => null)
		return response.ok ? totalOf(data) : null
	} catch {
		return null
	}
}

/**
 * The list total a response body carries.
 *
 * @param {object|null} data The response body.
 * @return {number|null} The total, or null when it is not a count.
 */
function totalOf(data) {
	const total = Number(data?.total)
	return Number.isInteger(total) && total >= 0 ? total : null
}

/**
 * The tab counts. A list that could not be read has no count, so its tab
 * shows no number rather than a wrong one.
 *
 * @return {Promise<Record<string, number>>} The counts by tab id.
 * @spec openspec/specs/admin-settings/spec.md
 */
export async function fetchAdminTabCounts() {
	const ids = Object.keys(SOURCES)
	const totals = await Promise.all(ids.map((id) => countOf(SOURCES[id])))
	const counts = {}
	ids.forEach((id, index) => {
		if (totals[index] !== null) {
			counts[id] = totals[index]
		}
	})
	return counts
}
