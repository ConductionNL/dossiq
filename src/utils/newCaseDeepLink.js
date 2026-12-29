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
 * Install the redirect on a router.
 *
 * @param {object} router The vue-router instance.
 * @param {() => boolean} mayCreate Reads whether the reader may create cases.
 *
 * @return {void}
 */
export function installNewCaseDeepLink(router, mayCreate) {
	router.beforeEach((to) => newCaseRedirect(to, mayCreate()) ?? true)
}
