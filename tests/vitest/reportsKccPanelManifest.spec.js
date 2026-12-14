/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The KCC report on the reports page (board DqReports) is manifest config
 * over pipelinq's reporting routes, drawn under the report cards. Dossiq
 * counts nothing itself (Ruben, 6 Nov): every figure is read from pipelinq.
 *
 * What fails silently here: a widget reading a dossiq route would show
 * dossiq's own numbers as if they were the KCC's; a section without
 * `requiresApp` draws empty tiles on an install without pipelinq; a layout
 * entry naming a missing widget leaves a hole; and a widget that drops the
 * period sends `from=&to=`, which pipelinq refuses with a 400 the tile shows
 * as a dash.
 *
 * @spec openspec/specs/kcc-klantcontact-integratie/spec.md#requirement-volume-and-sla-reporting-dashboard
 *   (built for pipelinq's change kcc-report-top-occupancy-forecast-export, board DqReports)
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const reports = manifest.pages.find((page) => page.id === 'Reports')
const config = reports.config
const PIPELINQ = '/apps/pipelinq/api/rapportage/'

/**
 * The endpoint a widget reads.
 *
 * @param {object} widget The widget.
 * @return {{url: string, params: object}} The url and params.
 */
function endpointOf(widget) {
	const c = widget.content || {}
	const source = c.source || c.endpointSource || {}
	return { url: String(source.url || ''), params: source.params || {} }
}

describe('the KCC panel on the reports page', () => {
	it('is a widgets section titled as the board, shown only with pipelinq', () => {
		expect(config.widgetsSection.title).toBe('KCC volume and SLA')
		expect(config.widgetsSection.requiresApp).toBe('pipelinq')
		expect(config.widgetsSection.dateRange.enabled).toBe(true)
	})

	it('reads every figure from pipelinq, for the chosen period', () => {
		expect(config.widgets.length).toBeGreaterThanOrEqual(7)
		for (const widget of config.widgets) {
			const { url, params } = endpointOf(widget)
			expect(url.startsWith(PIPELINQ), `${widget.id} reads ${url}`).toBe(true)
			if (!url.endsWith('/forecast')) {
				expect(params.from, widget.id).toBe('@workspace.dateFrom')
				expect(params.to, widget.id).toBe('@workspace.dateTo')
			}
		}
	})

	it('hands the channel and employee filters to the contact report routes', () => {
		const filtered = config.widgets.filter((w) =>
			/top-subjects|occupancy|forecast/.test(endpointOf(w).url),
		)
		expect(filtered).toHaveLength(3)
		for (const widget of filtered) {
			expect(endpointOf(widget).params.channel).toBe('@workspace.channel?')
			expect(endpointOf(widget).params.employee).toBe('@workspace.employee?')
		}
		expect(config.widgetsSection.pageFilters.map((f) => f.key)).toEqual([
			'channel',
			'employee',
		])
	})

	it('exports the report as Excel and PDF through pipelinq', () => {
		const formats = config.widgetsSection.headerActions.map((a) => [
			a.url,
			a.params.format,
			a.download,
		])
		expect(formats).toEqual([
			['/apps/pipelinq/api/rapportage/export', 'xlsx', true],
			['/apps/pipelinq/api/rapportage/export', 'pdf', true],
		])
	})

	it('places only widgets that exist, and lists the tiles in the KPI row', () => {
		const ids = new Set(config.widgets.map((w) => w.id))
		for (const entry of config.layout) {
			expect(ids.has(entry.widgetId), entry.widgetId).toBe(true)
		}
		for (const id of config.widgetsSection.kpiRow) {
			expect(ids.has(id), id).toBe(true)
		}
	})
})
