/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The ids of dossiq's browser-rendered Nextcloud Dashboard widgets. FROZEN at
 * the old `procest_*` prefix (see dashboardWidgetsApp.js). Kept apart so the
 * dashboardWidgets entry can register them without loading the widgets.
 *
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */

export const DASHBOARD_WIDGET_IDS = [
	'procest_cases_overview_widget',
	'procest_deadline_alerts_widget',
	'procest_stalled_cases_widget',
	'procest_task_reminders_widget',
	'procest_start_case_widget',
]
