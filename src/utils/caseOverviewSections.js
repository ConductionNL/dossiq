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
 * @return {unknown} The stored value, or undefined.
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
 * from the case, else its fixed `value`. A row that names a `source` shows
 * the case's own `field` when the case holds one, else its template over
 * that endpoint's answer.
 *
 * @param {{field?: string, value?: string, source?: string}} row The declared row.
 * @param {object} caseObject The case.
 * @param {object} [sources] The answers of the case endpoints rows read, by name.
 *
 * @return {string} The value, a date in words, or a dash.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
 */
function rowValue(row, caseObject, sources = {}) {
	// A fixed value may be written per language, as a title is.
	const read = row.field
		? (propertyOf(caseObject, row.field) ?? caseObject[row.field])
		: row.value && typeof row.value === 'object'
			? labelIn(row.value)
			: row.value
	const scalar = typeof read === 'string' || typeof read === 'number'
	if (sourceOf(row) && (!scalar || read === '')) {
		// What the case itself holds for the row wins; the endpoint fills in otherwise.
		return sourcedValue(row, caseObject, sources?.[row.source])
	}
	if (!scalar || read === '') {
		return '—'
	}

	return typeof read === 'string' && ISO_DATE.test(read)
		? formatDate(read)
		: String(read)
}

/** The name of a case endpoint a row may read: `/api/cases/{caseId}/<name>`. */
const SOURCE_NAME = /^[a-z][a-z0-9-]*$/

/** The tones a table cell's pill may take. */
const PILL_TONES = ['success', 'warning', 'error', 'neutral']

/**
 * The case endpoint a row reads, or '' when it reads the case.
 *
 * @param {object} row The declared row.
 *
 * @return {string} The endpoint's name.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */
function sourceOf(row) {
	return typeof row?.source === 'string' && SOURCE_NAME.test(row.source)
		? row.source
		: ''
}

/**
 * The case endpoints the declared sections' rows read (`source`), each once.
 *
 * @param {Array<object>} declared The case type's `overviewSections`.
 *
 * @return {Array<string>} The endpoint names.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */
export function rowSourcesOf(declared) {
	if (!Array.isArray(declared)) {
		return []
	}

	return [
		...new Set(
			declared
				.flatMap((section) => [
					...(section?.rows || []).map(sourceOf),
					sourceOf(section?.table),
				])
				.filter(Boolean),
		),
	]
}

/**
 * The path a row source reads, below the Nextcloud root.
 *
 * @param {string} source The endpoint's name.
 * @param {string} caseId The case.
 *
 * @return {string} The path.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */
export function rowSourcePathOf(source, caseId) {
	return '/apps/dossiq/api/cases/' + encodeURIComponent(caseId) + '/' + source
}

/**
 * An amount in euro in the reader's language ("€ 24.000", "€ 1.500,50").
 *
 * @param {number} amount The amount.
 * @param {string} [language] The reader's language.
 *
 * @return {string} The amount.
 */
function euro(amount, language = getLanguage()) {
	const whole = Number.isInteger(amount)
	try {
		return new Intl.NumberFormat(language || 'nl', {
			style: 'currency',
			currency: 'EUR',
			minimumFractionDigits: whole ? 0 : 2,
			maximumFractionDigits: 2,
		}).format(amount)
	} catch {
		return '€ ' + String(amount)
	}
}

/**
 * The calendar day a number of days after a date ("2026-12-31" + 91 is "2027-04-01").
 *
 * @param {string} value An ISO date or date-time; its day counts.
 * @param {number} days The days to add.
 *
 * @return {string} The day, as YYYY-MM-DD.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3-checks
 */
function dayAfter(value, days) {
	const [year, month, day] = value.slice(0, 10).split('-').map(Number)
	return new Date(Date.UTC(year, month - 1, day + days)).toISOString().slice(0, 10)
}

