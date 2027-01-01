// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboardWidgets entry registers dossiq's widgets with OCA.Dashboard and
 * loads them, with the library and its stylesheet, only when the Dashboard
 * draws one.
 *
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */

import fs from 'fs'
import path from 'path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { DASHBOARD_WIDGET_IDS } from '../../src/dashboardWidgetIds.js'

const ROOT = path.resolve(__dirname, '../..')
const app = vi.hoisted(() => ({ mount: vi.fn(() => true) }))

vi.mock('../../src/dashboardWidgetsApp.js', () => ({
	mountDashboardWidget: app.mount,
}))

describe('dashboardWidgets entry', () => {
	let callbacks

	beforeEach(async () => {
		vi.resetModules()
		app.mount.mockClear()
		callbacks = new Map()
		window.OCA = { Dashboard: { register: (id, cb) => callbacks.set(id, cb) } }
		await import('../../src/dashboardWidgets.js')
	})

	afterEach(() => {
		delete window.OCA
	})

	it('registers every widget id without loading the widgets', () => {
		expect([...callbacks.keys()]).toEqual(DASHBOARD_WIDGET_IDS)
		expect(app.mount).not.toHaveBeenCalled()
	})

	it('loads the widgets and mounts the one the Dashboard draws', async () => {
		const el = document.createElement('div')
		callbacks.get('procest_stalled_cases_widget')(el, {
			widget: { title: 'Stalled' },
		})
		await vi.waitFor(() => expect(app.mount).toHaveBeenCalledTimes(1))
		expect(app.mount).toHaveBeenCalledWith('procest_stalled_cases_widget', {
			el,
			context: { widget: { title: 'Stalled' } },
			version: expect.any(String),
		})
	})

	it('imports nothing from the library, so it does not pull the shared nextcloud-vue chunk', () => {
		const source = fs.readFileSync(
			path.join(ROOT, 'src', 'dashboardWidgets.js'),
			'utf8',
		)
		expect(source).not.toMatch(
			/from '@conduction\/nextcloud-vue|from '@nextcloud\/vue|from 'vue'|from 'pinia'/,
		)
	})

	it('has the PHP widget load only the registrar', () => {
		const php = fs.readFileSync(
			path.join(ROOT, 'lib', 'Dashboard', 'DashboardPageWidget.php'),
			'utf8',
		)
		const load = php.slice(php.indexOf('public function load()'))
		expect(load).toMatch(/-dashboardWidgets-l10nOnDemand'\)/)
		expect(load).not.toMatch(/shared-nc-vue|shared-vendor|'nextcloud-vue'\)/)
	})

	it('names the registrar so core adds no catalogue with it, the same file webpack writes', () => {
		const php = fs.readFileSync(
			path.join(ROOT, 'lib', 'Dashboard', 'DashboardPageWidget.php'),
			'utf8',
		)
		const file = /APP_ID \. '(-dashboardWidgets[^']*)'/.exec(
			php.slice(php.indexOf('public function load()')),
		)[1]
		// Util::addScript adds the app's translations unless the file name holds "l10n".
		expect(file).toContain('l10n')
		const webpack = fs.readFileSync(path.join(ROOT, 'webpack.config.js'), 'utf8')
		expect(webpack).toContain(`filename: appId + '${file}.js'`)
	})
})

describe('dashboardWidgets entry: the catalogue', () => {
	let callbacks
	let entry

	beforeEach(async () => {
		vi.resetModules()
		app.mount.mockClear()
		callbacks = new Map()
		window.OCA = { Dashboard: { register: (id, cb) => callbacks.set(id, cb) } }
		delete window._oc_l10n_registry_translations
		document.head.innerHTML = ''
		document.documentElement.setAttribute('lang', 'nl')
		const own = document.createElement('script')
		own.src =
			'http://localhost/custom_apps/dossiq/js/dossiq-dashboardWidgets-l10nOnDemand.js?v=abc123'
		own.nonce = 'n0nce'
		Object.defineProperty(document, 'currentScript', {
			value: own,
			configurable: true,
		})
		entry = await import('../../src/dashboardWidgets.js')
		Object.defineProperty(document, 'currentScript', {
			value: null,
			configurable: true,
		})
	})

	afterEach(() => {
		delete window.OCA
		delete window._oc_l10n_registry_translations
		document.documentElement.removeAttribute('lang')
	})

	const catalogueTags = () =>
		[...document.head.querySelectorAll('script')].filter((tag) =>
			tag.src.includes('/l10n/'),
		)

	it('reads the catalogue next to its own script, in the page language, with its cache key', () => {
		const own = {
			src: 'http://localhost/custom_apps/dossiq/js/dossiq-dashboardWidgets-l10nOnDemand.js?v=abc123',
		}
		expect(entry.catalogueUrl(own, 'nl')).toBe(
			'http://localhost/custom_apps/dossiq/l10n/nl.js?v=abc123',
		)
		expect(entry.catalogueUrl(own, 'de-DE')).toBe(
			'http://localhost/custom_apps/dossiq/l10n/de_DE.js?v=abc123',
		)
		expect(entry.catalogueUrl(own, '')).toBeNull()
		expect(entry.catalogueUrl(null, 'nl')).toBeNull()
	})

	it('asks no catalogue while no dossiq widget is drawn', () => {
		expect(catalogueTags()).toHaveLength(0)
	})

	it('loads the catalogue once, before the first widget mounts', async () => {
		callbacks.get('procest_stalled_cases_widget')(
			document.createElement('div'),
			{},
		)
		callbacks.get('procest_cases_overview_widget')(
			document.createElement('div'),
			{},
		)
		await vi.waitFor(() => expect(catalogueTags()).toHaveLength(1))
		const tag = catalogueTags()[0]
		expect(tag.src).toBe(
			'http://localhost/custom_apps/dossiq/l10n/nl.js?v=abc123',
		)
		expect(tag.nonce).toBe('n0nce')
		await new Promise((resolve) => setTimeout(resolve, 20))
		expect(app.mount).not.toHaveBeenCalled()
		tag.onload()
		await vi.waitFor(() => expect(app.mount).toHaveBeenCalledTimes(2))
	})

	it('mounts in English when the catalogue does not load', async () => {
		callbacks.get('procest_stalled_cases_widget')(
			document.createElement('div'),
			{},
		)
		await vi.waitFor(() => expect(catalogueTags()).toHaveLength(1))
		catalogueTags()[0].onerror()
		await vi.waitFor(() => expect(app.mount).toHaveBeenCalledTimes(1))
	})

	it('asks no catalogue the page already holds', async () => {
		window._oc_l10n_registry_translations = { dossiq: { Cases: 'Zaken' } }
		callbacks.get('procest_stalled_cases_widget')(
			document.createElement('div'),
			{},
		)
		await vi.waitFor(() => expect(app.mount).toHaveBeenCalledTimes(1))
		expect(catalogueTags()).toHaveLength(0)
	})
})
