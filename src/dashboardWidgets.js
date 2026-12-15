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
 * The PHP widget adds this entry under a file name holding "l10n", which is
 * Nextcloud's own rule for leaving out the app's translations (Util::addScript
 * otherwise adds dossiq's whole catalogue, 1.4 MB in Dutch, to every
 * Dashboard). The catalogue loads here, with the widgets, before the first
 * dossiq widget is drawn.
 *
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */

import { DASHBOARD_WIDGET_IDS } from './dashboardWidgetIds.js'
import { onDemandCatalogue } from './l10nOnDemand.js'

// The cache key this script was served with, reused for the stylesheet link.
const version = (() => {
	try {
		return new URL(document.currentScript.src).searchParams.get('v') || ''
	} catch {
		return ''
	}
})()

// Where this script was served from, and its CSP nonce, for the catalogue.
const ownScript = (typeof document !== 'undefined' && document.currentScript) || null

let widgets = null

export { catalogueUrl } from './l10nOnDemand.js'

/**
 * Load dossiq's catalogue once, unless the page already holds it.
 *
 * @type {() => Promise<void>}
 */
export const loadTranslations = onDemandCatalogue('dossiq', ownScript)

/**
 * Load the widgets module once, with dossiq's catalogue.
 *
 * @return {Promise<object>} The module.
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */
function loadWidgets() {
	if (widgets === null) {
		const module = import(
			/* webpackChunkName: "dashboard-widgets-app" */ './dashboardWidgetsApp.js'
		)
		widgets = Promise.all([module, loadTranslations()]).then(
			([loaded]) => loaded,
		)
	}
	return widgets
}

const dashboard =
	(typeof window !== 'undefined' && window.OCA && window.OCA.Dashboard) || null
if (dashboard && typeof dashboard.register === 'function') {
	for (const id of DASHBOARD_WIDGET_IDS) {
		dashboard.register(id, (el, context) => {
			loadWidgets()
				.then((module) =>
					module.mountDashboardWidget(id, el, context, version),
				)
				.catch((error) => {
					// eslint-disable-next-line no-console
					console.error(
						'[dossiq] dashboard widget failed to load',
						id,
						error,
					)
				})
		})
	}
}
