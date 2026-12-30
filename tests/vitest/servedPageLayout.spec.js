// @vitest-environment jsdom
/**
 * The case page layout buildiq serves: where it puts the task list, how dossiq
 * asks for it, and that the page stays the manifest when nothing answers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, defineComponent, h, nextTick } from 'vue'

const get = vi.fn()

vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => get(...args) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))

/** The apps the test instance has enabled for the reader. */
const enabledApps = new Set(['buildiq'])

vi.mock('@conduction/nextcloud-vue', () => ({
	useAppStatus: (app) => ({ enabled: { value: enabledApps.has(app) } }),
}))

const {
	PAGE_LAYOUT_LEAF,
	applyServedHeader,
	applyServedLayout,
	applyServedTabs,
	applyServedWidgets,
	applyTaskPanel,
	fetchCaseUploadFields,
	fetchServedPageLayout,
	isPageLayoutServed,
	taskPanelOf,
	uploadFieldsOf,
} = await import('../../src/services/servedPageLayout.js')
const { servedLayoutDetailPage } =
	await import('../../src/components/case/ServedLayoutDetailPage.js')

const TARGET = Object.freeze({
	tabsWidget: 'case-panels',
	host: 'case-work-panel',
	widget: 'case-tasks',
})

const taskWidget = {
	id: 'case-tasks',
	type: 'tasks',
	title: 'Tasks',
	content: { variant: 'focus' },
}

/**
 * A case page config shaped like the manifest's CaseDetail.
 *
 * @param {object} [extra] Keys laid over the config.
 * @return {object} The config.
 */
function caseConfig(extra = {}) {
	return {
		register: 'dossiq',
		schema: 'case',
		widgets: [
			{
				id: 'case-panels',
				type: 'tabs',
				content: {
					tabs: [
						{ widgetId: 'case-data-panel', label: 'Overview' },
						{ widgetId: 'case-files', label: 'Files' },
						{ widgetId: 'case-work-panel', label: 'Tasks' },
						{ widgetId: 'case-decisions-panel', label: 'Decisions' },
					],
				},
			},
			{
				id: 'case-work-panel',
				type: 'sections',
				title: 'Work',
				content: {
					sections: [
						{ label: 'Tasks', widget: taskWidget },
						{
							label: 'Incidents',
							widget: { id: 'case-incidents', type: 'object-list' },
						},
					],
				},
			},
		],
		...extra,
	}
}

function tabsOf(config) {
	return config.widgets.find((w) => w.id === 'case-panels').content.tabs
}
function sectionsOf(config) {
	return config.widgets
		.find((w) => w.id === 'case-work-panel')
		.content.sections.map((s) => s.widget.id)
}

describe('taskPanelOf', () => {
	it('reads the served panel', () => {
		expect(
			taskPanelOf({
				taskList: {
					panel: {
						placement: 'side',
						tabs: ['overview', '', 3],
						collapsed: true,
					},
				},
			}),
		).toEqual({ placement: 'side', tabs: ['overview'], collapsed: true })
	})

	it('knows no panel without a placement it can draw', () => {
		expect(taskPanelOf(null)).toBeNull()
		expect(taskPanelOf({})).toBeNull()
		expect(taskPanelOf({ taskList: {} })).toBeNull()
		expect(
			taskPanelOf({ taskList: { panel: { placement: 'floating' } } }),
		).toBeNull()
	})
})