/**
 * One placeholder's text: the value at its dot path, through the row's
 * `maps` (a value to a label) and its format (`currency`, `date`, or
 * `date+<n>d` / `date+<n>w` for the day n days or weeks later, a deadline a
 * case type counts from a date it holds).
 *
 * @param {string} path The dot path; `@case.` reads the case.
 * @param {string} format The format, or ''.
 * @param {object} context The source's answer with the case under `@case`.
 * @param {object} maps The row's value labels, by path.
 *
 * @return {string} The text, '' when there is no value.
 */
function placeholderText(path, format, context, maps) {
	const value = path
		.split('.')
		.reduce(
			(at, key) => (at === null || at === undefined ? undefined : at[key]),
			context,
		)
	if ((typeof value !== 'string' && typeof value !== 'number') || value === '') {
		return ''
	}
	const mapped = maps?.[path]?.[value]
	// A value mapped to false has no text, so a template list moves on to its next entry.
	if (mapped === false) {
		return ''
	}
	if (mapped !== undefined) {
		return labelIn(mapped)
	}
	if (format === 'currency' && typeof value === 'number') {
		return euro(value)
	}
	if (format === 'date' && typeof value === 'string' && ISO_DATE.test(value)) {
		return formatDate(value)
	}
	const offset = /^date\+(\d+)([dw])$/.exec(format)
	if (offset !== null && typeof value === 'string' && ISO_DATE.test(value)) {
		return formatDate(
			dayAfter(value, Number(offset[1]) * (offset[2] === 'w' ? 7 : 1)),
		)
	}
	if (format === 'short' && typeof value === 'string' && value.length > 9) {
		return value.slice(0, 4) + '…' + value.slice(-4)
	}

	return String(value)
}

/**
 * A row that reads a case endpoint. Its `template` (a label, or a list of
 * labels tried in turn) fills `{path}` or `{path|format}` placeholders from
 * the answer; the first template whose placeholders all have a value wins.
 * A dash without a template, or while the
 * answer is on its way, could not be read or holds none of it.
 *
 * @param {object} row The declared row.
 * @param {object} caseObject The case.
 * @param {object|null|undefined} answer The endpoint's answer.
 *
 * @return {string} The value.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */
function sourcedValue(row, caseObject, answer) {
	if (!answer || typeof answer !== 'object') {
		return '—'
	}

	return (
		templatedText(row.template, { ...answer, '@case': caseObject }, row.maps)
		|| '—'
	)
}

/**
 * The first of a template list whose placeholders all have a value, filled.
 *
 * @param {string|object|Array<string|object>|undefined} template A label, or a list tried in turn.
 * @param {object} context What the placeholders read.
 * @param {object} [maps] Value labels, by path.
 *
 * @return {string} The text, or '' when none fills.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */
function templatedText(template, context, maps) {
	const templates = template === undefined ? [] : [].concat(template)
	for (const candidate of templates) {
		let complete = true
		const text = labelIn(candidate)
			.replace(
				/\{([@A-Za-z0-9_.]+)(?:\|([a-z]+(?:\+\d+[dw])?))?\}/g,
				(whole, path, format) => {
					const filled = placeholderText(path, format || '', context, maps)
					complete = complete && filled !== ''
					return filled
				},
			)
			.trim()
		if (complete && text !== '') {
			return text
		}
	}

	return ''
}

/**
 * A section's table: the list at `path` of the case endpoint `source`, one row
 * per entry, each cell a column's `value` template over the entry (`maps`
 * names values). A column's `sub` template adds a muted second line to the
 * cell, its `pill` draws the cell as a pill. DqGrant draws the Bewijsstukken
 * table inside its Verantwoording en vaststelling card this way (the file's
 * shortened sha256 under its name, the archive state as a pill).
 *
 * @param {object|undefined} table The declared table.
 * @param {object} caseObject The case.
 * @param {object} [sources] The answers of the case endpoints, by name.
 *
 * @return {object|null} `{ title, columns, rows, subs, tones, empty, state }`, or null when the section has no table.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */
