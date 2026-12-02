// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { getLanguage } from '@nextcloud/l10n'
import { formatDate } from './caseHelpers.js'

/** An ISO date or date-time as the case stores it ("2026-11-23", "2026-11-23T00:50:43+00:00"). */
const ISO_DATE = /^\d{4}-\d{2}-\d{2}(T[\d:.]+(Z|[+-]\d{2}:?\d{2})?)?$/

/**
 * One answered property of the case, by the name of its definition. The case
 * stores them as a list of `{ name, value }` entries.
 *
 * @param {object} caseObject The case.
 * @param {string} name The property's name.
 *
 * @return {*} The stored value, or undefined.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
 */
function propertyOf(caseObject, name) {
	const stored = caseObject?.properties
	if (Array.isArray(stored)) {
		return stored.find((entry) => entry?.name === name)?.value
	}

	return stored?.[name]
}

/**
 * The value of one row: its `field`, read from the case's properties and then
 * from the case, else its fixed `value`.
 *
 * @param {{field?: string, value?: string}} row The declared row.
 * @param {object} caseObject The case.
 *
 * @return {string} The value, a date in words, or a dash.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
 */
function rowValue(row, caseObject) {
	const read = row.field ? (propertyOf(caseObject, row.field) ?? caseObject[row.field]) : row.value
	const scalar = typeof read === 'string' || typeof read === 'number'
	if (!scalar || read === '') {
		return '—'
	}

	return typeof read === 'string' && ISO_DATE.test(read) ? formatDate(read) : String(read)
}

/**
 * A label as the reader reads it. A case type may write a section's title,
 * intro, note and its rows' labels once (a string) or per language
 * (`{ "nl": "Gegevens", "en": "Details" }`); a map answers the reader's
 * language, then Dutch, then the first language it has.
 *
 * @param {string|object|undefined} value The declared label.
 * @param {string} [language] The reader's language; Nextcloud's when not given.
 *
 * @return {string} The label, or ''.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
 */
export function labelIn(value, language = getLanguage()) {
	if (typeof value === 'string') {
		return value
	}
	if (!value || typeof value !== 'object') {
		return ''
	}
	const base = String(language || '').split(/[-_]/)[0]
	const pick = value[language] ?? value[base] ?? value.nl ?? Object.values(value).find((entry) => typeof entry === 'string')
	return typeof pick === 'string' ? pick : ''
}

/**
 * The record schemas the declared sections read their rows from (`record`).
 *
 * @param {Array<object>} declared The case type's `overviewSections`.
 *
 * @return {Array<string>} The schemas, each once.
 *
 * @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
 */
export function recordSchemasOf(declared) {
	if (!Array.isArray(declared)) {
		return []
	}

	return [...new Set(declared.map((section) => section?.record).filter((schema) => typeof schema === 'string' && schema !== ''))]
}

/**
 * The declared sections with their rows filled from the case. A section that
 * names a `record` reads its rows from the case's newest record of that
 * schema instead (a finding, say), and shows dashes while the case has none.
 *
 * @param {Array<object>} declared The case type's `overviewSections`.
 * @param {object|null} caseObject The case.
 * @param {object} [records] The newest record of each schema a section names, by schema.
 * @param {object} [lookups] The objects each lookup section found, by section id: undefined while reading, null when it could not be read.
 *
 * @return {Array<object>} The sections to draw.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
 * @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
 */
export function resolveOverviewSections(declared, caseObject, records = {}, lookups = {}) {
	if (!Array.isArray(declared) || !caseObject) {
		return []
	}

	const sourceOf = (section) => (section.record ? (records?.[section.record] ?? {}) : caseObject)

	return declared
		.filter((section) => section?.id && labelIn(section.title))
		.map((section) => {
			const resolved = {
				...section,
				title: labelIn(section.title),
				intro: labelIn(section.intro),
				note: labelIn(section.note),
				pill: section.pillField ? (propertyOf(sourceOf(section), section.pillField) ?? '') : '',
				rows: (section.rows || []).map((row) => ({ label: labelIn(row.label), value: rowValue(row, sourceOf(section)) })),
			}
			return section.lookup ? { ...resolved, ...lookupOutcome(section, caseObject, lookups?.[section.id]) } : resolved
		})
}

