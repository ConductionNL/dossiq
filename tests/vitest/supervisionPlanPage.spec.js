/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Supervision plan page is manifest config over nextcloud-vue widgets:
 * a year field, the four figures, completion per category, the quarterly
 * overview and the frequency by risk, every one read from the year's
 * progress endpoint, so the page stores nothing of its own.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-3
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import en from '../../l10n/source/en.json'
import nl from '../../l10n/source/nl.json'
import fragment from '../../src/manifest.d/99-supervision-plan.json'
import manifest from '../../src/manifest.json'

const PROGRESS = '/apps/dossiq/api/supervision-plans/year/@workspace.year/progress'
const page = fragment.pages.find((p) => p.id === 'SupervisionPlan')
const widget = (id) => page.config.widgets.find((w) => w.id === id)
const ROUTES = fs.readFileSync(
	path.resolve(__dirname, '../../appinfo/routes.php'),
	'utf8',
)

describe('the Supervision plan page', () => {
	it('is a dashboard at /inspection-plan, reached from its card on Reports and not from a menu entry', () => {
		expect(page).toMatchObject({
			route: '/inspection-plan',
			type: 'dashboard',
			title: 'Supervision plan',
		})
		expect(fragment.menu).toBeUndefined()
		const cards = manifest.pages.find((p) => p.id === 'Reports').config.cards
		expect(cards).toContainEqual(
			expect.objectContaining({
				id: 'SupervisionPlan',
				route: 'SupervisionPlan',
				label: 'Supervision plan',
			}),
		)
		expect(page.config.allowEdit).toBe(false)
	})

	it("offers the board's Download and Suggest a schedule as CSV links for the year on the page, which write nothing", () => {
		// @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
		const actions = page.config.headerActions
		expect(actions.map((a) => a.label)).toEqual([
			'Download',
			'Suggest a schedule',
			'Set categories and capacity',
		])
		expect(actions[0].href).toBe(`${PROGRESS}?format=csv`)
		expect(actions[1].href).toBe(
			'/apps/dossiq/api/supervision-plans/year/@workspace.year/schedule-proposal?format=csv',
		)
		expect(ROUTES).toContain(
			"'url' => '/api/supervision-plans/year/{year}/schedule-proposal'",
		)
		for (const a of actions) {
			expect(a.type, a.id).toBeUndefined()
			expect(en.translations[a.label], a.label).toBe(a.label)
			expect(nl.translations[a.label], a.label).toBeTruthy()
		}
	})

	it('draws Suggest a schedule as the primary button and Download beside it as secondary, as the board does', () => {
		// @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
		const byId = Object.fromEntries(
			page.config.headerActions.map((a) => [a.id, a]),
		)
		expect(byId['supervision-plan-suggest-schedule'].variant).toBe('primary')
		expect(byId['supervision-plan-download'].variant).toBeUndefined()
	})

	it('shows Set categories and capacity to administrators only, the readers the VTH admin tab opens for', () => {
		// @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
		const settings = page.config.headerActions.find(
			(a) => a.id === 'supervision-plan-settings',
		)
		expect(settings.href).toBe(
			'/index.php/settings/admin/dossiq?tab=vth#section-supervision-plan',
		)
		expect(settings.visibleWhen).toEqual({ readerGroups: ['admin'] })
		for (const a of page.config.headerActions.filter((x) => x !== settings)) {
			expect(a.visibleWhen, a.id).toBeUndefined()
		}
	})

	it('picks the year on the description line, as the board draws no year card: next year above the current one', () => {
		// @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
		const year = (page.config.pageFilters || []).find((f) => f.key === 'year')
		expect(year).toMatchObject({
			type: 'year',
			ahead: 1,
			placement: 'description',
		})
		expect(year.default).toBeUndefined()
		expect(nl.translations[year.label]).toBeTruthy()
		expect(
			page.config.widgets.find((w) => w.type === 'workspace-filter'),
		).toBeUndefined()
		expect(
			page.config.layout.find((l) => l.widgetId === 'supervision-plan-year'),
		).toBeUndefined()
	})

	it('ends the description line with Set categories and capacity as a link, as the board writes it', () => {
		// @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
		const placed = page.config.headerActions
			.filter((a) => a.placement === 'description')
			.map((a) => a.id)
		expect(placed).toEqual(['supervision-plan-settings'])
	})

	it("draws a category's bar between its name and its figure, the line under the bar", () => {
		// @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
		expect(widget('supervision-plan-per-category').content.bar).toEqual({
			valueField: 'completed',
			maxField: 'planned',
			placement: 'middle',
		})
	})

	it('offers no link to an in-app field inspection page: field inspectors work in Portaliq (dossiq#6071)', () => {
		// @spec openspec/changes/archive/2026-12-08-field-inspection-only-in-portaliq/tasks.md#task-1
		expect(
			widget('supervision-plan-per-category').content.headerLink,
		).toBeUndefined()
		expect(JSON.stringify(page)).not.toContain('FieldInspection')
	})

	it('lists the route clusters beside the map and puts the schedule table, which the board does not draw, last', () => {
		// @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
		const at = Object.fromEntries(page.config.layout.map((l) => [l.widgetId, l]))
		expect(at['supervision-plan-map']).toMatchObject({ gridX: 0, gridWidth: 8 })
		for (const id of [
			'supervision-plan-unplaced',
			'supervision-plan-clusters',
		]) {
			expect(at[id], id).toMatchObject({ gridX: 8, gridWidth: 4 })
			expect(at[id].gridY, id).toBeGreaterThanOrEqual(
				at['supervision-plan-map'].gridY,
			)
		}
		const last = Math.max(...page.config.layout.map((l) => l.gridY))
		expect(at['supervision-plan-proposal'].gridY).toBe(last)
	})

	it("offers the board's Year | Quarter on the header line: Quarter counts the first three figures and the category rows over the quarter", () => {
		// @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
		const filters = (page.config.pageFilters || []).filter(
			(f) => f.key === 'period',
		)
		expect(filters).toHaveLength(1)
		expect(filters[0]).toMatchObject({
			key: 'period',
			control: 'segmented',
			placement: 'description',
			default: 'year',
		})
		expect(filters[0].options.map((o) => o.value)).toEqual(['year', 'quarter'])
		for (const o of filters[0].options) {
			expect(nl.translations[o.label], o.label).toBeTruthy()
		}
		expect(nl.translations[filters[0].label]).toBeTruthy()
		expect(
			page.config.widgets.find((w) => w.id === 'supervision-plan-period'),
		).toBeUndefined()
		const following = ['scheduled', 'completed', 'completion', 'per-category']
		for (const id of following) {
			expect(
				widget(`supervision-plan-${id}`).content.endpointSource.params,
				id,
			).toEqual({ period: '@workspace.period?' })
		}
		for (const id of ['capacity', 'quarters', 'forecast', 'risk']) {
			expect(
				widget(`supervision-plan-${id}`).content.endpointSource.params,
				id,
			).toBeUndefined()
		}
		expect(widget('supervision-plan-completion').content.caption).toBe(
			'{targetLine}',
		)
		expect(nl.translations["of the quarter's target"]).toBe(
			'van het kwartaaldoel',
		)
	})

	it('reads every figure from the year progress endpoint the routes declare', () => {
		expect(ROUTES).toContain(
			"'url' => '/api/supervision-plans/year/{year}/progress'",
		)
		const MAP = '/apps/dossiq/api/supervision-plans/planned-map'
		const reading = page.config.widgets.filter(
			(w) =>
				w.type !== 'workspace-filter'
				&& w.type !== 'map'
				&& w.id !== 'supervision-plan-proposal'
				&& w.content.endpointSource.url !== MAP,
		)
		expect(reading.length).toBeGreaterThan(0)
		for (const w of reading) {
			expect(w.content.endpointSource.url, w.id).toBe(PROGRESS)
		}
	})

	it("shows the board's four figures: scheduled, completed, completion and capacity against demand", () => {
		const fields = ['scheduled', 'completed', 'completion', 'capacity'].map(
			(key) => widget(`supervision-plan-${key}`).content.valueField,
		)
		expect(fields).toEqual([
			'scheduled',
			'completed',
			'completion',
			'capacityHours',
		])
		expect(widget('supervision-plan-scheduled').content.caption).toBe(
			'{breakdown}',
		)
		expect(widget('supervision-plan-completed').content.caption).toBe(
			'{cancelled} cancelled, {remaining} still to do',
		)
		expect(widget('supervision-plan-completion').content.format.suffix).toBe('%')
		expect(widget('supervision-plan-capacity').content.label).toBe(
			'Capacity and demand',
		)
		expect(widget('supervision-plan-capacity').content.caption).toContain(
			'{demandHours}',
		)
	})

	it('draws a bar row per category with its "15 of 40 · 38%", the quarter tiles and the risk rows', () => {
		const rows = widget('supervision-plan-per-category')
		expect(rows.type).toBe('record-list')
		expect(rows.content).toMatchObject({
			presentation: 'rows',
			title: '{name}',
			trailing: '{completed} of {planned} · {completion}%',
			bar: { valueField: 'completed', maxField: 'planned' },
		})
		// "3 cancelled · 22 still to do · 2 inspectors", the inspectors left out while none is assigned.
		expect(rows.content.meta.text).toBe(
			'{cancelled} cancelled · {remaining} still to do · {inspectors} inspectors',
		)
		expect(rows.content.meta.cases.map((c) => [c.when.value, c.text])).toEqual([
			[0, '{cancelled} cancelled · {remaining} still to do'],
			[1, '{cancelled} cancelled · {remaining} still to do · 1 inspector'],
		])
		expect(rows.content.endpointSource.responsePath).toBe('categories')
		expect(widget('supervision-plan-categories')).toBeUndefined()

		const quarters = widget('supervision-plan-quarters')
		expect(quarters).toMatchObject({
			type: 'stat-grid',
			content: { columns: 4, tiles: 'box' },
		})
		expect(quarters.content.cells.map((c) => c.valueField)).toEqual([
			'quarter.scheduled',
			'quarter.completed',
			'quarter.cancelled',
			'quarter.remaining',
		])

		const risk = widget('supervision-plan-risk')
		expect(risk).toMatchObject({
			type: 'record-list',
			content: { presentation: 'table' },
		})
		expect(risk.content.endpointSource.responsePath).toBe('riskProfiles')
		expect(risk.content.columns.map((c) => c.label)).toEqual([
			'Risk',
			'Frequency',
			'Objects',
			'Next inspection',
		])
		expect(risk.content.columns[3].value).toBe('{nextInspections}')
		expect(risk.content.columns[0].tone.map).toEqual({
			high: 'error',
			medium: 'warning',
			low: 'success',
		})
		expect(risk.content.columns[1].value).toEqual([
			'Every {everyMonths} months',
			'Every {everyYears} years',
			'{yearly}',
		])
		expect(risk.content.valueLabels).toEqual({
			profile: { high: 'High', medium: 'Medium', low: 'Low' },
			yearly: { true: 'Yearly' },
		})
	})

	it('says under the tiles where the pace ends, only while it falls short', () => {
		const forecast = widget('supervision-plan-forecast')
		expect(forecast).toMatchObject({
			type: 'record-list',
			content: {
				presentation: 'notice',
				variant: 'error',
				emptyText: '',
				endpointSource: { url: PROGRESS, responsePath: 'forecast' },
			},
		})
		expect(forecast.content.title).toContain('{pace|number}')
		expect(forecast.content.title).toContain('{neededPerMonth}')
		expect(
			page.config.layout.find(
				(cell) => cell.widgetId === 'supervision-plan-forecast',
			).showTitle,
		).toBe(false)
	})

	it('proposes under the risk card what to move when the plan asks more hours than it has, as DqSupervisionPlan', () => {
		// @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
		const suggestion = widget('supervision-plan-capacity-suggestion')
		expect(suggestion).toMatchObject({
			type: 'record-list',
			content: {
				presentation: 'notice',
				variant: 'info',
				emptyText: '',
				lead: 'Capacity proposal:',
				endpointSource: {
					url: PROGRESS,
					responsePath: 'capacitySuggestion',
				},
			},
		})
		for (const field of ['{move}', '{toYear}', '{capacityHours|number}']) {
			expect(suggestion.content.title).toContain(field)
		}
		for (const text of [suggestion.content.lead, suggestion.content.title]) {
			expect(nl.translations[text], text).toBeTruthy()
			expect(en.translations[text], text).toBe(text)
		}
		const cell = page.config.layout.find(
			(entry) => entry.widgetId === 'supervision-plan-capacity-suggestion',
		)
		const risk = page.config.layout.find(
			(entry) => entry.widgetId === 'supervision-plan-risk',
		)
		expect(cell).toMatchObject({
			gridX: risk.gridX,
			gridY: risk.gridY + risk.gridHeight,
			showTitle: false,
		})
	})

	it('leaves no empty card frame beside the map while the coming month has nothing to list there', () => {
		// @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
		for (const [id, field] of [
			['supervision-plan-unplaced', 'unplaced'],
			['supervision-plan-clusters', 'clusters'],
		]) {
			const list = widget(id)
			expect(list.visibleWhen, id).toEqual({
				endpoint: '/apps/dossiq/api/supervision-plans/planned-map',
				field,
				op: 'notEmpty',
			})
			expect(list.content.endpointSource, id).toEqual({
				url: '/apps/dossiq/api/supervision-plans/planned-map',
				responsePath: field,
			})
		}
	})

	it('labels the quarter tiles in Dutch as DqSupervisionPlan does', () => {
		const labels = widget('supervision-plan-quarters').content.cells.map(
			(cell) => nl.translations[cell.label],
		)
		expect(labels).toEqual(['Gepland', 'Afgerond', 'Geannuleerd', 'Resterend'])
		expect(nl.translations[widget('supervision-plan-scheduled').title]).toBe(
			'Gepland',
		)
	})

	it('names the year in its title once one is chosen', () => {
		expect(page.config.titleWhen).toEqual([
			{
				when: { workspace: 'year', op: 'notEmpty' },
				title: 'Supervision plan {workspace.year}',
			},
		])
	})

	it('shows the suggested schedule per category from the year proposal endpoint, which writes nothing', () => {
		expect(ROUTES).toContain(
			"'url' => '/api/supervision-plans/year/{year}/schedule-proposal'",
		)
		const proposal = widget('supervision-plan-proposal').content
		expect(proposal.endpointSource).toEqual({
			url: '/apps/dossiq/api/supervision-plans/year/@workspace.year/schedule-proposal',
			responsePath: 'categories',
		})
		expect(proposal.columns.map((c) => c.key)).toEqual([
			'name',
			'demand',
			'proposed',
			'firstDate',
			'lastDate',
		])
		expect(
			proposal.columns.filter((c) => c.formatter === 'date').map((c) => c.key),
		).toEqual(['firstDate', 'lastDate'])
		// Accepting a proposal is not built: the page's header actions are links that read, none dispatches a write.
		expect(
			(page.config.headerActions ?? []).every(
				(a) => typeof a.href === 'string' && a.type === undefined,
			),
		).toBe(true)
	})

	it('places every widget exactly once, and nothing that is not declared', () => {
		const placed = page.config.layout.map((cell) => cell.widgetId)
		expect([...placed].sort()).toEqual(
			page.config.widgets.map((w) => w.id).sort(),
		)
		for (const cell of page.config.layout) {
			expect(cell.gridX + cell.gridWidth, cell.widgetId).toBeLessThanOrEqual(
				12,
			)
		}
	})

	it('has an English source and a Dutch translation for every label it shows', () => {
		const card = manifest.pages
			.find((p) => p.id === 'Reports')
			.config.cards.find((c) => c.id === 'SupervisionPlan')
		const texts = new Set([
			page.title,
			page.config.description,
			card.label,
			card.description,
			card.meta,
			...page.config.titleWhen.map((e) => e.title),
		])
		for (const w of page.config.widgets) {
			texts.add(w.title)
			if (w.subtitle) texts.add(w.subtitle)
			if (w.content.headerLink?.label) texts.add(w.content.headerLink.label)
			for (const key of [
				'label',
				'caption',
				'submitLabel',
				'emptyText',
				'emptyLabel',
				'meta',
				'trailing',
				'title',
			]) {
				if (typeof w.content[key] === 'string' && w.content[key] !== '')
					texts.add(w.content[key])
			}
			for (const meta of [
				w.content.meta?.text,
				...(w.content.meta?.cases || []).map((c) => c.text),
			]) {
				if (meta) texts.add(meta)
			}
			for (const c of Array.isArray(w.content.columns)
				? w.content.columns
				: []) {
				if (c.label) texts.add(c.label)
				for (const v of Array.isArray(c.value) ? c.value : []) texts.add(v)
			}
			for (const c of w.content.cells || []) texts.add(c.label)
			for (const labels of Object.values(w.content.valueLabels || {})) {
				for (const label of Object.values(labels)) texts.add(label)
			}
			for (const s of w.content.endpointSource?.series || []) texts.add(s.name)
		}
		for (const text of texts) {
			// A template of tokens only ("{breakdown}", "{name}") has no words to translate.
			if (/^(\{[\w.|]+\}[\s·%]*)+$/.test(text)) continue
			expect(en.translations[text], text).toBe(text)
			expect(nl.translations[text], text).toBeTruthy()
			expect(nl.translations[text], text).not.toBe(text)
		}
	})
})