export function tableOf(table, caseObject, sources = {}) {
	const source = sourceOf(table)
	if (!source || !Array.isArray(table.columns) || table.columns.length === 0) {
		return null
	}
	const columns = table.columns.map((column) => labelIn(column?.label))
	const answer = sources?.[source]
	const base = {
		title: labelIn(table.title),
		columns,
		rows: [],
		empty: labelIn(table.emptyText),
	}
	if (answer === undefined) {
		return { ...base, state: 'loading' }
	}
	if (!answer || typeof answer !== 'object') {
		return { ...base, state: 'error' }
	}
	const path = typeof table.path === 'string' ? table.path : ''
	const list =
		path === ''
			? answer
			: path
					.split('.')
					.reduce(
						(at, key) =>
							at === null || at === undefined ? undefined : at[key],
						answer,
					)
	const entries = Array.isArray(list)
		? list.filter((entry) => entry && typeof entry === 'object')
		: []
	const context = (entry) => ({ ...entry, '@case': caseObject })
	const rows = entries.map((entry) =>
		table.columns.map(
			(column) =>
				templatedText(column?.value, context(entry), table.maps) || '—',
		),
	)
	const subs = entries.map((entry) =>
		table.columns.map((column) =>
			column?.sub === undefined
				? ''
				: templatedText(column.sub, context(entry), table.maps),
		),
	)
	const tones = entries.map((entry) =>
		table.columns.map((column) => pillTone(column?.pill, entry)),
	)

	return { ...base, rows, subs, tones, state: 'ready' }
}

/**
 * The tone of a cell drawn as a pill: the column's `pill` names the entry's
 * `field` and a tone per value (`tones`, `default` for the rest). '' for a
 * column without a pill or an entry without the value.
 *
 * @param {object|undefined} pill The column's pill.
 * @param {object} entry The list entry.
 *
 * @return {string} `success`, `warning`, `error` or `neutral`, or ''.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */
function pillTone(pill, entry) {
	const value = pillValue(pill, entry)

	return value === '' ? '' : toneOf(pill.tones, value)
}

/**
 * The entry's value of the field a pill names, or '' without one.
 *
 * @param {object|undefined} pill The column's pill.
 * @param {object} entry The list entry.
 *
 * @return {string} The value.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */
function pillValue(pill, entry) {
	if (!pill || typeof pill.field !== 'string') {
		return ''
	}
	const value = entry?.[pill.field]

	return typeof value === 'string' ? value : ''
}

/**
 * The tone a pill declares for a value, its `default` for the rest; an
 * unknown tone reads as neutral.
 *
 * @param {object|undefined} tones The pill's tones, by value.
 * @param {string} value The entry's value.
 *
 * @return {string} `success`, `warning`, `error` or `neutral`.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */
function toneOf(tones, value) {
	const tone = tones?.[value] ?? tones?.default

	return PILL_TONES.includes(tone) ? tone : 'neutral'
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
	return stringOr(
		value && typeof value === 'object'
			? languagePick(value, language)
			: undefined,
	)
}

/**
 * A value when it is a string, else ''.
 *
 * @param {unknown} value The value.
 *
 * @return {string} The string.
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
 */
function stringOr(value) {
	return typeof value === 'string' ? value : ''
}

/**
 * The entry of a per-language label for a language: the language itself,
 * its base language, Dutch, then the first string the map holds.
 *
 * @param {object} value The label per language.
 * @param {string} language The reader's language.
 *
 * @return {unknown} The entry, or undefined.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
 */
function languagePick(value, language) {
	const base = String(language || '').split(/[-_]/)[0]
	return (
		value[language]
		?? value[base]
		?? value.nl
		?? Object.values(value).find((entry) => typeof entry === 'string')
	)
}

/**
 * The record schemas the declared sections read their rows from (`record`).
 *
 * @param {Array<object>} declared The case type's `overviewSections`.
 *
 * @return {Array<string>} The schemas, each once.
 *
 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
 */
export function recordSchemasOf(declared) {
	if (!Array.isArray(declared)) {
		return []
	}

	return [
		...new Set(
			declared
				.map((section) => section?.record)
				.filter((schema) => typeof schema === 'string' && schema !== ''),
		),
	]
}

