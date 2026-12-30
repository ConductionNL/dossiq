// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The async dashboard widgets module mounts a widget by id and links the
 * library stylesheet once, before the first mount.
 *
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */

import { beforeAll, describe, expect, it, vi } from 'vitest'
import { DASHBOARD_WIDGET_IDS } from '../../src/dashboardWidgetIds.js'

const seen = vi.hoisted(() => ({ dashboard: null, mounted: [], configs: {} }))

vi.mock('@conduction/nextcloud-vue', () => ({
	registerNcDashboardWidgets: (widgets, options) => {
		seen.dashboard = options.dashboard
		for (const widget of widgets) {
			seen.configs[widget.id] = widget.config
			options.dashboard.register(widget.id, (el) =>
				seen.mounted.push([widget.id, el]),
			)
		}
	},
}))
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

let module

describe('dashboard widgets module', () => {
	beforeAll(async () => {
		module = await import('../../src/dashboardWidgetsApp.js')
	})

	it('builds exactly the widgets the entry registers', () => {
		expect(module.mountedWidgetIds).toEqual(DASHBOARD_WIDGET_IDS)
	})

	it('keeps the widgets off OCA.Dashboard (the entry registers them)', () => {
		expect(seen.dashboard).not.toBe(window.OCA && window.OCA.Dashboard)
	})

	it('links the stylesheet once and mounts the widget', () => {
		const a = document.createElement('div')
		const b = document.createElement('div')
		expect(
			module.mountDashboardWidget('procest_cases_overview_widget', {
				el: a,
				context: {},
				version: 'abc',
			}),
		).toBe(true)
		expect(
			module.mountDashboardWidget('procest_start_case_widget', {
				el: b,
				context: {},
				version: 'abc',
			}),
		).toBe(true)
		const links = document.querySelectorAll('link[rel="stylesheet"]')
		expect(links).toHaveLength(1)
		expect(links[0].getAttribute('href')).toBe(
			'/apps/dossiq/css/nextcloud-vue.css?v=abc',
		)
		expect(seen.mounted).toEqual([
			['procest_cases_overview_widget', a],
			['procest_start_case_widget', b],
		])
	})

	it('draws deadline signals due within three days in the warning colour (DASH-V1-001b)', () => {
		const config = seen.configs.procest_deadline_alerts_widget
		expect(config.due).toMatchObject({ field: 'deadline', soonWithin: 3 })
		expect(config.source.params._order).toEqual({ deadline: 'asc' })
	})

	it('lists the five most stalled open cases on the Stalled Cases widget', () => {
		const config = seen.configs.procest_stalled_cases_widget
		expect(config.limit).toBe(5)
		expect(config.source.params._order).toEqual({ lastActivityAt: 'asc' })
		expect(config.source.params.lastActivityAt).toEqual({ lt: '@today-7d' })
		expect(config.source.params.isFinalStatus).toEqual({ ne: true, orNull: true })
		expect(config.subtitle).toBe('{daysSinceActivity} days idle')
		expect(config.emptyText).toBe('All cases active')
	})

	it('mounts nothing for an unknown id', () => {
		expect(
			module.mountDashboardWidget('nope', {
				el: document.createElement('div'),
			}),
		).toBe(false)
	})
})
