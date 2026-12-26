/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/** How many term definitions the Integrations tab shows. */
export const NEWEST_TERM_DEFINITIONS = 3

/**
 * The newest term definitions: latest validity first, then highest version.
 *
 * @param {Array<object>} definitions The definitions.
 * @param {number} limit How many to keep.
 * @return {Array<object>} A new list of at most `limit` definitions.
 * @spec openspec/specs/admin-settings/spec.md
 */
export function newestTermDefinitions(definitions, limit = NEWEST_TERM_DEFINITIONS) {
	return [...definitions].sort(newestFirst).slice(0, limit)
}

/**
 * Compare two term definitions: the later validity first, then the higher version.
 *
 * @param {object} a One definition.
 * @param {object} b The other.
 * @return {number} The comparison.
 * @spec openspec/specs/admin-settings/spec.md
 */
function newestFirst(a, b) {
	return (
		validFromOf(b).localeCompare(validFromOf(a)) || versionOf(b) - versionOf(a)
	)
}

/**
 * A definition's validity start as text, '' when it has none.
 *
 * @param {object} definition The definition.
 * @return {string} The date.
 * @spec openspec/specs/admin-settings/spec.md
 */
function validFromOf(definition) {
	return String(definition.validFrom ?? '')
}

/**
 * A definition's version number, 1 when it has none.
 *
 * @param {object} definition The definition.
 * @return {number} The version.
 * @spec openspec/specs/admin-settings/spec.md
 */
function versionOf(definition) {
	return Number(definition.version ?? 1)
}
