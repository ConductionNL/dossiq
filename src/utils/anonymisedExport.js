/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The anonymised export of a case list: what the Cases page's bulk action
 * (exportAnonymisedSelection in caseBulkActions.js) runs. It sends the cases to `POST /api/cases/anonymised-export` and saves
 * what comes back as a CSV file.
 *
 * The server does the anonymising (each case type's `identifyingFields`
 * removed or generalised, `@self` dropped) and writes the processing-log row;
 * this file only turns its answer into a file. It never falls back to the
 * ordinary export: a refusal is shown, because a plain file handed out where
 * an anonymised one was asked for is the one outcome this action exists to
 * prevent.
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */

import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

/** The endpoint that anonymises the cases. */
export const ANONYMISED_EXPORT_URL = '/apps/dossiq/api/cases/anonymised-export'

/**
 * One CSV cell: nested values as JSON, quoted when needed.
 *
 * @param {unknown} value The value.
 * @return {string} The cell.
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */
export function csvCell(value) {
	if (value === null || value === undefined) {
		return ''
	}
	const text = typeof value === 'object' ? JSON.stringify(value) : String(value)
	return /[\u0022,\r\n]/.test(text) ? `"${text.replaceAll('"', '""')}"` : text
}

/**
 * The anonymised cases as CSV: one column per field any case carries, in the
 * order they first appear.
 *
 * @param {Array<object>} cases The anonymised cases.
 * @return {string} The CSV text, '' for no cases.
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */
export function anonymisedCsv(cases) {
	const rows = (Array.isArray(cases) ? cases : []).filter(
		(row) => row && typeof row === 'object',
	)
	if (rows.length === 0) {
		return ''
	}
	const columns = [...new Set(rows.flatMap((row) => Object.keys(row)))]
	const lines = [columns.map(csvCell).join(',')]
	for (const row of rows) {
		lines.push(columns.map((key) => csvCell(row[key])).join(','))
	}
	return lines.join('\r\n') + '\r\n'
}

/**
 * Save text as a file in the browser.
 *
 * @param {string} text The content.
 * @param {string} filename The file name.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */
function saveFile(text, filename) {
	const url = URL.createObjectURL(
		new Blob([text], { type: 'text/csv;charset=utf-8' }),
	)
	const link = document.createElement('a')
	link.href = url
	link.download = filename
	document.body.appendChild(link)
	link.click()
	link.remove()
	URL.revokeObjectURL(url)
}

/**
 * Export cases anonymised.
 *
 * @param {Array<string>} selectedIds The case ids.
 * @return {Promise<boolean>} Whether a file was saved.
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */
export async function exportCasesAnonymised(selectedIds) {
	const caseIds = (Array.isArray(selectedIds) ? selectedIds : [])
		.map(String)
		.filter((id) => id !== '')
	if (caseIds.length === 0) {
		return false
	}
	const cases = await readAnonymisedCases(caseIds)
	return cases === null ? false : saveAnonymisedCsv(cases)
}

/**
 * Hand the cases to the browser as a dated CSV file, and say how many.
 *
 * @param {Array<object>} cases The anonymised cases.
 * @return {boolean} True when a file was saved, false when no case could be written.
 */
function saveAnonymisedCsv(cases) {
	const csv = anonymisedCsv(cases)
	if (csv === '') {
		showError(t('dossiq', 'None of the selected cases could be exported'))
		return false
	}
	saveFile(csv, anonymisedFileName())
	showSuccess(exportedMessage(cases.length))
	return true
}

/**
 * The dated file name of the anonymised export.
 *
 * @return {string} The file name.
 */
function anonymisedFileName() {
	return `cases-anonymised-${new Date().toISOString().slice(0, 10)}.csv`
}

/**
 * The success message naming how many cases were exported.
 *
 * @param {number} count The number of cases saved.
 * @return {string} The message.
 */
function exportedMessage(count) {
	return n(
		'dossiq',
		'Exported %n case anonymised',
		'Exported %n cases anonymised',
		count,
	)
}

/**
 * Ask the server for the selected cases, anonymised. A refusal says why.
 *
 * @param {Array<string>} caseIds The selected case ids.
 * @return {Promise<Array<object>|null>} The cases, or null when the request failed.
 */
async function readAnonymisedCases(caseIds) {
	try {
		const { data } = await axios.post(generateUrl(ANONYMISED_EXPORT_URL), {
			caseIds,
		})
		return Array.isArray(data?.cases) ? data.cases : []
	} catch (e) {
		showError(
			e?.response?.data?.error || t('dossiq', 'The anonymised export failed'),
		)
		return null
	}
}
