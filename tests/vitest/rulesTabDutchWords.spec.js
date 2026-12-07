/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Rules tab's rows read in Dutch (DqCaseTypeRules): a calculated field
 * without a schema title ("Days overdue") and the engine's own kind lines
 * ("Derives a value ...") have a Dutch catalogue entry, as do the case
 * schema's first sentences shown under a title.
 *
 * @spec openspec/specs/case-types/spec.md
 */
import { describe, expect, it } from 'vitest'
import nl from '../../l10n/source/nl.json'
import { ruleRows, translatedFirstSentence } from '../../src/services/schemaRules.js'

const KINDS = {
	calculation: { description: 'Derives a value from the object and writes it before the object is stored.' },
	flow: { description: 'Runs a flow after the object is stored.' },
}
const RULES = [
	{ id: 'calculation:case:daysOverdue', kind: 'calculation', key: 'daysOverdue', label: 'daysOverdue' },
	{ id: 'calculation:case:daysSinceActivity', kind: 'calculation', key: 'daysSinceActivity', label: 'daysSinceActivity' },
	{ id: 'calculation:case:daysUntilDeadline', kind: 'calculation', key: 'daysUntilDeadline', label: 'daysUntilDeadline' },
	{ id: 'calculation:case:deadline', kind: 'calculation', key: 'deadline', label: 'deadline' },
	{ id: 'flow:case:30e07359-1a37-4799-815f-19d586eb1e14', kind: 'flow', key: '30e07359-1a37-4799-815f-19d586eb1e14', label: '30e07359-1a37-4799-815f-19d586eb1e14' },
]
const PROPERTIES = { deadline: { title: 'Deadline', description: 'Processing deadline. Calculated from the start date.' } }

describe('the Rules tab rows in Dutch', () => {
	it('has a Dutch entry for every title and line the rows show', () => {
		const rows = ruleRows(RULES, PROPERTIES, KINDS)
		const missing = rows.flatMap((row) => [row.title, row.line]).filter((text) => text && nl.translations[text] === undefined)
		expect(missing).toEqual([])
		expect(nl.translations[rows[0].title]).toBe('Dagen te laat')
		expect(nl.translations[rows[0].line]).toBe('Berekend uit de zaak, bij elk opslaan.')
	})

	it('translates a two-sentence description whole and then cuts it, so its line reads in Dutch', () => {
		const translate = (text) => nl.translations[text] ?? text
		const description = 'The case type\'s acknowledgement term, as an ISO 8601 duration. Copied from caseType.acknowledgementTerm by x-openregister-calculations.acknowledgementTerm.'
		const line = translatedFirstSentence(description, translate)
		expect(nl.translations[description]).toBeDefined()
		expect(line).toBe(nl.translations[description].slice(0, line.length))
		expect(line).not.toContain('acknowledgement')
		expect(line).toMatch(/\.$/)
	})

	it('falls back to the first sentence\'s own entry when the whole description has none', () => {
		const translate = (text) => ({ 'Processing deadline.': 'Behandeltermijn.' })[text] ?? text
		expect(translatedFirstSentence('Processing deadline. Calculated from the start date.', translate)).toBe('Behandeltermijn.')
		expect(translatedFirstSentence('', translate)).toBe('')
		expect(translatedFirstSentence('No entry anywhere. Second.', translate)).toBe('No entry anywhere.')
	})
})
