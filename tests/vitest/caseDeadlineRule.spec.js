// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The deadline rule of a case as lines: the window and one row per term.
 *
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */

import { describe, expect, it } from 'vitest'
import { deadlineRuleLines, longDate } from '../../src/utils/caseDeadlineRule.js'

function t3(app, text, vars) {
	return app + '|' + text + (vars ? '|' + JSON.stringify(vars) : '')
}

describe('deadlineRuleLines', () => {
	it('answers null without a rule', () => {
		expect(deadlineRuleLines(null, t3, 'nl')).toBeNull()
		expect(deadlineRuleLines({ basis: [] }, t3, 'nl')).toBeNull()
	})

	it('shows the window and marks the deciding term', () => {
		const lines = deadlineRuleLines(
			{
				opensAt: '2026-11-24',
				deadline: '2026-12-08',
				basis: [
					{
						edge: 'opens',
						label: 'Een week voor de start',
						anchor: 'startdatumOnderneming',
						date: '2026-11-24',
					},
					{
						edge: 'term',
						label: 'Een week na de start',
						anchor: 'startdatumOnderneming',
						date: '2026-12-08',
						decides: true,
					},
				],
			},
			t3,
			'nl',
		)

		expect(lines.window).toBe(
			'dossiq|From {from} to {to}|{"from":"24 november 2026","to":"8 december 2026"}',
		)
		expect(lines.rows.map((r) => r.note)).toEqual([
			'dossiq|The term opens',
			'dossiq|This sets the deadline',
		])
		expect(lines.rows[1].decides).toBe(true)
		expect(lines.rows.map((r) => r.detail)).toEqual(['24 november 2026', '8 december 2026'])
		expect(lines.rows.map((r) => r.key)).toEqual(['opens-0', 'term-1'])
	})

	it('keys a row without an edge as a term', () => {
		const lines = deadlineRuleLines({ deadline: '2026-12-31', basis: [{ anchor: 'x', date: '2026-12-31' }] }, t3, 'nl')

		expect(lines.rows[0].key).toBe('term-0')
	})

	it('says which date a term waits for, and reads a chain as at the latest', () => {
		const lines = deadlineRuleLines(
			{
				opensAt: '',
				deadline: '2026-12-31',
				basis: [
					{
						edge: 'term',
						label: 'Binnen 8 dagen na vaststelling',
						anchor: 'vaststellingsdatum',
						date: '',
					},
					{
						edge: 'term',
						label: 'Uiterlijk 12 maanden na einde boekjaar',
						anchor: 'einddatumBoekjaar',
						date: '2026-12-31',
						decides: true,
					},
				],
			},
			t3,
			'nl',
		)

		expect(lines.window).toBe(
			'dossiq|At the latest {date}|{"date":"31 december 2026"}',
		)
		expect(lines.rows[0].detail).toBe(
			'dossiq|Waiting for {field}|{"field":"vaststellingsdatum"}',
		)
		expect(lines.rows[0].waiting).toBe(true)
		expect(lines.rows[0].note).toBe('')
	})

	it('leaves the window empty without a deadline', () => {
		const lines = deadlineRuleLines({ basis: [{ anchor: 'x' }] }, t3, 'nl')
		expect(lines.window).toBe('')
		expect(lines.rows[0].label).toBe('x')
	})
})

describe('longDate', () => {
	it('keeps an unreadable date as it is', () => {
		expect(longDate('binnenkort', 'nl')).toBe('binnenkort')
	})
})