describe('applyTaskPanel', () => {
	it('leaves the manifest as it is without a panel', () => {
		const config = caseConfig()
		expect(applyTaskPanel(config, null, TARGET)).toBe(config)
	})

	it('leaves a page without the task list as it is', () => {
		const config = caseConfig()
		expect(
			applyTaskPanel(
				config,
				{ placement: 'none', tabs: [], collapsed: false },
				{ ...TARGET, widget: 'other' },
			),
		).toBe(config)
	})

	it('shows no task list on placement none, and names the host for the work it keeps', () => {
		const config = caseConfig()
		const next = applyTaskPanel(
			config,
			{ placement: 'none', tabs: [], collapsed: false },
			TARGET,
		)
		expect(sectionsOf(next)).toEqual(['case-incidents'])
		expect(
			tabsOf(next).find((t) => t.widgetId === 'case-work-panel').label,
		).toBe('Work')
		expect(next.sideColumn).toBeUndefined()
		expect(JSON.stringify(next)).not.toContain('"case-tasks"')
		// The manifest config is never changed.
		expect(sectionsOf(config)).toEqual(['case-tasks', 'case-incidents'])
	})

	it('drops the host tab when the task list was all it held', () => {
		const config = caseConfig()
		config.widgets[1].content.sections = [config.widgets[1].content.sections[0]]
		const next = applyTaskPanel(
			config,
			{ placement: 'none', tabs: [], collapsed: false },
			TARGET,
		)
		expect(tabsOf(next).map((t) => t.widgetId)).toEqual([
			'case-data-panel',
			'case-files',
			'case-decisions-panel',
		])
	})

	it('puts the task list in a tab of its own after the last named tab', () => {
		const next = applyTaskPanel(
			caseConfig(),
			{ placement: 'tab', tabs: ['overview', 'Files'], collapsed: false },
			TARGET,
		)
		expect(tabsOf(next).map((t) => t.widgetId)).toEqual([
			'case-data-panel',
			'case-files',
			'case-tasks',
			'case-work-panel',
			'case-decisions-panel',
		])
		expect(tabsOf(next)[2]).toEqual({
			id: 'case-tasks',
			widgetId: 'case-tasks',
			label: 'Tasks',
		})
		expect(next.widgets.find((w) => w.id === 'case-tasks')).toEqual(taskWidget)
		expect(sectionsOf(next)).toEqual(['case-incidents'])
	})

	it('keeps the task tab where the tasks were when no named tab exists here', () => {
		const next = applyTaskPanel(
			caseConfig(),
			{ placement: 'tab', tabs: ['besluiten'], collapsed: false },
			TARGET,
		)
		expect(tabsOf(next).map((t) => t.widgetId)).toEqual([
			'case-data-panel',
			'case-files',
			'case-tasks',
			'case-work-panel',
			'case-decisions-panel',
		])
	})

	it('stands the task list beside the named tabs in the side column', () => {
		const config = caseConfig({ sideColumn: ['case-facts'] })
		const next = applyTaskPanel(
			config,
			{
				placement: 'side',
				tabs: ['overview', 'case-decisions-panel', 'gone'],
				collapsed: false,
			},
			TARGET,
		)
		expect(next.sideColumn).toEqual([
			{ ...taskWidget, tabs: ['case-data-panel', 'case-decisions-panel'] },
			'case-facts',
		])
		expect(sectionsOf(next)).toEqual(['case-incidents'])
		expect(tabsOf(next).length).toBe(4)
	})

	it('shows the side task list beside every tab when none is named, folded when served collapsed', () => {
		const next = applyTaskPanel(
			caseConfig(),
			{ placement: 'side', tabs: [], collapsed: true },
			TARGET,
		)
		expect(next.sideColumn).toEqual([
			{ ...taskWidget, collapsible: true, collapsed: true },
		])
		expect(next.sideColumn[0].tabs).toBeUndefined()
	})
})

describe('applyServedTabs (15.1)', () => {
	it('puts the served tabs first, in the served order and under the served labels, the rest after', () => {
		const config = caseConfig()
		const next = applyServedTabs(
			config,
			{
				tabs: [
					{ id: 'decisions', label: 'Besluiten' },
					{ id: 'overview', label: 'Overzicht' },
				],
			},
			'case-panels',
		)
		expect(tabsOf(next).map((t) => [t.widgetId, t.label])).toEqual([
			['case-decisions-panel', 'Besluiten'],
			['case-data-panel', 'Overzicht'],
			['case-files', 'Files'],
			['case-work-panel', 'Tasks'],
		])
		// The manifest config is never changed.
		expect(tabsOf(config).map((t) => t.label)).toEqual([
			'Overview',
			'Files',
			'Tasks',
			'Decisions',
		])
	})

	it('matches a tab on its widget id, keeps its label without a served one, and leaves out tabs dossiq lacks', () => {
		const next = applyServedTabs(
			caseConfig(),
			{
				tabs: [
					{ id: 'gone', label: 'Weg' },
					{ id: 'case-files' },
					'case-files',
				],
			},
			'case-panels',
		)
		expect(tabsOf(next).map((t) => [t.widgetId, t.label])).toEqual([
			['case-files', 'Files'],
			['case-data-panel', 'Overview'],
			['case-work-panel', 'Tasks'],
			['case-decisions-panel', 'Decisions'],
		])
	})

	it('changes nothing when the layout names no tab this page has, or the page has no tabs widget', () => {
		const config = caseConfig()
		expect(applyServedTabs(config, { tabs: [] }, 'case-panels')).toBe(config)
		expect(
			applyServedTabs(config, { tabs: [{ id: 'gone' }] }, 'case-panels'),
		).toBe(config)
		expect(
			applyServedTabs(
				config,
				{ tabs: [{ id: 'overview' }] },
				'no-such-widget',
			),
		).toBe(config)
		expect(applyServedTabs(config, null, 'case-panels')).toBe(config)
	})
})

