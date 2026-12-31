/**
 * Task API wrapper for fetching CalDAV tasks via OpenRegister's convenience API.
 *
 * Uses the per-object endpoint: GET /apps/openregister/api/objects/{register}/{schema}/{id}/tasks
 * Since there is no register-level endpoint, we fetch user's cases first,
 * then batch-fetch tasks per case (DD-01 fallback strategy).
 */

import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { useObjectStore } from '../store/modules/object.js'

/**
 * Build standard headers for OpenRegister API calls.
 *
 * @return {object} Headers object with requesttoken
 */
function getHeaders() {
	return {
		'Content-Type': 'application/json',
		requesttoken: OC.requestToken,
		'OCS-APIREQUEST': 'true',
	}
}

/**
 * The app priority per range of iCalendar priorities, as `[min, max, priority]`.
 */
const PRIORITY_RANGES = [
	[1, 3, 'urgent'],
	[4, 4, 'high'],
	[5, 6, 'normal'],
	[7, 9, 'low'],
]

/**
 * Map iCalendar priority (0-9) to app priority string.
 * 1-3 → 'urgent', 4 → 'high', 5-6 → 'normal', 7-9 → 'low', 0 → 'normal'
 *
 * @param {number} icalPriority iCalendar priority value (0-9)
 * @return {string} App priority: 'urgent' | 'high' | 'normal' | 'low'
 */
function mapCalDavPriority(icalPriority) {
	const p = Number(icalPriority) || 0
	const range = PRIORITY_RANGES.find(([min, max]) => p >= min && p <= max)
	return range ? range[2] : 'normal'
}

/**
 * Normalize a CalDAV task JSON object (from OpenRegister tasks API) to the
 * standard work item shape used by dashboardHelpers.
 *
 * @param {object} task CalDAV task object from API
 * @return {object} Normalized work item
 * @spec openspec/specs/task-management/spec.md
 */
export function normalizeCalDavTask(task) {
	return {
		type: 'task',
		...taskIdentity(task),
		...taskTiming(task),
		priority: mapCalDavPriority(task.priority),
		status: task.status || 'needs-action',
	}
}

/**
 * Which task this is, and the object it belongs to.
 *
 * @param {object} task CalDAV task object from API
 * @return {object} The id, calendar, uri, title, reference and object fields.
 */
function taskIdentity(task) {
	return {
		id: task.uid || task.id,
		calendarId: orNull(task.calendarId),
		taskUri: orNull(task.id),
		title: task.summary || '—',
		reference: objectReference(task.objectUuid),
		objectUuid: orNull(task.objectUuid),
	}
}

/**
 * A task field as read from CalDAV, or null when it is empty.
 *
 * @param {string|null|undefined} value The field's value.
 * @return {string|null} The value, or null when it is empty.
 */
function orNull(value) {
	return value || null
}

/**
 * The statuses of a task that is no longer open.
 */
const TERMINAL_STATUSES = ['completed', 'cancelled']

/**
 * When the task is due, how many days it has left, and whether it is done.
 * A finished or cancelled task says nothing about its days.
 *
 * @param {object} task CalDAV task object from API
 * @return {{deadline: string|null, daysText: string, isOverdue: boolean, isCompleted: boolean}} The timing fields.
 */
function taskTiming(task) {
	const due = orNull(task.due)
	const diffDays = daysLeft(due, task.status)
	const isOverdue = diffDays !== null && diffDays < 0

	return {
		deadline: due,
		daysText: diffDays === null ? '—' : daysText(diffDays),
		isOverdue,
		isCompleted: task.status === 'completed',
	}
}

/**
 * The whole days an open task has left; null for a finished or cancelled
 * task, or one without a due date.
 *
 * @param {string|null} due The due date.
 * @param {string|undefined} status The task's CalDAV status.
 * @return {number|null} The days, negative when it has passed.
 */
function daysLeft(due, status) {
	if (!due || TERMINAL_STATUSES.includes(status)) {
		return null
	}
	return daysUntil(due)
}

