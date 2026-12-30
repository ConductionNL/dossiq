// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

/**
 * A deadline of today reads as 0 days left and not overdue on every surface
 * that counts days: the countdown helper, the case helpers, the case list's
 * countdown, the dashboard's work items and the terms panel's sentence.
 *
 * @spec openspec/specs/my-work/spec.md#requirement-one-front-end-helper-decides-days-left-and-overdue-req-ote-07
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
	formatDeadlineCountdown,
	getDaysRemaining,
	isCaseDueToday,
	isCaseOverdue,
} from '../../src/utils/caseHelpers.js'
import { daysLeftSentence } from '../../src/utils/caseTerms.js'
import { getMyWorkItems } from '../../src/utils/dashboardHelpers.js'
import { daysUntilDeadline, isOverdue } from '../../src/utils/deadlineCountdown.js'

const TODAY = '2026-10-07'

beforeEach(() => {
	vi.useFakeTimers()
	vi.setSystemTime(new Date(2026, 9, 7, 16, 45))
})

afterEach(() => {
	vi.useRealTimers()
})

describe('a deadline of today on every surface', () => {
	it('is 0 days left and not overdue in the countdown helper', () => {
		expect(daysUntilDeadline(TODAY)).toBe(0)
		expect(isOverdue(TODAY)).toBe(false)
	})

	it('is 0 days left, due today and not overdue in the case helpers', () => {
		const caseObj = { deadline: TODAY }
		expect(getDaysRemaining(TODAY)).toBe(0)
		expect(isCaseDueToday(caseObj)).toBe(true)
		expect(isCaseOverdue(caseObj)).toBe(false)
	})

	it('reads Due today, not overdue, in the case list countdown', () => {
		expect(formatDeadlineCountdown({ deadline: TODAY })).toEqual({
			text: 'Due today',
			style: 'deadline--today',
		})
	})

	it('is not overdue on the dashboard, for a case and for a task', () => {
		const items = getMyWorkItems(
			{
				cases: [{ id: 'c1', title: 'Dakkapel', deadline: TODAY }],
				tasks: [
					{ id: 't1', title: 'Bellen', dueDate: TODAY, status: 'open' },
				],
			},
			5,
		)
		expect(items).toHaveLength(2)
		for (const item of items) {
			expect(item.isOverdue, item.type).toBe(false)
		}
	})

	it('reads Due today in the terms panel for a term with 0 days left', () => {
		const t = (_app, text) => text
		expect(
			daysLeftSentence({ endDate: TODAY, daysLeft: 0, overdue: false }, t),
		).toBe('Due today')
	})
})
