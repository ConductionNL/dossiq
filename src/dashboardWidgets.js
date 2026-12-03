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
let translations = null

/**
 * The URL of dossiq's catalogue in the page's language, next to this script
 * (`apps/dossiq/l10n/<lang>.js`), or null when the page names no language.
 *
 * @param {HTMLScriptElement|null} script This entry's script element.
 * @param {string} lang The page's language (`<html lang>`, `nl` or `de-DE`).
 * @return {string|null} The URL.
 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
export function catalogueUrl(script, lang) {
	if (!script || !script.src || !lang) {
		return null
	}
	try {
		const url = new URL(`../l10n/${lang.replace(/-/g, '_')}.js`, script.src)
		if (version) {
			url.searchParams.set('v', version)
		}
		return url.toString()
	} catch {
		return null
	}
}

/**
 * Load dossiq's catalogue once, unless the page already holds it. A
 * catalogue that does not load leaves the widgets in English.
 *
 * @return {Promise<void>} Settles when the catalogue is in, or failed.
 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
export function loadTranslations() {
	if (translations === null) {
		translations = new Promise((resolve) => {
			const registry = window._oc_l10n_registry_translations
			const src = catalogueUrl(ownScript, document.documentElement.getAttribute('lang') || '')
			if ((registry && registry.dossiq) || src === null) {
				resolve()
				return
			}
			const tag = document.createElement('script')
			tag.src = src
			if (ownScript && ownScript.nonce) {
				tag.nonce = ownScript.nonce
			}
			tag.onload = () => resolve()
			tag.onerror = () => resolve()
			document.head.appendChild(tag)
		})
	}
	return translations
}

/**
 * Load the widgets module once, with dossiq's catalogue.
 *
 * @return {Promise<object>} The module.
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */
function loadWidgets() {
	if (widgets === null) {
		const module = import(/* webpackChunkName: "dashboard-widgets-app" */ './dashboardWidgetsApp.js')
		widgets = Promise.all([module, loadTranslations()]).then(([loaded]) => loaded)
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
