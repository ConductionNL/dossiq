// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DqCaseDocuments: on a case type that reviews its documents each row shows
 * its verdict as a pill and a "Beoordelen" button, primary while the document
 * is open, which opens the assessment dialog with that document chosen.
 * DqManageDocuments (any other case) shows neither.
 *
 * @spec openspec/specs/files-review-row-verdict/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => ({ collections: {} }),
}))
vi.mock('../../src/store/modules/subCase.js', () => ({
	useSubCaseStore: () => ({ subCaseCounts: {} }),
}))

const panels = require('./helpers/casePanels.js')
const { default: formatters } = await import('../../src/services/formatters.js')
const nl = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
).translations

const REVIEW = '@context.caseType.documentReview.enabled'
const props = panels.caseWidget('case-files').props

describe('the verdict per document row', () => {
	it('is a badge column on a review case only, in the verdict tones', () => {
		const column = props.columns.find((entry) => entry.key === 'reviewVerdict')
		expect(column).toMatchObject({
			source: 'row',
			widget: 'badge',
			formatter: 'optionLabel',
			when: REVIEW,
		})
		expect(column.colorMap).toMatchObject({
			openbaar: 'success',
			deels_openbaar: 'warning',
			niet_openbaar: 'error',
		})
		for (const label of Object.values(column.formatterOptions.labels)) {
			expect(nl[label], label).toBeTruthy()
		}
	})

	it('names a verdict through the optionLabel formatter, the code when it has no label', () => {
		const options = { labels: { open: 'Still to be assessed' } }
		expect(formatters.optionLabel('open', {}, {}, options)).toBe(
			'Still to be assessed',
		)
		expect(formatters.optionLabel('other', {}, {}, options)).toBe('other')
		expect(formatters.optionLabel('', {}, {}, options)).toBe('')
	})
})

describe('a verdict another reviewer recorded and the caller may not read (REQ-WSA-004)', () => {
	// woo-request-scoped-access 4.2: the dossier listing answers `assessed-by-another`
	// for such a document (DocumentVerdicts::ASSESSED_BY_ANOTHER), never its verdict,
	// grounds or author.
	const column = props.columns.find((entry) => entry.key === 'reviewVerdict')

	it('testAHiddenVerdictShowsAsAssessedByAnotherReviewer', () => {
		const label = formatters.optionLabel(
			'assessed-by-another',
			{},
			{},
			column.formatterOptions,
		)
		expect(label).toBe('Assessed by another reviewer')
		expect(nl[label]).toBe('Beoordeeld door een andere beoordelaar')
		// The neutral tone: no colour of a verdict the caller may not know.
		expect(column.colorMap['assessed-by-another']).toBeUndefined()
	})

	it('offers no Assess button on that row, and still on every other row under review', () => {
		const {
			conditionHolds,
		} = require('@conduction/nextcloud-vue/src/utils/fieldCondition.js')
		const wanted = props.rowButton.visibleIf.row.reviewVerdict
		const offered = (value) =>
			conditionHolds(
				{ ...wanted, field: 'reviewVerdict' },
				{ reviewVerdict: value },
				'reviewVerdict',
			)
		expect(offered('assessed-by-another')).toBe(false)
		expect(offered('open')).toBe(true)
		expect(offered('deels_openbaar')).toBe(true)
		expect(offered(undefined)).toBe(false)
		expect(offered('')).toBe(false)
	})
})

describe('the Beoordelen button on a document row', () => {
	it('opens the assessment dialog with that document, primary while it is open, on a review case only', () => {
		const button = props.rowButton
		expect(button).toMatchObject({
			type: 'open-modal',
			target: 'DocumentAssessDialog',
			when: REVIEW,
			rowProps: { documentId: 'id' },
		})
		expect(button.primaryWhen).toEqual({
			key: 'reviewVerdict',
			values: ['open'],
		})
		expect(nl[button.label]).toBe('Beoordelen')
	})

	it("is drawn only on a document under review, so not on the case's own draft", () => {
		// The rows under review are the ones the verdict count reads, and only
		// they carry a reviewVerdict ('open' until assessed). The case's own
		// draft carries none, so it stays listed without the button.
		expect(props.rowButton.visibleIf.row.reviewVerdict.all).toContainEqual({
			field: 'reviewVerdict',
			notEmpty: true,
		})
		expect(JSON.stringify(props.rowButton)).not.toMatch(/concept|\.docx/i)
	})
})
