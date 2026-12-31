// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * `/cases?new=1` opens the New case dialog.
 *
 * The library's index page opens its own create dialog for `?action=create` and
 * then removes that parameter from the address. This turns the shorter link the
 * Launchpad board uses (`?new=1`, the same spelling as Pipelinq's create links)
 * into that one, so no second create form exists and the address is clean once
 * the dialog is open. A person who may not create cases gets the list as it is.
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-004-a-link-opens-the-new-case-dialog
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** The page whose create dialog the link opens. */
const CASES_PATH = '/cases'

/**
 * The location a `?new=1` link on the cases list should be sent to.
 *
 * @param {{path: string, query: object, hash?: string}} to The route being entered.
 * @param {boolean} canCreate Whether the reader may create cases.
 *
 * @return {object|null} The replacement location, or null to leave the route alone.
 */
export function newCaseRedirect(to, canCreate) {
	const query = (to && to.query) || {}
	if (!to || to.path !== CASES_PATH || query.new === undefined) {
		return null
	}

	const rest = { ...query }
	delete rest.new
	if (query.new === '1' && canCreate === true) {
		rest.action = 'create'
	}

	return { path: to.path, query: rest, hash: to.hash || '', replace: true }
}

/**
 * Whether a case type version is offered for new cases on a day: published,
 * not replaced by a later version, and valid on that day. The same rule as the
 * case's `caseType` picker (`x-relation-filter` in the register).
 *
 * @param {object} caseType A case type record.
 * @param {string} today The day as YYYY-MM-DD.
 *
 * @return {boolean} Whether a new case may use it.
 */
export function isOfferedCaseType(caseType, today) {
	if (!caseType || caseType.isDraft !== false || caseType.supersededBy) {
		return false
	}
	const from = caseType.validFrom ? String(caseType.validFrom).slice(0, 10) : ''
	const until = caseType.validUntil ? String(caseType.validUntil).slice(0, 10) : ''
	return (from === '' || from <= today) && (until === '' || until >= today)
}

/**
 * The uuid of the case type version a link's identifier names.
 *
 * @param {string} identifier The case type identifier from the address.
 * @param {(identifier: string) => Promise<Array<object>>} findCaseTypes Reads the case type records with that identifier.
 * @param {string} today The day as YYYY-MM-DD.
 *
 * @return {Promise<string|null>} The uuid, or null when no offered version is found or the read fails.
 */
export async function caseTypeIdFor(identifier, findCaseTypes, today) {
	if (typeof identifier !== 'string' || identifier === '') {
		return null
	}
	let records
	try {
		records = await findCaseTypes(identifier)
	} catch {
		return null
	}
	const offered = (Array.isArray(records) ? records : [])
		.filter((record) => record && record.identifier === identifier && isOfferedCaseType(record, today))
	if (offered.length === 0) {
		return null
	}
	const record = offered[0]
	return record.id || record['@self']?.id || null
}

/**
 * The redirect for a link, with the case type uuid added when the link names one.
 *
 * @param {{path: string, query: object, hash?: string}} to The route being entered.
 * @param {boolean} canCreate Whether the reader may create cases.
 * @param {(identifier: string) => Promise<Array<object>>} findCaseTypes Reads the case type records with an identifier.
 * @param {string} today The day as YYYY-MM-DD.
 *
 * @return {Promise<object|null>} The replacement location, or null to leave the route alone.
 */
export async function newCaseRedirectWithCaseType(to, canCreate, findCaseTypes, today) {
	const location = newCaseRedirect(to, canCreate)
	if (!location || location.query.action !== 'create') {
		return location
	}
	const id = await caseTypeIdFor(location.query.caseTypeIdentifier, findCaseTypes, today)
	if (id) {
		location.query.caseType = id
	}
	return location
}

/**
 * Install the redirect on a router.
 *
 * @param {object} router The vue-router instance.
 * @param {() => boolean} mayCreate Reads whether the reader may create cases.
 * @param {(identifier: string) => Promise<Array<object>>} findCaseTypes Reads the case type records with an identifier.
 *
 * @return {void}
 */
export function installNewCaseDeepLink(router, mayCreate, findCaseTypes) {
	router.beforeEach(async (to) => {
		const now = new Date()
		const today = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-')
		return (await newCaseRedirectWithCaseType(to, mayCreate(), findCaseTypes, today)) ?? true
	})
}

/**
 * Read the case type records with an identifier from OpenRegister.
 *
 * @param {string} identifier The case type identifier.
 *
 * @return {Promise<Array<object>>} The records the reader may see.
 */
export async function findCaseTypesByIdentifier(identifier) {
	const response = await axios.get(
		generateUrl('/apps/openregister/api/objects/dossiq/caseType'),
		{ params: { identifier, isDraft: false, _limit: 20 } },
	)
	return response.data?.results || []
}
