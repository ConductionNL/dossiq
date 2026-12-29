// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
//
// Which screen a case of this type is registered on.
//
// 🔑 THE CASE TYPE NAMES IT, AND NOTHING ELSE DOES. Before the handling block
// there was no intake-screen key at all: every case type opened the same
// registration screen, and a gemeente that wanted a different one for
// vergunningen had nowhere to say so. The name resolves against the manifest's
// pages, and a case type naming a page the manifest does not have falls back to
// the standard screen rather than routing the handler nowhere.

/**
 * The page id of the standard intake screen.
 */
const STANDARD_INTAKE = 'case-intake'

/**
 * The manifest page id a case of this type is registered on.
 *
 * @param {object} caseType The case type row.
 * @param {Array} pages The manifest pages, each with an `id`.
 * @return {string} The page id to open.
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */
export function intakeScreenFor(caseType, pages) {
	const declared = caseType?.handling?.intakeScreen
	return declared && isKnownPage(pages, declared) ? declared : STANDARD_INTAKE
}

/**
 * Whether the manifest has a page with this id.
 *
 * @param {Array} pages The manifest pages, each with an `id`.
 * @param {string} id The page id.
 * @return {boolean} True when the manifest has it.
 */
function isKnownPage(pages, id) {
	return Array.isArray(pages) && pages.some((page) => page?.id === id)
}

export default { intakeScreenFor }
