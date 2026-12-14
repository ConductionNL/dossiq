// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The line that names the case condition which chose a term's definition.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md
 */

import { describe, expect, it } from 'vitest'
import { conditionLine, termRows } from '../../src/utils/caseTerms.js'

/**
 * A `t` that fills the placeholders, as the real one does.
 *
 * @param {string} app The app id.
 * @param {string} text The source string.
 * @param {object} [vars] The placeholders.
 * @return {string} The filled text.
 */
function t(app, text, vars = {}) {
	return text.replace(/\{(\w+)\}/g, (all, key) => (key in vars ? vars[key] : all))
}

describe('conditionLine', () => {
	it('names every field and value that chose the definition', () => {
		expect(
			conditionLine({ chosenBy: { procedureType: 'uitgebreide' } }, t),
		).toBe('This term applies because procedureType equals uitgebreide')
		expect(
			conditionLine(
				{ chosenBy: { procedureType: 'uitgebreide', priority: 'spoed' } },
				t,
			),
		).toBe(
			'This term applies because procedureType equals uitgebreide, priority equals spoed',
		)
	})

	it('says nothing when no condition chose it', () => {
		expect(conditionLine({}, t)).toBe('')
		expect(conditionLine({ chosenBy: [] }, t)).toBe('')
		expect(conditionLine({ chosenBy: { x: { nested: true } } }, t)).toBe('')
		expect(conditionLine(null, t)).toBe('')
	})

	it('travels on every term row', () => {
		const [row] = termRows(
			[{ kind: 'statutory', chosenBy: { procedureType: 'uitgebreide' } }],
			t,
		)
		expect(row.condition).toBe(
			'This term applies because procedureType equals uitgebreide',
		)
	})
})
