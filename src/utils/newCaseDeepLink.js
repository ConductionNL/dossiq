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
 * @spec openspec/changes/new-case-deep-link/specs/friendly-case-create-form/spec.md#requirement-req-fcf-004-a-link-opens-the-new-case-dialog
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** The page whose create dialog the link opens. */
const CASES_PATH = '/cases'

/**
 * Whether a route is a `?new=` link on the cases list.
 *
 * @param {{path: string, query?: object}} to The route being entered.
 *
 * @return {boolean} True for `/cases` with a `new` parameter.
 * @spec openspec/changes/new-case-deep-link/specs/friendly-case-create-form/spec.md#requirement-req-fcf-004-a-link-opens-the-new-case-dialog
 */
function isNewCaseLink(to) {
	return Boolean(to) && to.path === CASES_PATH && to.query?.new !== undefined
}

/**
 * The location a `?new=1` link on the cases list should be sent to.
 *
 * @param {{path: string, query: object, hash?: string}} to The route being entered.
 * @param {boolean} canCreate Whether the reader may create cases.
 *
 * @return {object|null} The replacement location, or null to leave the route alone.
 * @spec openspec/changes/new-case-deep-link/specs/friendly-case-create-form/spec.md#requirement-req-fcf-004-a-link-opens-the-new-case-dialog
 */
export function newCaseRedirect(to, canCreate) {
	if (!isNewCaseLink(to)) {
		return null
	}
	const { new: flag, ...rest } = to.query
	if (flag === '1' && canCreate === true) {
		rest.action = 'create'
	}
	return { path: to.path, query: rest, hash: to.hash || '', replace: true }
}

/**
 * The first 10 characters (YYYY-MM-DD) of a date value, or '' when it has none.
 *
 * @param {string|null|undefined} value A date or datetime.
 *
 * @return {string} The day.
 */
function dayOf(value) {
	return value ? String(value).slice(0, 10) : ''
}

/**
 * Whether a case type version is valid on a day.
 *
 * @param {object} caseType A case type record.
 * @param {string} today The day as YYYY-MM-DD.
 *
 * @return {boolean} True when `validFrom` and `validUntil` allow that day.
 */
function isValidOn(caseType, today) {
	const from = dayOf(caseType.validFrom)
	const until = dayOf(caseType.validUntil)
	return (from === '' || from <= today) && (until === '' || until >= today)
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
 * @spec openspec/changes/new-case-deep-link/specs/friendly-case-create-form/spec.md#requirement-req-fcf-005-a-link-presets-the-case-type
 */
export function isOfferedCaseType(caseType, today) {
	if (!caseType || caseType.isDraft !== false || caseType.supersededBy) {
		return false
	}
	return isValidOn(caseType, today)
}

/**
 * The case type records with an identifier, or none when the read fails.
 *
 * @param {string} identifier The case type identifier.
 * @param {(identifier: string) => Promise<Array<object>>} findCaseTypes Reads the records.
 *
 * @return {Promise<Array<object>>} The records.
 */
async function readCaseTypes(identifier, findCaseTypes) {
	try {
		const records = await findCaseTypes(identifier)
		return Array.isArray(records) ? records : []
	} catch {
		return []
	}
}

/**
 * The uuid of a case type record.
 *
 * @param {object} record A case type record.
 *
 * @return {string|null} Its `id`, else the `@self` id.
 */
function idOf(record) {
	return record.id || record['@self']?.id || null
}

/**
 * The uuid of the case type version a link's identifier names.
 *
 * @param {string} identifier The case type identifier from the address.
 * @param {{findCaseTypes: (identifier: string) => Promise<Array<object>>, today: string}} lookup How to read the records, and the day as YYYY-MM-DD.
 *
 * @return {Promise<string|null>} The uuid, or null when no offered version is found or the read fails.
 * @spec openspec/changes/new-case-deep-link/specs/friendly-case-create-form/spec.md#requirement-req-fcf-005-a-link-presets-the-case-type
 */
export async function caseTypeIdFor(identifier, lookup) {
	if (typeof identifier !== 'string' || identifier === '') {
		return null
	}
	const records = await readCaseTypes(identifier, lookup.findCaseTypes)
	const offered = records.find((record) => record && record.identifier === identifier && isOfferedCaseType(record, lookup.today))
	return offered ? idOf(offered) : null
}

/**
 * The redirect for a link, with the case type uuid added when the link names one.
 *
 * @param {{path: string, query: object, hash?: string}} to The route being entered.
 * @param {{canCreate: boolean, findCaseTypes: (identifier: string) => Promise<Array<object>>, today: string}} options Whether the reader may create, how to read case types, and the day.
 *
 * @return {Promise<object|null>} The replacement location, or null to leave the route alone.
 * @spec openspec/changes/new-case-deep-link/specs/friendly-case-create-form/spec.md#requirement-req-fcf-005-a-link-presets-the-case-type
 */
export async function newCaseRedirectWithCaseType(to, options) {
	const location = newCaseRedirect(to, options.canCreate)
	if (!location || location.query.action !== 'create') {
		return location
	}
	const id = await caseTypeIdFor(location.query.caseTypeIdentifier, options)
	if (id) {
		location.query.caseType = id
	}
	return location
}

/**
 * Today's date in the browser's time zone.
 *
 * @return {string} YYYY-MM-DD.
 */
function localToday() {
	const now = new Date()
	return [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-')
}

/**
 * Install the redirect on a router.
 *
 * @param {object} router The vue-router instance.
 * @param {{mayCreate: () => boolean, findCaseTypes: (identifier: string) => Promise<Array<object>>}} options Reads whether the reader may create cases, and the case type records with an identifier.
 *
 * @return {void}
 * @spec openspec/changes/new-case-deep-link/specs/friendly-case-create-form/spec.md#requirement-req-fcf-004-a-link-opens-the-new-case-dialog
 */
export function installNewCaseDeepLink(router, options) {
	router.beforeEach(async (to) => {
		const lookup = { canCreate: options.mayCreate(), findCaseTypes: options.findCaseTypes, today: localToday() }
		return (await newCaseRedirectWithCaseType(to, lookup)) ?? true
	})
}

/**
 * Read the case type records with an identifier from OpenRegister.
 *
 * @param {string} identifier The case type identifier.
 *
 * @return {Promise<Array<object>>} The records the reader may see.
 * @spec openspec/changes/new-case-deep-link/specs/friendly-case-create-form/spec.md#requirement-req-fcf-005-a-link-presets-the-case-type
 */
export async function findCaseTypesByIdentifier(identifier) {
	const response = await axios.get(
		generateUrl('/apps/openregister/api/objects/dossiq/caseType'),
		{ params: { identifier, isDraft: false, _limit: 20 } },
	)
	return response.data?.results || []
}
