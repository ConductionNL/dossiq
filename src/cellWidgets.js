// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * The app's own cell widgets, by the id a manifest column names in `widget`.
 * main.js hands this map to CnAppRoot (`cellWidgets`), which provides it to
 * every CnDataTable as `cnCellWidgets`. A widget receives
 * `{ value, row, property, formatted, ...widgetProps }`.
 *
 * @spec openspec/specs/case-management/spec.md#req-cm-05-quick-status-change-from-list
 */

import { defineAsyncComponent } from 'vue'

export default {
	// The Cases list's Status cell with the quick status change (REQ-CM-05).
	'case-status-quick': defineAsyncComponent(
		() => import('./components/case/CaseStatusQuickChange.vue'),
	),
}