/**
 * The choices a section offers while its record is still empty: `choice.from`
 * names a list on the case type of `{ key, label, hint? }` (DqComplaints
 * Oordeel: the verdicts of `findingVerdicts`, picked inline). None once the
 * record holds a value, or without a case type.
 *
 * @param {object} section The declared section.
 * @param {object} record The record its rows read.
 * @param {object|null} caseType The case type row.
 *
 * @return {Array<{key: string, label: string, hint: string}>} The choices.
 *
 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
 */
export function choicesOf(section, record, caseType) {
	const from = section?.choice?.from
	if (
		typeof from !== 'string'
		|| from === ''
		|| !caseType
		|| (record && Object.keys(record).length > 0)
	) {
		return []
	}
	const list = Array.isArray(caseType[from]) ? caseType[from] : []

	return list
		.filter(
			(entry) => entry && typeof entry.key === 'string' && entry.key !== '',
		)
		.map((entry) => ({
			key: entry.key,
			label: labelIn(entry.label) || entry.key,
			hint: labelIn(entry.hint),
		}))
}

/** The case endpoints a section action may post to: `/api/cases/{caseId}/...`. */
const ACTION_PATH = /^\/api\/cases\/\{caseId\}\/[A-Za-z0-9/{}_-]+$/

/**
 * Whether a record holds a value for a field.
 *
 * @param {object} record The record.
 * @param {string} field The field's name.
 *
 * @return {boolean}
 */
function holds(record, field) {
	const value = record?.[field]
	return value !== undefined && value !== null && value !== ''
}

/**
 * Whether a record meets a condition `{ set?, unset? }`: every field in `set`
 * holds a value and none in `unset` does. Each may be one name or a list. No
 * condition is met by any record.
 *
 * @param {object} record The record.
 * @param {object|undefined} condition The condition.
 *
 * @return {boolean}
 */
function meets(record, condition) {
	if (!condition || typeof condition !== 'object') {
		return true
	}
	const list = (value) =>
		Array.isArray(value) ? value : typeof value === 'string' ? [value] : []

	return (
		list(condition.set).every((field) => holds(record, field))
		&& list(condition.unset).every((field) => !holds(record, field))
	)
}

/**
 * The record's id, as OpenRegister answers it.
 *
 * @param {object} record The record.
 *
 * @return {string}
 */
function recordIdOf(record) {
	return String(record?.id ?? record?.uuid ?? record?.['@self']?.id ?? '')
}

/**
 * The buttons a section draws for its record (`actions`): each posts to a
 * case endpoint with the record's id (DqComplaints Oordeel: Oordeel
 * goedkeuren, then Antwoordbrief maken). `showWhen` says when it is drawn and
 * `enabledWhen` when it may be pressed, both over the record's fields; an
 * action whose path is not a case endpoint, or that needs a record the case
 * does not hold yet, is drawn disabled or not at all.
 *
 * @param {object} section The declared section.
 * @param {object} record The record its rows read.
 * @param {string} caseId The case's uuid.
 *
 * @return {Array<{id: string, label: string, enabled: boolean, path: string}>} The actions to draw.
 *
 * @spec openspec/specs/complaint-reply-letter/spec.md
 */