describe('applyServedWidgets (15.1b)', () => {
	const mapTemplate = {
		id: 'case-location-map',
		type: 'map',
		title: 'Location',
		content: { register: 'dossiq', schema: 'caseLocation' },
	}
	/**
	 * The case config with a location map on the Tasks panel, as a template.
	 *
	 * @return {object} The config.
	 */
	function withMap() {
		const config = caseConfig()
		config.widgets
			.find((w) => w.id === 'case-work-panel')
			.content.sections.push({ label: 'Location', widget: mapTemplate })
		config.widgets.push({
			id: 'case-data-panel',
			type: 'sections',
			content: {
				sections: [
					{
						label: 'Core',
						widget: { id: 'case-core', type: 'data', content: {} },
					},
				],
			},
		})
		config.widgets.push({ id: 'case-files', type: 'integration', content: {} })
		return config
	}
	const dataSections = (config) =>
		config.widgets.find((w) => w.id === 'case-data-panel').content.sections

	it('places the served component in the tab it names, as the case page widget of its kind', () => {
		const config = withMap()
		const next = applyServedWidgets(
			config,
			{
				widgets: [
					{ id: 'permit-map', component: 'CnMapWidget', tab: 'overview' },
				],
			},
			'case-panels',
		)
		const sections = dataSections(next)
		expect(sections.map((s) => s.widget.id)).toEqual([
			'case-core',
			'served-widget-permit-map',
		])
		expect(sections[1]).toEqual({
			label: 'Location',
			widget: {
				id: 'served-widget-permit-map',
				type: 'map',
				title: 'Location',
				content: mapTemplate.content,
			},
		})
		// The manifest config is never changed.
		expect(dataSections(config).map((s) => s.widget.id)).toEqual(['case-core'])
	})

	it('reads the id as a kind or a page widget without a known component, in the served order', () => {
		const next = applyServedWidgets(
			withMap(),
			{
				widgets: [
					{ id: 'map', tab: 'Overview', config: { title: 'Kaart' } },
					{
						id: 'case-incidents',
						component: 'SomethingElse',
						tab: 'case-data-panel',
					},
				],
			},
			'case-panels',
		)
		const sections = dataSections(next)
		expect(sections.map((s) => [s.label, s.widget.id, s.widget.type])).toEqual([
			['Core', 'case-core', 'data'],
			['Kaart', 'served-widget-map', 'map'],
			['', 'served-widget-case-incidents', 'object-list'],
		])
	})

	it('leaves out what it cannot place and then changes nothing', () => {
		const config = withMap()
		expect(
			applyServedWidgets(
				config,
				{
					widgets: [
						{ id: 'x', component: 'CnUnknownWidget', tab: 'overview' },
						{ id: 'permit-map', component: 'CnMapWidget', tab: 'gone' },
						{ id: 'permit-map', component: 'CnMapWidget', tab: 'files' },
						{ id: 'permit-map', component: 'CnMapWidget' },
						null,
					],
				},
				'case-panels',
			),
		).toBe(config)
		expect(applyServedWidgets(config, { widgets: [] }, 'case-panels')).toBe(
			config,
		)
		expect(applyServedWidgets(config, {}, 'case-panels')).toBe(config)
		expect(
			applyServedWidgets(
				config,
				{ widgets: [{ id: 'map', tab: 'overview' }] },
				'no-such-widget',
			),
		).toBe(config)
	})

	it('leaves out an entry with an empty tab name, and a tab whose body is not a sections widget', () => {
		const config = withMap()
		config.widgets.find((w) => w.id === 'case-data-panel').type = 'data'
		expect(applyServedWidgets(config, { widgets: [
			{ id: 'permit-map', component: 'CnMapWidget', tab: '' },
			{ id: 'permit-map', component: 'CnMapWidget', tab: 'overview' },
		] }, 'case-panels')).toBe(config)
	})

	it('keys an entry without an id by its position in the served list', () => {
		const next = applyServedWidgets(withMap(), { widgets: [
			{ id: 'case-incidents', tab: 'overview' },
			{ component: 'CnMapWidget', tab: 'overview' },
		] }, 'case-panels')
		expect(dataSections(next).map((s) => s.widget.id)).toEqual(['case-core', 'served-widget-case-incidents', 'served-widget-1'])
	})

	it('is laid over the page by applyServedLayout, matched on the manifest tab before the served labels', () => {
		const next = applyServedLayout(
			withMap(),
			{
				tabs: [{ id: 'overview', label: 'Overzicht' }],
				widgets: [
					{ id: 'permit-map', component: 'CnMapWidget', tab: 'overview' },
				],
			},
			{ tabsWidget: 'case-panels' },
		)
		expect(tabsOf(next)[0]).toEqual({
			widgetId: 'case-data-panel',
			label: 'Overzicht',
		})
		expect(dataSections(next).map((s) => s.widget.id)).toEqual([
			'case-core',
			'served-widget-permit-map',
		])
	})
})

