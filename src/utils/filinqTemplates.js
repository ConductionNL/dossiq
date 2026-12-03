/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Filinq's document templates in the case's generate dialog.
 *
 * An administrator lists, adds and edits document templates in Filinq. The
 * ones that apply to a case (`GET /apps/filinq/api/templates/for-object`,
 * Filinq's template-library-leaf) are offered beside the app's own library
 * as `filinq:<id>`; the case's generate endpoint asks Filinq for that
 * template by id and files the document on the case
 * (CaseDocumentGenerationService::FILINQ_TEMPLATE).
 *
 * @module utils/filinqTemplates
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/generate-fills-per-template/spec.md
 */

/** The prefix that tells a Filinq template's choice from a library one. */
export const FILINQ_CHOICE = 'filinq:'

/** The case as Filinq addresses it: register and schema slugs. */
export const CASE_HOST = Object.freeze({ register: 'dossiq', schema: 'case' })

/**
 * The URL that lists Filinq's templates for a case.
 *
 * @return {string} The path, for generateUrl.
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/generate-fills-per-template/spec.md
 */
export function filinqTemplatesPath() {
	return `/apps/filinq/api/templates/for-object?register=${CASE_HOST.register}&schema=${CASE_HOST.schema}`
}

/**
 * Filinq's rows as picker options, by name. A row without an id is left out.
 *
 * @param {Array<{id?: string, name?: string, description?: string}>} rows Filinq's answer.
 * @return {Array<{value: string, label: string, description: string}>} The options.
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/generate-fills-per-template/spec.md
 */
export function filinqTemplateOptions(rows) {
	if (!Array.isArray(rows)) {
		return []
	}
	return rows
		.filter((row) => row && typeof row.id === 'string' && row.id !== '')
		.map((row) => ({
			value: FILINQ_CHOICE + row.id,
			label: (row.name || '').trim() || row.id,
			description: row.description || '',
		}))
		.sort((left, right) => left.label.localeCompare(right.label))
}
