/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard widgets module: which widgets it builds with the library,
 * what each one reads, and how the widget app is set up.
 */

import { beforeAll, describe, expect, it, vi } from 'vitest'

const registered = vi.hoisted(() => ({ widgets: null, options: null }))

vi.mock('@conduction/nextcloud-vue', () => ({
	registerNcDashboardWidgets: (widgets, options) => {
		registered.widgets = widgets
		registered.options = options
	},
}))
vi.mock('@conduction/nextcloud-vue/css/index.css', () => ({}))
vi.mock('@nextcloud/router', () => ({
	generateFilePath: (app, type, file) => `/apps/${app}/${type}/${file}`,
}))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one, other, count) => (count === 1 ? one : other),
}))
vi.mock('../../src/views/widgets/StartCaseWidget.vue', () => ({
	default: { name: 'StartCaseWidget' },
}))
vi.mock('../../src/pinia.js', () => ({ default: { name: 'pinia' } }))

const byId = (id) => registered.widgets.find((widget) => widget.id === id)

describe('dashboardWidgets module', () => {
	beforeAll(async () => {
		await import('../../src/dashboardWidgetsApp.js')
	})

	it('registers every dossiq widget once, for the dossiq app', () => {
		const ids = registered.widgets.map((widget) => widget.id)

		expect(new Set(ids).size).toBe(ids.length)
		expect(ids).toContain('procest_cases_overview_widget')
		expect(ids).toContain('procest_deadline_alerts_widget')
		expect(ids).toContain('procest_stalled_cases_widget')
		expect(ids[ids.length - 1]).toBe('procest_start_case_widget')
		expect(registered.options.appId).toBe('dossiq')
	})

	it('reads only open cases, ordered by deadline', () => {
		const overview = byId('procest_cases_overview_widget').config

		expect(overview.source).toEqual({
			register: 'dossiq',
			schema: 'case',
			params: {
				isFinalStatus: { ne: true, orNull: true },
				_order: { deadline: 'asc' },
			},
		})
		expect(overview.href).toBe('/apps/dossiq/cases/{id}')
		expect(overview.viewAll).toEqual({ href: '/apps/dossiq/cases' })
	})

	it('selects nearly due and stalled cases by their own windows', () => {
		expect(
			byId('procest_deadline_alerts_widget').config.source.params.deadline,
		).toEqual({ lte: '@today+3d' })
		expect(byId('procest_deadline_alerts_widget').config.due).toEqual({
			field: 'deadline',
			soonWithin: 3,
			todayLabel: 'Due today',
			upcomingLabel: {
				one: '{count} day remaining',
				other: '{count} days remaining',
			},
		})
		// Idle by the case's own lastActivityAt, as the in-app card: OpenRegister's
		// @self.lastUserActivity is empty on every imported case (DqNextcloudDashboard).
		const stalled = byId('procest_stalled_cases_widget').config
		expect(stalled.source.params.lastActivityAt).toEqual({ lt: '@today-7d' })
		expect(stalled.source.params['@self']).toBeUndefined()
		expect(stalled.source.params._extend).toEqual(['calculations'])
		expect(stalled.subtitle).toBe('{daysSinceActivity} days idle')
	})

	it("puts the case number and type, and the task's case and priority, under the title", () => {
		const deadlines = byId('procest_deadline_alerts_widget').config
		expect(deadlines.source.params._extend).toEqual(['caseType'])
		expect(deadlines.meta).toEqual(['#{identifier}', '{caseType.title}'])
		const reminders = byId('procest_task_reminders_widget').config
		expect(reminders.meta).toEqual(['Case {subject.identifier}', '{priority}'])
		expect(reminders.valueLabels.priority).toEqual({
			low: 'Low',
			normal: 'Normal',
			high: 'High',
			urgent: 'Urgent',
		})
	})

	it('registers no widget the server no longer offers, so core finds a panel for every callback', () => {
		const ids = registered.widgets.map((widget) => widget.id)

		expect(ids).not.toContain('procest_overdue_cases_widget')
		expect(ids).not.toContain('procest_my_tasks_widget')
		expect(ids).toEqual([
			'procest_cases_overview_widget',
			'procest_deadline_alerts_widget',
			'procest_stalled_cases_widget',
			'procest_task_reminders_widget',
			'procest_start_case_widget',
		])
	})

	it('mounts the start-case widget as a component', () => {
		expect(byId('procest_start_case_widget')).toEqual({
			id: 'procest_start_case_widget',
			component: { name: 'StartCaseWidget' },
		})
	})

	it('sets the widget app up with pinia and the translation helpers', () => {
		const app = { use: vi.fn(), config: { globalProperties: {} } }

		registered.options.setup(app)

		expect(app.use).toHaveBeenCalledWith({ name: 'pinia' })
		expect(app.config.globalProperties.t('dossiq', 'Open')).toBe('Open')
		expect(app.config.globalProperties.n('dossiq', 'one case', 'cases', 2)).toBe(
			'cases',
		)
	})
})
