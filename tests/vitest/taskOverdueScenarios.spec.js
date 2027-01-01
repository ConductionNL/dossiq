// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

/**
 * A finished task is never overdue, and overdue tasks sort by priority first,
 * then by how long they are overdue.
 *
 * @spec openspec/specs/task-management/spec.md
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { getOverdueText, isOverdue, sortTasks } from '../../src/utils/taskHelpers.js'

describe('overdue tasks', () => {
	beforeEach(() => {
		vi.useFakeTimers()
		vi.setSystemTime(new Date('2026-02-25T10:00:00Z'))
	})
	afterEach(() => {
		vi.useRealTimers()
	})

	it('does not mark a completed task overdue although its due date is past', () => {
		const task = {
			title: 'Intake controle',
			dueDate: '2026-01-15',
			status: 'completed',
			completedDate: '2026-01-14',
		}
		expect(isOverdue(task)).toBe(false)
		expect(getOverdueText(task)).toBeNull()
		expect(isOverdue({ ...task, status: 'active', completedDate: null })).toBe(
			true,
		)
	})

	it.each(['terminated', 'disabled'])('does not mark a %s task overdue although its due date is past', (status) => {
		const task = { title: 'Verouderde controle', dueDate: '2026-01-15', status }

		expect(isOverdue(task)).toBe(false)
		expect(getOverdueText(task)).toBeNull()
		expect(sortTasks([task, { ...task, status: 'active' }]).filter(isOverdue)).toHaveLength(1)
	})

	it('words an active task that is 5 days past its due date as 5 days overdue', () => {
		const task = { title: 'Review documenten', dueDate: '2026-02-20', status: 'active' }

		expect(isOverdue(task)).toBe(true)
		expect(getOverdueText(task)).toBe('5 days overdue')
	})

	it('sorts overdue tasks by priority, then most overdue first', () => {
		const tasks = [
			{
				title: 'Review documenten',
				status: 'active',
				priority: 'high',
				dueDate: '2026-02-20',
			},
			{
				title: 'Verzamel informatie',
				status: 'active',
				priority: 'normal',
				dueDate: '2026-02-23',
			},
			{
				title: 'Controleer bijlagen',
				status: 'active',
				priority: 'urgent',
				dueDate: '2026-02-24',
			},
			{
				title: 'Review nota',
				status: 'active',
				priority: 'high',
				dueDate: '2026-02-22',
			},
		]
		expect(tasks.every(isOverdue)).toBe(true)
		expect(sortTasks(tasks).map((task) => task.title)).toEqual([
			'Controleer bijlagen',
			'Review documenten',
			'Review nota',
			'Verzamel informatie',
		])
	})
})