export function actionsOf(section, record, caseId) {
	if (!Array.isArray(section?.actions)) {
		return []
	}
	const recordId = recordIdOf(record)

	return section.actions
		.filter(
			(action) =>
				action?.id
				&& labelIn(action.label)
				&& typeof action.path === 'string'
				&& ACTION_PATH.test(action.path),
		)
		.filter((action) => meets(record, action.showWhen))
		.map((action) => {
			const needsRecord = action.path.includes('{recordId}')
			const path = action.path
				.replace('{caseId}', encodeURIComponent(caseId))
				.replace('{recordId}', encodeURIComponent(recordId))
			const enabled =
				caseId !== ''
				&& (!needsRecord || recordId !== '')
				&& meets(record, action.enabledWhen)
			return { id: action.id, label: labelIn(action.label), enabled, path }
		})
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
 * @param {object} [sources] The answer of each case endpoint a row reads (`source`), by name: undefined while reading, null when it could not be read.
 * @param {object|null} [caseType] The case type row, for a section's `choice`.
 *
 * @return {Array<object>} The sections to draw.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
 */
export function resolveOverviewSections(
	declared,
	caseObject,
	records = {},
	lookups = {},
	sources = {},
	caseType = null,
) {
	if (!Array.isArray(declared) || !caseObject) {
		return []
	}

	const recordOf = (section) =>
		section.record ? (records?.[section.record] ?? {}) : caseObject

	return declared
		.filter((section) => section?.id && labelIn(section.title))
		.map((section) => {
			const choices = choicesOf(section, recordOf(section), caseType)
			// While the choice is still open the record's facts would all read a
			// dash, so only the fixed rows show (DqComplaints Oordeel: the
			// Antwoordbrief line under the verdicts).
			const rows =
				choices.length > 0
					? (section.rows || []).filter((row) => !row?.field)
					: section.rows || []
			const resolved = {
				...section,
				title: labelIn(section.title),
				intro: labelIn(section.intro),
				note: labelIn(section.note),
				table: tableOf(section.table, caseObject, sources),
				notes: (Array.isArray(section.notes) ? section.notes : [])
					.map((note) => labelIn(note))
					.filter((note) => note !== ''),
				pill: section.pillField
					? (propertyOf(recordOf(section), section.pillField) ?? '')
					: '',
				rows: rows.map((row) => ({
					label: labelIn(row.label),
					value: rowValue(row, recordOf(section), sources),
					muted: row.muted === true,
				})),
				choices,
				pendingAction: labelIn(section.pendingAction),
				actions: actionsOf(
					section,
					recordOf(section),
					String(caseObject?.uuid ?? caseObject?.id ?? ''),
				),
			}
			return section.lookup
				? {
						...resolved,
						...lookupOutcome(section, caseObject, lookups?.[section.id]),
					}
				: resolved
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
 * @spec openspec/specs/case-page/spec.md#requirement-an-overview-card-can-look-the-case-up-in-another-register
 */
export function lookupParamsOf(section, caseObject) {
	const lookup = section?.lookup
	if (
		!lookup?.register
		|| !lookup?.schema
		|| !lookup.match
		|| typeof lookup.match !== 'object'
		|| !caseObject
	) {
		return null
	}
	const params = {}
	for (const [key, field] of Object.entries(lookup.match)) {
		const value = propertyOf(caseObject, field) ?? caseObject[field]
		if (
			(typeof value !== 'string' && typeof value !== 'number')
			|| String(value).trim() === ''
		) {
			return null
		}
		params[key] = String(value).trim()
	}
	params._limit =
		Number.isInteger(lookup.limit) && lookup.limit > 0 ? lookup.limit : 10
	return params
}

/**
 * The path a lookup section reads, on OpenRegister's objects endpoint.
 *
 * @param {object} section The declared section with its `lookup`.
 *
 * @return {string} The path below the Nextcloud root.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-an-overview-card-can-look-the-case-up-in-another-register
 */
export function lookupPathOf(section) {
	return (
		'/apps/openregister/api/objects/'
		+ encodeURIComponent(section.lookup.register)
		+ '/'
		+ encodeURIComponent(section.lookup.schema)
	)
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
	return String(template || '')
		.replace(/\{([A-Za-z0-9_.]+)\}/g, (whole, path) => {
			const value = path
				.split('.')
				.reduce(
					(at, key) =>
						at === null || at === undefined ? undefined : at[key],
					object,
				)
			return value === null || value === undefined ? '' : String(value)
		})
		.replace(/\s+/g, ' ')
		.replace(/\s+,/g, ',')
		.trim()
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
 * @spec openspec/specs/case-page/spec.md#requirement-an-overview-card-can-look-the-case-up-in-another-register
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
		return {
			rows: [],
			pill: labelIn(lookup.notFoundPill),
			note: labelIn(lookup.notFound),
		}
	}
	return {
		rows: found.map((object) => ({
			label: fill(labelIn(lookup.label), object) || '—',
			value: fill(labelIn(lookup.value), object) || '—',
		})),
		pill: labelIn(lookup.found),
		note: labelIn(section.note),
	}
}
