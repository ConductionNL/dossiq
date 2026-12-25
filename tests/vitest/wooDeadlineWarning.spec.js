// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * How a WOO case's statutory term reads as the day of its deadline nears:
 * the row turns to the warning colour at the presentation threshold, turns
 * overdue only when the server says so, and counts down to the extended end
 * after a verdaging.
 *
 * @spec openspec/specs/woo-case-type/spec.md
 */

import { describe, expect, it } from 'vitest'
import { daysLeftSentence, termTone } from '../../src/utils/caseTerms.js'

/**
 * A `t(app, text, vars)` that returns the source text.
 *
 * @param {string} app The app id.
 * @param {string} text The source string.
 * @return {string} The text.
 */
const plain = (app, text) => text

describe('a WOO case term as its deadline nears', () => {
	const woo = (daysLeft, extra = {}) => ({
		kind: 'statutory',
		endDate: '2026-04-13',
		daysLeft,
		...extra,
	})

	it('reads on time two weeks out, due soon at five days, overdue only once the server says so', () => {
		expect(termTone(woo(14))).toBe('ontime')
		expect(termTone(woo(7))).toBe('ontime')
		expect(termTone(woo(5))).toBe('soon')
		expect(termTone(woo(0))).toBe('soon')
		expect(termTone(woo(-1, { overdue: true }))).toBe('overdue')
	})

	it('words the day of the deadline as due today and the day after as one day over', () => {
		expect(daysLeftSentence(woo(0), plain)).toBe('Due today')
		expect(daysLeftSentence(woo(-1, { overdue: true }), plain)).toBe(
			'1 day over',
		)
	})

	it('counts down to the extended end, not the original one, once the case was extended', () => {
		const extended = {
			kind: 'statutory',
			endDate: '2026-04-27',
			daysLeft: 14,
			countExtensions: 1,
		}
		expect(termTone(extended)).toBe('ontime')
		expect(daysLeftSentence(extended, plain)).toBe('14 days left')
		expect(termTone({ ...extended, daysLeft: 5 })).toBe('soon')
	})
})