/**
 * The query a lookup section sends: each `match` key (a filter of the other
 * register, such as `postcode` or `_element[adressen][postcode]`) with the
 * value of the named case property or field. Null while any of them is
 * empty, so a case without the data reads nothing.
 *
 * @param {object} section The declared section with its `lookup`.
 * @param {object|null} caseObject The case.
 *
 * @return {object|null} The query parameters, or null.
 *
 * @spec openspec/changes/case-overview-register-lookup/specs/case-page/spec.md#requirement-an-overview-card-can-look-the-case-up-in-another-register
 */
export function lookupParamsOf(section, caseObject) {
	const lookup = section?.lookup
	if (!lookup?.register || !lookup?.schema || !lookup.match || typeof lookup.match !== 'object' || !caseObject) {
		return null
	}
	const params = {}
	for (const [key, field] of Object.entries(lookup.match)) {
		const value = propertyOf(caseObject, field) ?? caseObject[field]
		if ((typeof value !== 'string' && typeof value !== 'number') || String(value).trim() === '') {
			return null
		}
		params[key] = String(value).trim()
	}
	params._limit = Number.isInteger(lookup.limit) && lookup.limit > 0 ? lookup.limit : 10
	return params
}

/**
 * The path a lookup section reads, on OpenRegister's objects endpoint.
 *
 * @param {object} section The declared section with its `lookup`.
 *
 * @return {string} The path below the Nextcloud root.
 *
 * @spec openspec/changes/case-overview-register-lookup/specs/case-page/spec.md#requirement-an-overview-card-can-look-the-case-up-in-another-register
 */
export function lookupPathOf(section) {
	return '/apps/openregister/api/objects/' + encodeURIComponent(section.lookup.register) + '/' + encodeURIComponent(section.lookup.schema)
}

/**
 * Fill `{path}` placeholders (dot paths) from a found object.
 *
 * @param {string} template The template.
 * @param {object} object The found object.
 *
 * @return {string} The text, with runs of spaces closed up.
 */
function fill(template, object) {
	return String(template || '').replace(/\{([A-Za-z0-9_.]+)\}/g, (whole, path) => {
		const value = path.split('.').reduce((at, key) => (at === null || at === undefined ? undefined : at[key]), object)
		return value === null || value === undefined ? '' : String(value)
	}).replace(/\s+/g, ' ').replace(/\s+,/g, ',').trim()
}

/**
 * What a lookup section shows: a row per found object (`label` and `value`
 * templates) with the `found` pill, else the `notFoundPill` and `notFound`
 * note. While the read is on its way (undefined) it shows nothing yet; a case
 * without the matched data, or a failed read (null), shows the `unknown` note.
 *
 * @param {object} section The declared section with its `lookup`.
 * @param {object} caseObject The case.
 * @param {Array<object>|null|undefined} found The objects the read found.
 *
 * @return {{rows: Array<object>, pill: string, note: string}} The parts.
 *
 * @spec openspec/changes/case-overview-register-lookup/specs/case-page/spec.md#requirement-an-overview-card-can-look-the-case-up-in-another-register
 */
function lookupOutcome(section, caseObject, found) {
	const lookup = section.lookup
	if (lookupParamsOf(section, caseObject) === null || found === null) {
		return { rows: [], pill: '', note: labelIn(lookup.unknown) }
	}
	if (found === undefined) {
		return { rows: [], pill: '', note: '' }
	}
	if (found.length === 0) {
		return { rows: [], pill: labelIn(lookup.notFoundPill), note: labelIn(lookup.notFound) }
	}
	return {
		rows: found.map((object) => ({ label: fill(labelIn(lookup.label), object) || '—', value: fill(labelIn(lookup.value), object) || '—' })),
		pill: labelIn(lookup.found),
		note: labelIn(section.note),
	}
}
