/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lists that became views of the Cases page keep what their own pages
 * showed: the team queue its counts, per-type chips, workload panel and
 * waiting column, and the subsidies view its case type.
 *
 * @spec openspec/specs/case-lists/spec.md
 */

import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)

/**
 * A default view of the Cases page by its slug.
 *
 * @param {string} slug The view's slug.
 * @return {object} The view.
 */
function view(slug) {
	const cases = manifest.pages.find((p) => p.id === 'Cases')
	return cases.config.defaultSavedViews.find((d) => d.slug === slug)
}

describe('the team queue view keeps what the queue page had', () => {
	const overrides = view('team-queue').overrides

	it('shows the three counts of the queue', () => {
		expect(overrides.statRow.map((s) => s.title)).toEqual([
			'Without case handler',
			'Waiting longest',
			'Deadline within 7 days',
		])
	})

	it('offers a chip per case type, read from the case types', () => {
		expect(overrides.quickFilters).toEqual([])
		expect(overrides.quickFiltersFrom).toMatchObject({
			field: 'caseType',
			schema: 'caseType',
			labelField: 'title',
			allLabel: 'All types',
		})
	})

	it('shows the Team today panel and the per-type cards', () => {
		const panel = overrides.sidePanel
		expect(panel.find((w) => w.id === 'queue-team-today')).toMatchObject({
			type: 'team-workload',
			title: 'Team today',
		})
		const byType = panel.find((w) => w.id === 'queue-by-type')
		expect(byType.type).toBe('record-list')
		expect(byType.content.columns.map((c) => c.label)).toEqual([
			'Case type',
			'Open',
			'Waiting',
		])
	})

	it('has the Waiting column, red from five days', () => {
		const waiting = overrides.columns.find((c) => c.label === 'Waiting')
		expect(waiting.key).toBe('startDate')
		expect(waiting.widget).toBe('age')
		expect(waiting.widgetProps.variantWhen).toEqual([
			{ op: 'gte', value: 5, variant: 'error' },
		])
	})
})

describe('the subsidies view keeps the cases of the subsidy case type', () => {
	it('filters on one case type and hides drafts and hidden statuses', () => {
		const filters = view('subsidies').filters
		expect(filters.caseType).toMatch(/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/)
		expect(filters.statusHiddenInLists).toBe(false)
		expect(filters.isDraft).toBe(false)
	})

	it('is a default view and not a page of its own', () => {
		const routes = manifest.pages.map((p) => p.route).filter(Boolean)
		expect(view('subsidies').name).toBe('Subsidies')
		expect(routes).not.toContain('/subsidies')
	})
})
