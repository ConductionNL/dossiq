/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Three specs and the pages they describe agree: the full-grid rule of the
 * analytics dashboards, the Linked card of the case page, the catalogue's
 * entries under Advanced and the case plan cell.
 *
 * @spec openspec/specs/analytics-dashboard-surface/spec.md
 * @spec openspec/specs/case-linked-card/spec.md
 * @spec openspec/specs/catalogue/spec.md
 * @spec openspec/specs/case-plan-read/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const catalogue = JSON.parse(
	fs.readFileSync(
		path.join(ROOT, 'src', 'manifest.d', '64-catalogue.json'),
		'utf8',
	),
)
const routes = fs.readFileSync(
	path.join(ROOT, 'src', 'utils', 'manifestRoutes.js'),
	'utf8',
)

const LIBRARY_WIDGET_TYPES = ['work-queue']

/**
 * Every widget of a page by id.
 *
 * @param {object} page A manifest page.
 * @return {object} The widgets keyed by id.
 */
function widgetsById(page) {
	return Object.fromEntries(
		(page.config.widgets || []).map((widget) => [widget.id, widget]),
	)
}

describe('analytics-dashboard-surface: no widget occupies the entire grid alone', () => {
	const dashboards = manifest.pages.filter(
		(page) => page.type === 'dashboard' && page.config?.layout,
	)

	it('finds the dashboard pages', () => {
		expect(dashboards.length).toBeGreaterThan(0)
	})

	it('allows a single full-grid entry only for a library widget', () => {
		const offenders = []
		for (const page of dashboards) {
			const layout = page.config.layout
			if (layout.length !== 1) {
				continue
			}
			const [entry] = layout
			if (entry.gridWidth !== 12 || entry.gridHeight !== 12) {
				continue
			}
			const widget = widgetsById(page)[entry.widgetId]
			if (!widget || !LIBRARY_WIDGET_TYPES.includes(widget.type)) {
				offenders.push(page.id)
			}
		}
		expect(offenders).toEqual([])
	})

	it('keeps the personal queue as the one library widget on its page', () => {
		const page = manifest.pages.find(
			(candidate) => candidate.id === 'PersonalQueue',
		)
		expect(page.config.layout).toHaveLength(1)
		expect(widgetsById(page)[page.config.layout[0].widgetId].type).toBe(
			'work-queue',
		)
	})
})

describe('case-linked-card: the Linked card of the case page', () => {
	const caseDetail = manifest.pages.find((page) => page.id === 'CaseDetail')
	const linked = caseDetail.config.widgets.find(
		(widget) => widget.id === 'case-linked',
	)
	const leafIds = linked.content.leaves.map((leaf) =>
		typeof leaf === 'string' ? leaf : leaf.id,
	)

	it('is a linked widget titled Linked', () => {
		expect(linked.type).toBe('linked')
		expect(linked.title).toBe('Linked')
	})

	it('lists the documents, money and projects leaves and holds no empty text of its own', () => {
		expect(leafIds).toEqual(
			expect.arrayContaining([
				'filinq-documents',
				'shillinq-contracts-panel',
				'planninq-projects',
			]),
		)
		expect(linked.content.emptyText).toBeUndefined()
	})

	it('names the fees and payments noun that builds the empty line', () => {
		const money = linked.content.leaves.find(
			(leaf) => leaf.id === 'shillinq-financial-documents-panel',
		)
		expect(money.noun).toBe('fees and payments')
	})

	it('does not place planninq-projects as a widget of its own', () => {
		const own = caseDetail.config.widgets.filter(
			(widget) => widget.integrationId === 'planninq-projects',
		)
		expect(own).toEqual([])
	})
})

describe('catalogue: the entries under Advanced', () => {
	const entries = [...manifest.menu, ...catalogue.menu]
		.filter(
			(entry) =>
				entry.section === 'settings'
				&& [
					'CaseTypesMenu',
					'PropertyDefinitionsMenu',
					'WorkflowDefinitionsMenu',
					'ObjectTypesMenu',
				].includes(entry.id),
		)
		.sort((a, b) => a.order - b.order)

	it('orders case types, attributes, templates and object types', () => {
		expect(entries.map((entry) => entry.label)).toEqual([
			'Case types',
			'Attributes (catalogue)',
			'Templates',
			'Object types',
		])
	})

	it('redirects /settings/catalogue to the object types or the case types', () => {
		expect(routes).toContain("path: '/settings/catalogue'")
		expect(routes).toContain("{ name: 'CaseTypes', query: to.query }")
		expect(routes).toContain("{ name: 'ObjectTypes', query: to.query ?? {} }")
	})
})

describe('case-plan-read: the case plan cell', () => {
	it('is the library plan widget with the no-plan text', () => {
		const caseDetail = manifest.pages.find((page) => page.id === 'CaseDetail')
		const plan = caseDetail.config.widgets.find(
			(widget) => widget.id === 'cmmn-case-plan',
		)
		expect(plan.type).toBe('plan')
		expect(plan.content.emptyText).toBe('This case type has no adaptive plan')
	})
})
