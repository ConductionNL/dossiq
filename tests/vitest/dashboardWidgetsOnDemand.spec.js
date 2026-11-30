// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboardWidgets entry registers dossiq's widgets with OCA.Dashboard and
 * loads them, with the library and its stylesheet, only when the Dashboard
 * draws one.
 *
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
import fs from 'fs'
import path from 'path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { DASHBOARD_WIDGET_IDS } from '../../src/dashboardWidgetIds.js'

const ROOT = path.resolve(__dirname, '../..')
const app = vi.hoisted(() => ({ mount: vi.fn(() => true) }))

vi.mock('../../src/dashboardWidgetsApp.js', () => ({ mountDashboardWidget: app.mount }))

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
		callbacks.get('procest_stalled_cases_widget')(el, { widget: { title: 'Stalled' } })
		await vi.waitFor(() => expect(app.mount).toHaveBeenCalledTimes(1))
		expect(app.mount).toHaveBeenCalledWith('procest_stalled_cases_widget', el, { widget: { title: 'Stalled' } }, expect.any(String))
	})

	it('imports nothing from the library, so it does not pull the shared nextcloud-vue chunk', () => {
		const source = fs.readFileSync(path.join(ROOT, 'src', 'dashboardWidgets.js'), 'utf8')
		expect(source).not.toMatch(/from '@conduction\/nextcloud-vue|from '@nextcloud\/vue|from 'vue'|from 'pinia'/)
	})

	it('has the PHP widget load only the registrar', () => {
		const php = fs.readFileSync(path.join(ROOT, 'lib', 'Dashboard', 'DashboardPageWidget.php'), 'utf8')
		const load = php.slice(php.indexOf('public function load()'))
		expect(load).toMatch(/-dashboardWidgets'\)/)
		expect(load).not.toMatch(/shared-nc-vue|shared-vendor|'nextcloud-vue'\)/)
	})
})
