// @vitest-environment jsdom
/**
 * A case type's page offers every widget kind the matrix names: a widget tab
 * an administrator draws in buildiq becomes a tab of the case page, each of
 * its widgets read as one of the twelve kinds and rendered from the case's
 * own data (REQ-CRS-46).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-types-page-offers-every-widget-kind-the-matrix-names-req-crs-46
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
vi.mock('@conduction/nextcloud-vue', () => ({
	useAppStatus: () => ({ enabled: { value: true } }),
}))

const { applyServedLayout, applyServedTabs } =
	await import('../../src/services/servedPageLayout.js')
const { CASE_PAGE_WIDGET_KINDS, kindName, pageWidgetsById, servedWidget } =
	await import('../../src/services/servedWidgetKinds.js')

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const caseDetail = manifest.pages.find((page) => page.id === 'CaseDetail').config

function tabsOf(config) {
	return config.widgets.find((w) => w.id === 'case-panels').content.tabs
}
const widgetOf = (config, id) => config.widgets.find((w) => w.id === id)

describe('the twelve widget kinds', () => {
	it('names every kind of the matrix', () => {
		expect(Object.keys(CASE_PAGE_WIDGET_KINDS).sort()).toEqual([
			'collection',
			'custom',
			'divider',
			'fields',
			'form',
			'highlight',
			'image',
			'map',
			'metro-line',
			'person-card',
			'table',
			'text',
		])
	})

	it("finds each kind's template on the real case page, so it renders from the case's own data", () => {
		const known = pageWidgetsById(caseDetail)
		Object.entries(CASE_PAGE_WIDGET_KINDS).forEach(([name, kind]) => {
			if (kind.template) {
				expect(
					known.has(kind.template),
					`${name} template ${kind.template}`,
				).toBe(true)
				expect(known.get(kind.template).type, name).toBe(kind.type)
			}
		})
	})

	it('reads the kind names the way an administrator writes them', () => {
		expect(kindName('metroLine')).toBe('metro-line')
		expect(kindName('Person card')).toBe('person-card')
		expect(kindName('metro_line')).toBe('metro-line')
	})

	it('never copies the `widget` key of a served config into a built widget', () => {
		const known = pageWidgetsById(caseDetail)
		const built = servedWidget(
			{ id: 'text', config: { widget: 'case-conversations', title: 'Note' } },
			known,
			'w-text',
		)
		expect(built.title).toBe('Note')
		expect(built.content.widget).toBeUndefined()
	})

	it('titles a built widget by the first non-empty text, and leaves the title out of its content', () => {
		const known = pageWidgetsById(caseDetail)
		const fromLabel = servedWidget(
			{
				id: 'text',
				config: { widget: 'case-conversations', title: '', label: 'Label' },
			},
			known,
			'w-text',
		)
		expect(fromLabel.title).toBe('Label')
		expect(fromLabel.content.title).toBeUndefined()
	})

	it('renders every kind from the real case page', () => {
		const known = pageWidgetsById(caseDetail)
		const placed = Object.keys(CASE_PAGE_WIDGET_KINDS).map((name, i) =>
			servedWidget(
				{
					id: name,
					config:
						name === 'custom' ? { widget: 'case-conversations' } : {},
				},
				known,
				`w-${i}`,
			),
		)
		expect(placed.map((widget) => widget && widget.type)).toEqual([
			'data',
			'data',
			'object-list',
			'related',
			'stat',
			'image',
			'map',
			'stages',
			'parties',
			'text',
			'divider',
			'case-conversations-pane',
		])
		const [fields, form, table] = placed
		expect(fields.content.editable).toBe(false)
		expect(form.content.editable).toBe(true)
		// A table keeps its template's list, never its create button.
		expect(table.content.createAction).toBeUndefined()
		expect(table.content.filter).toEqual({ parentCase: '@objectId' })
	})
})

describe('a served widget tab', () => {
	const layout = {
		tabs: [
			{ id: 'Overview', label: 'Overview' },
			{
				id: 'progress',
				kind: 'widgets',
				label: 'Progress',
				widgets: [
					{ id: 'person-card', order: 20, width: 'medium' },
					{
						id: 'metro-line',
						order: 10,
						width: 'large',
						config: { title: 'Where the case is' },
					},
					{ id: 'cn-something-dossiq-lacks', order: 30 },
				],
			},
		],
	}

	it('becomes a tab after the served tabs before it, holding the metro line and the person card in their order', () => {
		const next = applyServedTabs(caseDetail, layout, 'case-panels')
		const tabs = tabsOf(next)
		expect(tabs[0].label).toBe('Overview')
		expect(tabs[1]).toEqual({
			id: 'served-tab-progress',
			widgetId: 'served-tab-progress',
			label: 'Progress',
			pinned: true,
		})
		const body = widgetOf(next, 'served-tab-progress')
		expect(body.type).toBe('sections')
		expect(body.content.sections.map((s) => s.widget.type)).toEqual([
			'stages',
			'parties',
		])
		expect(body.content.sections[0].label).toBe('Where the case is')
		// The metro line reads the case type's statuses, the person card the case's parties.
		expect(body.content.sections[0].widget.content.stagesEndpoint.url).toContain(
			'@object.caseType',
		)
		expect(body.content.sections[1].widget.content.manage).toBeDefined()
		// The manifest is never changed.
		expect(
			tabsOf(caseDetail).some((tab) => tab.id === 'served-tab-progress'),
		).toBe(false)
	})

	it("binds an image to a case field, so a case that leaves it empty shows the image's empty state", () => {
		const next = applyServedLayout(
			caseDetail,
			{
				tabs: [
					{
						id: 'photos',
						kind: 'widgets',
						label: 'Photos',
						widgets: [
							{ id: 'image', config: { field: 'photo' } },
							{
								id: 'highlight',
								config: { field: 'priority', label: 'Priority' },
							},
						],
					},
				],
			},
			{ tabsWidget: 'case-panels' },
		)
		const [image, highlight] = widgetOf(
			next,
			'served-tab-photos',
		).content.sections.map((s) => s.widget)
		expect(image).toMatchObject({
			type: 'image',
			content: { urlField: 'photo' },
		})
		expect(highlight).toMatchObject({
			type: 'stat',
			content: { objectField: 'priority', label: 'Priority' },
		})
		expect(highlight.title).toBe('Priority')
	})

	it('adds nothing for a widget tab of which dossiq renders nothing, or a tab that is not a widget tab', () => {
		const next = applyServedTabs(
			caseDetail,
			{
				tabs: [
					{
						id: 'empty',
						kind: 'widgets',
						widgets: [{ id: 'cn-unknown' }],
					},
					{ id: 'elsewhere', kind: 'leaf', ref: 'filinq-documents' },
				],
			},
			'case-panels',
		)
		expect(next).toBe(caseDetail)
	})
})

describe('servedComponentKind (competitor-parity 15.1b)', () => {
	it('reads Cn<Kind>Widget as its kind', async () => {
		const { servedComponentKind } =
			await import('../../src/services/servedWidgetKinds.js')
		expect(servedComponentKind('CnMapWidget')).toBe('map')
		expect(servedComponentKind('CnMetroLineWidget')).toBe('metro-line')
		expect(servedComponentKind('CnPersonCard')).toBe('person-card')
		expect(servedComponentKind('Table')).toBe('table')
	})

	it('knows no kind for another name, for custom, or for no string', async () => {
		const { servedComponentKind } =
			await import('../../src/services/servedWidgetKinds.js')
		expect(servedComponentKind('CnUnknownWidget')).toBeNull()
		expect(servedComponentKind('CnCustomWidget')).toBeNull()
		expect(servedComponentKind('CnWidget')).toBeNull()
		expect(servedComponentKind('')).toBeNull()
		expect(servedComponentKind(undefined)).toBeNull()
	})
})

describe('a served page-level widget on the real case page (competitor-parity 15.1b)', () => {
	it("places buildiq's example permit-map (CnMapWidget, tab overview) on Overview as the case location map", () => {
		const next = applyServedLayout(
			caseDetail,
			{
				widgets: [
					{ id: 'permit-map', component: 'CnMapWidget', tab: 'overview' },
				],
			},
			caseDetail.servedLayout,
		)
		const overview = tabsOf(next).find((tab) => tab.label === 'Overview')
		const body = widgetOf(next, overview.widgetId)
		const last = body.content.sections[body.content.sections.length - 1]
		expect(last.widget.id).toBe('served-widget-permit-map')
		expect(last.widget.type).toBe('map')
		expect(last.widget.content).toEqual(
			pageWidgetsById(caseDetail).get('case-location-map').content,
		)
		// The manifest is never changed.
		expect(
			widgetOf(caseDetail, overview.widgetId).content.sections.some(
				(s) => s.widget.id === 'served-widget-permit-map',
			),
		).toBe(false)
	})
})
