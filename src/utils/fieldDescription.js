/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type field (propertyDefinition) described in words for the Velden
 * table: the kind of answer it holds and how it is filled in.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { resolveTranslatable } from './i18nResolver.js'

/**
 * The words for each property type: every value propertyDefinition.propertyType
 * allows has one (#6396). A type not named here is shown as stored.
 *
 * @spec openspec/specs/case-types/spec.md
 * @return {Object<string, string>} Type to label.
 */
function typeLabels() {
	return {
		string: t('dossiq', 'Text'),
		number: t('dossiq', 'Number'),
		integer: t('dossiq', 'Whole number'),
		boolean: t('dossiq', 'Yes or no'),
		date: t('dossiq', 'Date'),
		email: t('dossiq', 'Email'),
		url: t('dossiq', 'Link'),
		file: t('dossiq', 'File'),
		geo: t('dossiq', 'Location'),
		array: t('dossiq', 'List'),
		object: t('dossiq', 'Group of fields'),
		enum: t('dossiq', 'Choice list'),
		json: t('dossiq', 'Structured data'),
		null: t('dossiq', 'Empty'),
		color: t('dossiq', 'Colour'),
		recurrence: t('dossiq', 'Repeat pattern'),
		NcFile: t('dossiq', 'Nextcloud file'),
		NcMail: t('dossiq', 'Nextcloud mail'),
		NcContact: t('dossiq', 'Nextcloud contact'),
		NcNote: t('dossiq', 'Nextcloud note'),
		NcTodo: t('dossiq', 'Nextcloud task'),
		NcCalendarEvent: t('dossiq', 'Nextcloud calendar event'),
		NcTalk: t('dossiq', 'Nextcloud Talk conversation'),
		NcDeck: t('dossiq', 'Nextcloud Deck card'),
	}
}

/**
 * The kind of answer a field holds: "Text", "Choice list, 6 options",
 * "Text from BAG", "Yes or no, calculated".
 *
 * @param {object} field The field.
 * @return {string} The kind, or '' for a field without a type.
 *
 * @spec openspec/specs/case-types/spec.md
 */
export function fieldKind(field) {
	const row = rowOf(field)
	const kind = baseKind(row)
	if (kind === '') {
		return ''
	}
	return calculatedKind(row, sourcedKind(row, kind))
}

/**
 * The kind of answer before its source and calculation: a choice list, or
 * the label of its type.
 *
 * @param {object} row The field.
 * @return {string} The kind, or ''.
 */
function baseKind(row) {
	const options = Array.isArray(row.enumValues) ? row.enumValues.length : 0
	if (row.propertyType === 'enum' || options > 0) {
		const count = n('dossiq', '%n option', '%n options', options)
		return t('dossiq', 'Choice list, {options}', { options: count })
	}
	return typeKind(row)
}

/**
 * The label of a field's type, or the type itself when it has none.
 *
 * @param {object} row The field.
 * @return {string} The label, or ''.
 */
function typeKind(row) {
	const type = typeof row.propertyType === 'string' ? row.propertyType : ''
	return typeLabels()[type] || type
}

/**
 * The kind, naming the register it is read from when it has one.
 *
 * @param {object} row The field.
 * @param {string} kind The kind so far.
 * @return {string} The kind.
 */
function sourcedKind(row, kind) {
	if (typeof row.propertySource === 'string' && row.propertySource !== '') {
		return t('dossiq', '{kind} from {source}', {
			kind,
			source: row.propertySource.toUpperCase(),
		})
	}
	return kind
}

/**
 * The kind, saying it is calculated when it is.
 *
 * @param {object} row The field.
 * @param {string} kind The kind so far.
 * @return {string} The kind.
 */
function calculatedKind(row, kind) {
	if (hasText(row.calculation)) {
		return t('dossiq', '{kind}, calculated', { kind })
	}
	return kind
}

/**
 * The field as a plain row, an empty one when it is not an object.
 *
 * @param {unknown} field The field.
 * @return {object} The row.
 */
function rowOf(field) {
	return field && typeof field === 'object' ? field : {}
}

/**
 * Whether a value is a non-empty string.
 *
 * @param {unknown} value The value.
 * @return {boolean} Whether it is text.
 */
function hasText(value) {
	return typeof value === 'string' && value !== ''
}

/**
 * How a field is filled in: read only when it is calculated, else required or
 * optional.
 *
 * @param {object} field The field.
 * @return {string} The words.
 *
 * @spec openspec/specs/case-types/spec.md
 */
export function fieldFill(field) {
	const row = rowOf(field)
	if (typeof row.calculation === 'string' && row.calculation !== '') {
		return t('dossiq', 'Read only')
	}
	return row.isRequired === true
		? t('dossiq', 'Required')
		: t('dossiq', 'Optional')
}

/**
 * What a person reads for a field: its title in the reader's language, else
 * its name.
 *
 * @param {object} field The field.
 * @return {string} The words.
 *
 * @spec openspec/specs/case-types/spec.md
 */
export function fieldTitle(field) {
	const row = rowOf(field)
	const title = resolveTranslatable(row.title ?? '').text.trim()
	return hasText(title) ? title : String(row.name ?? '')
}

/**
 * The words for a field inherited from a parent type, naming it when known.
 *
 * @param {unknown} parentTitle The parent case type's title.
 * @return {string} The words.
 */
function inheritedWords(parentTitle) {
	return hasText(parentTitle)
		? t('dossiq', 'Inherited from {caseType}', { caseType: parentTitle })
		: t('dossiq', 'Inherited')
}

/**
 * Where a field comes from: its own case type, the parent type it inherits
 * from (the blueprint tags `origin` and `originCaseTypeTitle`), or shared. A
 * row without an origin is the type's own.
 *
 * @param {object} field The field.
 * @return {string} The words.
 *
 * @spec openspec/specs/case-types/spec.md
 */
export function fieldOrigin(field) {
	const row = rowOf(field)
	if (row.origin === 'inherited') {
		return inheritedWords(row.originCaseTypeTitle)
	}
	if (row.origin === 'shared') {
		return t('dossiq', 'Shared')
	}
	return t('dossiq', 'Own field')
}

/**
 * Whether the case type shows a field as a column of its case list
 * (`x-index.columns`, by the field's name).
 *
 * @param {object} field The field.
 * @param {object|null} caseType The case type the page shows.
 * @return {string} Yes or No.
 */
export function fieldInCaseList(field, caseType) {
	return fieldShownInCaseList(field, caseType)
		? t('dossiq', 'Yes')
		: t('dossiq', 'No')
}

/**
 * Whether the case type's case list shows a field: the state of the "In the
 * list" switch (dossiq#6402). A column is a bare name or a `{ key }` entry.
 *
 * @param {object} field The field.
 * @param {object|null} caseType The case type the page shows.
 * @return {boolean} Whether `x-index.columns` names the field.
 *
 * @spec openspec/specs/case-types/spec.md
 */
export function fieldShownInCaseList(field, caseType) {
	const name = rowOf(field).name
	return (
		hasText(name)
		&& listColumns(caseType).some((column) => columnKey(column) === name)
	)
}

/**
 * The columns a case type's list declares.
 *
 * @param {object|null} caseType The case type.
 * @return {Array} The columns, empty when none.
 */
function listColumns(caseType) {
	const columns = rowOf(caseType)['x-index']?.columns
	return Array.isArray(columns) ? columns : []
}

/**
 * The field name a list column points at: a bare name or a `{ key }` entry.
 *
 * @param {unknown} column The column.
 * @return {unknown} The key.
 */
function columnKey(column) {
	return typeof column === 'string' ? column : column?.key
}