describe('applyServedHeader (15.1)', () => {
	const step = { key: 'step', format: 'steps' }

	it('shows the served header fields first, keeping the manifest entry of a key it already shows', () => {
		const config = caseConfig({
			subtitleField: 'identifier',
			headerFields: [step, 'owner'],
		})
		const next = applyServedHeader(config, {
			header: { fields: ['identifier', 'deadline', 'step', 'deadline'] },
		})
		expect(next.headerFields).toEqual(['deadline', step, 'owner'])
		expect(config.headerFields).toEqual([step, 'owner'])
	})

	it('changes nothing without served header fields', () => {
		const config = caseConfig({ headerFields: [step] })
		expect(applyServedHeader(config, {})).toBe(config)
		expect(applyServedHeader(config, { header: { fields: [] } })).toBe(config)
		expect(applyServedHeader(config, { header: { fields: [''] } })).toBe(config)
	})
})

describe('applyServedLayout (15.1)', () => {
	const declared = { leaf: PAGE_LAYOUT_LEAF, taskList: TARGET }

	it('renders the manifest unchanged with no layout', () => {
		const config = caseConfig()
		expect(applyServedLayout(config, null, declared)).toBe(config)
	})

	it('lays the tabs, the header and the task panel of one layout over the page', () => {
		const layout = {
			header: { fields: ['deadline'] },
			tabs: [
				{ id: 'documents', label: 'Documenten' },
				{ id: 'files', label: 'Bestanden' },
				{ id: 'overview', label: 'Overzicht' },
			],
			widgets: [
				{ id: 'permit-map', component: 'CnMapWidget', tab: 'overview' },
			],
			taskList: {
				panel: { placement: 'tab', tabs: ['overview'], collapsed: false },
			},
		}
		const next = applyServedLayout(caseConfig(), layout, declared)
		expect(tabsOf(next).map((t) => t.label)).toEqual([
			'Bestanden',
			'Overzicht',
			'Tasks',
			'Work',
			'Decisions',
		])
		expect(next.headerFields).toEqual(['deadline'])
		// A served widget names a buildiq component; dossiq does not place it.
		expect(JSON.stringify(next)).not.toContain('permit-map')
	})
})

