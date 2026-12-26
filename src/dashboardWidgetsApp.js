/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * dossiq's Nextcloud Dashboard widgets, built from configuration with the
 * library's registrar. This module is the async half of the dashboardWidgets
 * entry: it loads (with the library chunk and its stylesheet) only when the
 * Dashboard shows a dossiq widget, not on every Dashboard load. Each signal is a filter OpenRegister runs, not a
 * list the browser computes from a thousand cases.
 *
 * The ids are FROZEN at the old `procest_*` prefix: Nextcloud's Dashboard app
 * stores each user's chosen widgets by id (see CasesOverviewWidget::getId()).
 * Register only ids a PHP widget in DashboardWidgetList still offers: core's
 * Dashboard throws in rerenderPanels for a callback without a panel. The
 * overdue-cases and my-tasks widgets became the server-rendered "My work"
 * widget (dossiq_my_open_work_widget), which needs no browser registration.
 *
 * A case is open while `isFinalStatus` is not true; `orNull` keeps a case
 * whose flag was never written. A case is stalled when no person has written
 * it for seven days: `@self.lastUserActivity` is stamped only on a person's
 * write, and `orNull` keeps a case nobody has written since it was added.
 * Both need the OpenRegister release that adds `orNull` and that field.
 *
 * @spec openspec/specs/signalering-widgets/spec.md
 */

import { registerNcDashboardWidgets } from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateFilePath } from '@nextcloud/router'
import StartCaseWidget from './views/widgets/StartCaseWidget.vue'
import pinia from './pinia.js'

const OPEN = { isFinalStatus: { ne: true, orNull: true } }
const CASE_HREF = '/apps/dossiq/cases/{id}'
const CASES = { href: '/apps/dossiq/cases' }
const TASK_HREF = '/apps/dossiq/tasks/{uuid}'
const TASKS = { href: '/apps/dossiq/tasks' }
const MY_TASKS = {
	url: '/apps/openregister/api/flow-tasks',
	responsePath: 'results',
}
// A date still to come reads as the days left, as the widgets always said it.
const DUE = {
	todayLabel: 'Due today',
	upcomingLabel: { one: '{count} day remaining', other: '{count} days remaining' },
}

/** The widgets' mount callbacks, by widget id. */
const mounts = new Map()

registerNcDashboardWidgets(
	[
		{
			id: 'procest_cases_overview_widget',
			config: {
				source: {
					register: 'dossiq',
					schema: 'case',
					params: { ...OPEN, _order: { deadline: 'asc' } },
				},
				subtitle: '#{identifier}',
				href: CASE_HREF,
				viewAll: CASES,
				emptyText: 'No cases found',
			},
		},
		{
			id: 'procest_deadline_alerts_widget',
			config: {
				// Board DqNextcloudDashboard: "number · case type" under the title; the
				// case type is extended so its title reads, not its uuid.
				source: {
					register: 'dossiq',
					schema: 'case',
					params: {
						...OPEN,
						deadline: { lte: '@today+3d' },
						_extend: ['caseType'],
						_order: { deadline: 'asc' },
					},
				},
				limit: 10,
				meta: ['#{identifier}', '{caseType.title}'],
				// DASH-V1-001b: overdue (deadline ascending, so the most overdue first)
				// reads red, today and the next three days amber; each also in words.
				due: { field: 'deadline', ...DUE, soonWithin: 3 },
				href: CASE_HREF,
				viewAll: CASES,
				emptyText: 'No deadline alerts',
			},
		},
		{
			id: 'procest_stalled_cases_widget',
			config: {
				// Idle by `lastActivityAt`, the moment someone last worked on the case, as
				// the in-app Stalled cases card reads it (menu-layout.simple.json), with
				// the register's virtual `daysSinceActivity` as the count. Not
				// `@self.lastUserActivity`: OpenRegister leaves it empty on every case an
				// import or an example set wrote, so the widget listed any such case with
				// a dash for its idle time (board DqNextcloudDashboard draws "31 dagen stil").
				source: {
					register: 'dossiq',
					schema: 'case',
					params: {
						...OPEN,
						lastActivityAt: { lt: '@today-7d' },
						_extend: ['calculations'],
						_order: { lastActivityAt: 'asc' },
					},
				},
				limit: 5,
				subtitle: '{daysSinceActivity} days idle',
				href: CASE_HREF,
				viewAll: CASES,
				emptyText: 'All cases active',
			},
		},
		{
			id: 'procest_task_reminders_widget',
			config: {
				source: {
					...MY_TASKS,
					params: {
						scope: 'assigned',
						isTerminal: 'false',
						dueBefore: '@today+3d',
						sort: 'due',
					},
				},
				limit: 10,
				// Board DqNextcloudDashboard: "zaak N · priority" under the title.
				meta: ['Case {subject.identifier}', '{priority}'],
				valueLabels: {
					priority: {
						low: 'Low',
						normal: 'Normal',
						high: 'High',
						urgent: 'Urgent',
					},
				},
				due: { field: 'dueAt', ...DUE },
				href: TASK_HREF,
				viewAll: TASKS,
				emptyText: 'No task reminders',
			},
		},
		{ id: 'procest_start_case_widget', component: StartCaseWidget },
	],
	{
		appId: 'dossiq',
		dashboard: { register: (id, mount) => mounts.set(id, mount) },
		setup(app) {
			app.use(pinia)
			app.config.globalProperties.t = t
			app.config.globalProperties.n = n
		},
	},
)

/**
 * Link the library stylesheet (css/nextcloud-vue.css, copied there by the
 * build) once, before the first widget mounts.
 *
 * @param {string} version The `v` cache key the entry script was served with.
 * @return {void}
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */
function linkLibraryStylesheet(version) {
	const href =
		generateFilePath('dossiq', 'css', 'nextcloud-vue.css')
		+ (version ? '?v=' + encodeURIComponent(version) : '')
	if (
		document.querySelector('link[data-dossiq-library-css]')
		|| document.querySelector('link[href*="/dossiq/css/nextcloud-vue.css"]')
	) {
		return
	}
	const link = document.createElement('link')
	link.rel = 'stylesheet'
	link.href = href
	link.dataset.dossiqLibraryCss = ''
	document.head.appendChild(link)
}

/**
 * Mount one dossiq widget into the panel the Dashboard gave it.
 *
 * @param {string} id The widget id.
 * @param {{el: HTMLElement, context?: object, version?: string}} panel The panel's content
 *   element, the Dashboard's callback context (`{ widget }`), and the `v` cache key for the
 *   stylesheet link.
 * @return {boolean} Whether a widget with that id was mounted.
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */
export function mountDashboardWidget(id, panel) {
	const mount = mounts.get(id)
	if (!mount) {
		return false
	}
	linkLibraryStylesheet(panel.version ?? '')
	mount(panel.el, panel.context ?? {})
	return true
}

/** The widget ids this module mounts, in registration order. */
export const mountedWidgetIds = [...mounts.keys()]
