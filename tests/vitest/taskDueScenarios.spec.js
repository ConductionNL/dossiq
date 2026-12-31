// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

/**
 * A task due today is flagged, and the task list sorts by priority before due date.
 *
 * @spec openspec/specs/task-management/spec.md
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { isDueToday, sortTasks } from '../../src/utils/taskHelpers.js'

describe('due today and priority order', () => {
	beforeEach(() => {
		vi.useFakeTimers()
		vi.setSystemTime(new Date(2026, 1, 25, 10, 0))
	})
	afterEach(() => {
		vi.useRealTimers()
	})

	it('flags an active task due today, and no other day or finished task', () => {
		const dueToday = { title: 'Beoordeel constructie', status: 'active', dueDate: new Date(2026, 1, 25, 17, 0).toISOString() }

		expect(isDueToday(dueToday)).toBe(true)
		expect(isDueToday({ ...dueToday, dueDate: new Date(2026, 1, 26, 9, 0).toISOString() })).toBe(false)
		expect(isDueToday({ ...dueToday, dueDate: new Date(2026, 1, 24, 9, 0).toISOString() })).toBe(false)
		expect(isDueToday({ ...dueToday, status: 'completed' })).toBe(false)
		expect(isDueToday({ title: 'No date', status: 'active' })).toBe(false)
	})

	it('orders active tasks by priority before due date', () => {
		const tasks = [
			{ title: 'Verzamel info', status: 'active', priority: 'normal', dueDate: '2026-02-28' },
			{ title: 'Review documenten', status: 'active', priority: 'high', dueDate: '2026-02-26' },
			{ title: 'Draft besluit', status: 'active', priority: 'urgent', dueDate: '2026-03-05' },
		]

		expect(sortTasks(tasks).map((task) => task.title)).toEqual([
			'Draft besluit',
			'Review documenten',
			'Verzamel info',
		])
	})
})