describe('fetchServedPageLayout', () => {
	beforeEach(() => {
		get.mockReset()
	})

	it('asks the leaf on the record and takes the first layout', async () => {
		get.mockResolvedValue({
			data: { items: [{ id: 'l1' }, { id: 'l2' }], total: 2 },
		})
		expect(
			await fetchServedPageLayout({
				register: 'dossiq',
				schema: 'case',
				objectId: 'a b',
			}),
		).toEqual({ id: 'l1' })
		expect(get).toHaveBeenCalledWith(
			`/apps/openregister/api/objects/dossiq/case/a%20b/integrations/${PAGE_LAYOUT_LEAF}`,
		)
	})

	it('answers null when nothing answers, and asks nothing without a record', async () => {
		get.mockRejectedValue(new Error('404'))
		expect(
			await fetchServedPageLayout({
				register: 'dossiq',
				schema: 'case',
				objectId: 'c1',
			}),
		).toBeNull()
		get.mockResolvedValue({ data: { items: [] } })
		expect(
			await fetchServedPageLayout({
				register: 'dossiq',
				schema: 'case',
				objectId: 'c1',
			}),
		).toBeNull()
		get.mockReset()
		expect(
			await fetchServedPageLayout({
				register: 'dossiq',
				schema: 'case',
				objectId: '',
			}),
		).toBeNull()
		expect(get).not.toHaveBeenCalled()
	})

	it('asks nothing when no app that serves the layout is enabled', async () => {
		enabledApps.clear()
		try {
			get.mockResolvedValue({ data: { items: [{ id: 'l1' }] } })
			expect(
				await fetchServedPageLayout({
					register: 'dossiq',
					schema: 'case',
					objectId: 'c1',
				}),
			).toBeNull()
			expect(get).not.toHaveBeenCalled()
		} finally {
			enabledApps.add('buildiq')
		}
	})
})

describe('isPageLayoutServed', () => {
	it('holds while buildiq or its old id openbuild is enabled, and not otherwise', () => {
		enabledApps.clear()
		try {
			expect(isPageLayoutServed()).toBe(false)
			enabledApps.add('openbuild')
			expect(isPageLayoutServed()).toBe(true)
			enabledApps.clear()
			enabledApps.add('buildiq')
			expect(isPageLayoutServed()).toBe(true)
			expect(isPageLayoutServed(['something-else'])).toBe(false)
		} finally {
			enabledApps.clear()
			enabledApps.add('buildiq')
		}
	})
})

describe('servedLayoutDetailPage', () => {
	beforeEach(() => {
		get.mockReset()
	})

	/**
	 * Mounts the page around a base that records the props it was given.
	 *
	 * @param {object} props The page's props.
	 * @return {{seen: Array<object>}} What the base saw, render by render.
	 */
	function mount(props) {
		const seen = []
		const base = defineComponent({
			inheritAttrs: false,
			setup(_p, { attrs }) {
				return () => {
					seen.push({ ...attrs })
					return h('div')
				}
			},
		})
		const Page = servedLayoutDetailPage(base)
		createApp({ render: () => h(Page, props) }).mount(
			document.createElement('div'),
		)
		return { seen }
	}

	const settle = async () => {
		for (let i = 0; i < 5; i++) {
			await Promise.resolve()
			await nextTick()
		}
	}

	it('passes a page without servedLayout through untouched and asks nothing', async () => {
		const config = caseConfig({ objectId: 'c1', title: 'Case' })
		const { seen } = mount(config)
		await settle()
		expect(get).not.toHaveBeenCalled()
		expect(seen.at(-1)).toEqual(config)
	})

	it('renders the manifest first, then the served placement, without handing on servedLayout', async () => {
		get.mockResolvedValue({
			data: { items: [{ taskList: { panel: { placement: 'none' } } }] },
		})
		const { seen } = mount(
			caseConfig({
				objectId: 'c1',
				servedLayout: { leaf: PAGE_LAYOUT_LEAF, taskList: TARGET },
			}),
		)
		expect(sectionsOf(seen[0])).toEqual(['case-tasks', 'case-incidents'])
		await settle()
		expect(get).toHaveBeenCalledWith(
			`/apps/openregister/api/objects/dossiq/case/c1/integrations/${PAGE_LAYOUT_LEAF}`,
		)
		expect(sectionsOf(seen.at(-1))).toEqual(['case-incidents'])
		expect(seen.at(-1).servedLayout).toBeUndefined()
		expect(seen.at(-1).objectId).toBe('c1')
	})

	it('lays the served tabs over the page once the layout answers', async () => {
		get.mockResolvedValue({
			data: { items: [{ tabs: [{ id: 'decisions', label: 'Besluiten' }] }] },
		})
		const { seen } = mount(
			caseConfig({ objectId: 'c1', servedLayout: { taskList: TARGET } }),
		)
		expect(tabsOf(seen[0])[0].label).toBe('Overview')
		await settle()
		expect(tabsOf(seen.at(-1)).map((t) => t.label)).toEqual([
			'Besluiten',
			'Overview',
			'Files',
			'Tasks',
		])
		expect(sectionsOf(seen.at(-1))).toEqual(['case-tasks', 'case-incidents'])
	})

	it('keeps the manifest when buildiq does not answer', async () => {
		get.mockRejectedValue(new Error('unknown leaf'))
		const { seen } = mount(
			caseConfig({ objectId: 'c1', servedLayout: { taskList: TARGET } }),
		)
		await settle()
		expect(sectionsOf(seen.at(-1))).toEqual(['case-tasks', 'case-incidents'])
	})
})

