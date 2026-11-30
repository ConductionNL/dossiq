/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The dashboardWidgets entry. Nextcloud's Dashboard runs every enabled
 * widget's load() on every Dashboard page, whether the user shows that widget
 * or not, so this entry only registers each dossiq widget with
 * OCA.Dashboard. The widgets themselves (dashboardWidgetsApp.js, with the
 * nextcloud-vue chunk and stylesheet) load on the first dossiq widget the
 * Dashboard actually draws. It imports nothing from the library on purpose:
 * one import would make this entry load the whole shared nextcloud-vue chunk.
 *
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */

import { DASHBOARD_WIDGET_IDS } from './dashboardWidgetIds.js'

// The cache key this script was served with, reused for the stylesheet link.
const version = (() => {
	try {
		return new URL(document.currentScript.src).searchParams.get('v') || ''
	} catch {
		return ''
	}
})()

let widgets = null

/**
 * Load the widgets module once.
 *
 * @return {Promise<object>} The module.
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
function loadWidgets() {
	if (widgets === null) {
		widgets = import(/* webpackChunkName: "dashboard-widgets-app" */ './dashboardWidgetsApp.js')
	}
	return widgets
}

const dashboard = (typeof window !== 'undefined' && window.OCA && window.OCA.Dashboard) || null
if (dashboard && typeof dashboard.register === 'function') {
	for (const id of DASHBOARD_WIDGET_IDS) {
		dashboard.register(id, (el, context) => {
			loadWidgets()
				.then((module) => module.mountDashboardWidget(id, el, context, version))
				.catch((error) => {
					// eslint-disable-next-line no-console
					console.error('[dossiq] dashboard widget failed to load', id, error)
				})
		})
	}
}
