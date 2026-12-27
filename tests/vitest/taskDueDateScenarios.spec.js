// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

/**
 * The due date scenarios of task-management: an overdue task says how long it
 * is overdue, a task due today is flagged, and a finished task is neither.
 *
 * @spec openspec/specs/task-management/spec.md
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { getOverdueText, isDueToday, isOverdue } from '../../src/utils/taskHelpers.js'

describe('task due dates', () => {
	beforeEach(() => {
		vi.useFakeTimers()
		vi.setSystemTime(new Date(2026, 1, 25, 10, 0, 0))
	})
	afterEach(() => {
		vi.useRealTimers()
	})

	it('marks an active task overdue and says how many days (Overdue task highlighting)', () => {
		const task = { title: 'Review documenten', status: 'active', dueDate: new Date(2026, 1, 20, 17, 0, 0).toISOString() }

		expect(isOverdue(task)).toBe(true)
		expect(getOverdueText(task)).toBe('5 days overdue')
		expect(getOverdueText({ ...task, dueDate: new Date(2026, 1, 24, 9, 0, 0).toISOString() })).toBe('1 day overdue')
	})

	it('does not call a task overdue on the day it is due', () => {
		const task = { status: 'active', dueDate: new Date(2026, 1, 25, 8, 0, 0).toISOString() }

		expect(isOverdue(task)).toBe(false)
		expect(getOverdueText(task)).toBeNull()
	})

	it('flags an active task due today and nothing else (Task due today indicator)', () => {
		const today = new Date(2026, 1, 25, 15, 0, 0).toISOString()

		expect(isDueToday({ title: 'Beoordeel constructie', status: 'active', dueDate: today })).toBe(true)
		expect(isDueToday({ status: 'active', dueDate: new Date(2026, 1, 26, 15, 0, 0).toISOString() })).toBe(false)
		expect(isDueToday({ status: 'active', dueDate: new Date(2026, 1, 24, 15, 0, 0).toISOString() })).toBe(false)
		expect(isDueToday({ status: 'active' })).toBe(false)
		expect(isDueToday({ status: 'completed', dueDate: today })).toBe(false)
	})
})