describe('the case page declares the served layout', () => {
	it('names parts the CaseDetail config has', () => {
		const manifest = JSON.parse(
			readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
		)
		const config = manifest.pages.find((page) => page.id === 'CaseDetail').config
		expect(config.servedLayout.leaf).toBe(PAGE_LAYOUT_LEAF)
		const { tabsWidget, host, widget } = config.servedLayout.taskList
		const ids = config.widgets.map((w) => w.id)
		expect(ids).toContain(tabsWidget)
		expect(ids).toContain(host)
		const hostWidget = config.widgets.find((w) => w.id === host)
		expect(
			hostWidget.content.sections.some((s) => s.widget?.id === widget),
		).toBe(true)
		// Every placement finds the task list on the shipped page.
		for (const placement of ['side', 'tab', 'none']) {
			expect(
				applyTaskPanel(
					config,
					{ placement, tabs: [], collapsed: false },
					config.servedLayout.taskList,
				),
			).not.toBe(config)
		}
	})
})

describe('the upload fields buildiq serves (REQ-OBPL-009)', () => {
	it('reads each field once, by name, with its label, visibility and default', () => {
		expect(
			uploadFieldsOf({
				uploadFields: [
					{
						field: 'documentType',
						label: ' Soort ',
						order: 1,
						visibility: 'editable',
					},
					{
						field: 'confidentiality',
						order: 2,
						visibility: 'readOnly',
						default: 'intern',
					},
					{ field: 'confidentiality', visibility: 'editable' },
					{ key: 'title', visibility: 'hidden', default: 'Aanvraag' },
				],
			}),
		).toEqual({
			documentType: {
				label: 'Soort',
				order: 1,
				visibility: 'editable',
				default: null,
			},
			confidentiality: {
				label: '',
				order: 2,
				visibility: 'readOnly',
				default: 'intern',
			},
			title: {
				label: '',
				order: null,
				visibility: 'hidden',
				default: 'Aanvraag',
			},
		})
	})

	it('keeps a locked or hidden field without a default editable, and reads an unknown visibility as editable', () => {
		expect(
			uploadFieldsOf({
				uploadFields: [
					{ field: 'documentType', visibility: 'hidden' },
					{ field: 'direction', visibility: 'readOnly', default: '' },
					{
						field: 'title',
						visibility: 'sideways',
						default: 'X',
						order: '2',
					},
				],
			}),
		).toEqual({
			documentType: {
				label: '',
				order: null,
				visibility: 'editable',
				default: null,
			},
			direction: {
				label: '',
				order: null,
				visibility: 'editable',
				default: null,
			},
			title: { label: '', order: null, visibility: 'editable', default: 'X' },
		})
	})

	it('answers no fields for no layout, no list, or entries without a name', () => {
		expect(uploadFieldsOf(null)).toEqual({})
		expect(uploadFieldsOf({ uploadFields: 'documentType' })).toEqual({})
		expect(
			uploadFieldsOf({
				uploadFields: [
					null,
					'title',
					{ field: '' },
					{ visibility: 'hidden' },
				],
			}),
		).toEqual({})
	})

	it('asks the leaf on the case for its upload fields', async () => {
		get.mockReset()
		get.mockResolvedValue({
			data: {
				items: [
					{
						uploadFields: [
							{
								field: 'confidentiality',
								visibility: 'readOnly',
								default: 'intern',
							},
						],
					},
				],
			},
		})
		await expect(fetchCaseUploadFields('case-1')).resolves.toEqual({
			confidentiality: {
				label: '',
				order: null,
				visibility: 'readOnly',
				default: 'intern',
			},
		})
		expect(get).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/case/case-1/integrations/buildiq-page-layout',
		)
	})

	it('answers no fields when the read fails', async () => {
		get.mockReset()
		get.mockRejectedValue(new Error('404'))
		await expect(fetchCaseUploadFields('case-1')).resolves.toEqual({})
	})
})