/**
 * The line naming the object a task belongs to, '' without one.
 *
 * @param {string|undefined} objectUuid The object's uuid.
 * @return {string} The reference.
 */
function objectReference(objectUuid) {
	return objectUuid ? `Object: ${objectUuid}` : ''
}

/**
 * Whole days from today to a due date, negative when it has passed.
 *
 * @param {string} due The due date.
 * @return {number} The days.
 */
function daysUntil(due) {
	const dueDate = new Date(due)
	const today = new Date()
	today.setHours(0, 0, 0, 0)
	dueDate.setHours(0, 0, 0, 0)
	return Math.floor((dueDate - today) / (1000 * 60 * 60 * 24))
}

/**
 * How many days a task has left, in words.
 *
 * @param {number} diffDays The days left, negative when overdue.
 * @return {string} The text.
 */
function daysText(diffDays) {
	if (diffDays < 0) {
		const absDays = Math.abs(diffDays)
		return absDays === 1
			? t('dossiq', '1 day overdue')
			: t('dossiq', '{days} days overdue', { days: absDays })
	}
	if (diffDays === 0) {
		return t('dossiq', 'Due today')
	}
	return n('dossiq', '{days} day', '{days} days', diffDays, { days: diffDays })
}

/**
 * Fetch CalDAV tasks for a specific OpenRegister object.
 *
 * @param {{register: string|number, schema: string|number}} type The object's register and schema.
 * @param {string} objectId The object UUID
 * @return {Promise<object[]>} Array of normalized task work items
 * @spec openspec/specs/task-management/spec.md
 */
export async function fetchTasksForObject({ register, schema }, objectId) {
	const url = `/apps/openregister/api/objects/${register}/${schema}/${objectId}/tasks`

	try {
		const response = await fetch(url, { headers: getHeaders() })
		return await tasksOfResponse(response, objectId)
	} catch (error) {
		console.warn('Error fetching tasks for object:', objectId, error)
		return []
	}
}

/**
 * The normalized tasks of one object's task response: none on a refusal,
 * with a warning unless the object simply has no task list (404).
 *
 * @param {Response} response The fetch response.
 * @param {string} objectId The object UUID, for the warning.
 * @return {Promise<object[]>} The tasks.
 */
async function tasksOfResponse(response, objectId) {
	if (!response.ok) {
		if (response.status !== 404) {
			console.warn(
				`Failed to fetch tasks for object ${objectId}: ${response.status}`,
			)
		}
		return []
	}
	const data = await response.json()
	const tasks = data.results || data || []
	return tasks.map(normalizeCalDavTask)
}

/**
 * Fetch all CalDAV tasks linked to the Dossiq register by fetching tasks
 * for each of the user's assigned cases.
 *
 * Strategy (DD-01 fallback): Fetch user's cases first, then batch-fetch
 * tasks per case. Limits to 20 most recent cases for performance.
 *
 * @param {object[]} cases Array of case objects (must have id property)
 * @return {Promise<object[]>} Array of normalized task work items
 * @spec openspec/specs/task-management/spec.md
 */
export async function fetchTasksForCases(cases) {
	const objectStore = useObjectStore()
	const caseConfig = objectStore.objectTypeRegistry.case
	if (!caseConfig) {
		console.warn('Case object type not registered')
		return []
	}

	const casesToFetch = cases.slice(0, 20)

	const taskPromises = casesToFetch.map((c) =>
		fetchTasksForObject(caseConfig, c.id),
	)

	const results = await Promise.allSettled(taskPromises)

	return fulfilledTasks(results)
}

/**
 * The tasks of every per-case fetch that came back with a list, in order.
 *
 * @param {PromiseSettledResult<object[]>[]} results The settled fetches.
 * @return {object[]} The tasks.
 */
function fulfilledTasks(results) {
	const allTasks = []
	for (const result of results) {
		if (result.status === 'fulfilled' && Array.isArray(result.value)) {
			allTasks.push(...result.value)
		}
	}
	return allTasks
}
