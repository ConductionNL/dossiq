/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The La Frankendesk example set's overlay: the navigation of board
 * frankendesk/Sidebar and the case list of board frankendesk/DqCases, as
 * configuration over the simple structure profile.
 *
 * @spec openspec/changes/frankendesk-my-cases-list/specs/example-set-case-list/spec.md
 * @spec openspec/specs/example-set-case-list/spec.md
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import {
	buildProfiledManifest,
	OVERLAY_SETTING,
	withProfileOverlay,
} from '../../src/utils/structureProfile.js'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}
const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))
const simpleFile = readJson('src', 'menu-layout.simple.json')
function build(file) {
	return buildProfiledManifest(
		buildManifest,
		readJson('src', 'manifest.json'),
		fragments,
		file,
	)
}
const en = readJson('l10n', 'source', 'en.json').translations
const nl = readJson('l10n', 'source', 'nl.json').translations

const set = readJson('lib', 'Settings', 'example-sets', 'frankendesk.json')
const entry = (set.appConfig || []).find((item) => item.key === OVERLAY_SETTING)
const overlay = () => JSON.parse(entry.value)
function view() {
	return build(withProfileOverlay(simpleFile, overlay()))
		.pages.find((page) => page.id === 'Cases')
		.config.defaultSavedViews.find((item) => item.slug === 'my-caseload')
}

describe("the frankendesk example set's overlay", () => {
	it('is a JSON object of keys the PHP half keeps', () => {
		expect(typeof entry?.value).toBe('string')
		expect(
			Object.keys(overlay()).every((key) =>
				[
					'menu',
					'removals',
					'settingsSection',
					'integrationsSection',
					'pages',
					'relocations',
					'nav',
				].includes(key),
			),
		).toBe(true)
	})

	it("opens My cases on the reader's own cases in the case list, and drops Objects", () => {
		const manifest = build(withProfileOverlay(simpleFile, overlay()))
		const mine = manifest.menu.find((item) => item.id === 'WorkGroup')
		expect(mine.label).toBe('My cases')
		expect(mine.route).toBe('Cases')
		expect(mine.query).toEqual({ savedView: 'default:my-caseload' })
		expect(
			manifest.menu.find((item) => item.id === 'CaseObjectsMenu'),
		).toBeUndefined()
	})

	it('draws the columns and tabs of board DqCases', () => {
		const myCases = view()
		expect(myCases.filters).toEqual({})
		expect(myCases.overrides.title).toBe('My cases')
		expect(myCases.overrides.columns.map((col) => col.label)).toEqual([
			'Case',
			'Organisation',
			'Step',
			'Status',
			'Deadline',
			'Case handler',
		])
		const ids = myCases.overrides.columns.map((col) => col.id || col.key)
		expect(new Set(ids).size).toBe(ids.length)
		expect(myCases.overrides.quickFilters.map((tab) => tab.label)).toEqual([
			'Open (state)',
			'Waiting on the organisation',
			'Completed',
			'All',
		])
		expect(
			myCases.overrides.quickFilters.every((tab) => tab.showCount === true),
		).toBe(true)
	})

	it("switches between the reader's, the team's and all cases beside the tabs", () => {
		const { segmentFilters, segmentFiltersLabel } = view().overrides
		expect(segmentFilters.map((entry) => entry.label)).toEqual([
			'My cases',
			'Team workplaces',
			'All',
		])
		expect(segmentFilters[0]).toEqual({
			label: 'My cases',
			filter: { assignee: '@me' },
			default: true,
		})
		expect(segmentFilters[1].filter).toEqual({ assignedGroup: '@myTeam' })
		expect(segmentFilters[2].filter).toEqual({})
		expect(segmentFiltersLabel).toBe('Whose cases')
	})

	it('draws the state tabs as underlined tabs on a row of their own above the switch', () => {
		expect(view().overrides.quickFilterStyle).toBe('tabs')
		expect(view().overrides.quickFilterPlacement).toBe('row')
	})

	it('draws no bulk band before a selection, no view switch and no Filter button, as the board', () => {
		const { overrides } = view()
		expect(overrides.bulkBandAlways).toBe(false)
		expect(overrides.viewModes).toEqual(['table'])
		expect(overrides.viewSwitch).toEqual(['table'])
		expect(overrides.sidebar).toEqual({ enabled: false })
	})

	it('draws Columns, Export and New case beside the title, as the board', () => {
		expect(view().overrides.headerButtons).toEqual([
			{ action: 'columns', variant: 'tertiary', icon: 'FilterVariant' },
			{
				action: 'export',
				label: 'Export',
				icon: 'Upload',
				variant: 'tertiary',
			},
			{ action: 'add', variant: 'primary' },
		])
	})

	it('draws no row actions column and no filters on the column heads, as the board', () => {
		const { overrides } = view()
		expect(overrides.actions).toEqual([])
		expect(overrides.showEditAction).toBe(false)
		expect(overrides.showCopyAction).toBe(false)
		expect(overrides.showDeleteAction).toBe(false)
		expect(overrides.headerFilters).toBe(false)
	})

	it('draws the case type, status and sort selects after the segment switch, as the board', () => {
		expect(view().overrides.filterSelects).toEqual([
			{
				field: 'caseType',
				label: 'Case type',
				source: {
					register: 'dossiq',
					schema: 'caseType',
					labelField: 'title',
				},
			},
			{ kind: 'quickFilters', label: 'Status' },
			{
				kind: 'sort',
				label: 'Sort',
				options: [{ value: 'deadline', label: 'Deadline' }],
			},
		])
	})

	it('counts in the line under the title only the tokens it fills', () => {
		const { countText, countValues } = view().overrides
		const tokens = [...countText.matchAll(/\{([a-zA-Z]+)\}/g)].map(
			(match) => match[1],
		)
		expect(tokens.sort()).toEqual(Object.keys(countValues).sort())
		for (const value of Object.values(countValues)) {
			expect(value.filter.assignee).toBe('@me')
		}
	})

	it('writes only English source strings Dossiq translates into Dutch', () => {
		const myCases = view()
		const strings = [
			myCases.name,
			myCases.description,
			myCases.overrides.title,
			myCases.overrides.headerMeta,
			myCases.overrides.segmentFiltersLabel,
			...myCases.overrides.segmentFilters.map((entry) => entry.label),
			...myCases.overrides.filterSelects.map((entry) => entry.label),
			...myCases.overrides.filterSelects.flatMap((entry) =>
				(entry.options || []).map((option) => option.label),
			),
			myCases.overrides.countText,
			myCases.overrides.searchPlaceholder,
			...myCases.overrides.headerButtons
				.filter((button) => button.label)
				.map((button) => button.label),
			...myCases.overrides.columns.map((col) => col.label),
			...myCases.overrides.quickFilters.map((tab) => tab.label),
			...overlay()
				.menu.filter((item) => item.label)
				.map((item) => item.label),
		]
		for (const text of strings) {
			expect(en[text], text).toBeTruthy()
			expect(nl[text], text).toBeTruthy()
			if (text !== 'Status') {
				expect(nl[text], text).not.toBe(text)
			}
		}
	})

	it('draws the navigation words and icons of board Sidebar', () => {
		const manifest = build(withProfileOverlay(simpleFile, overlay()))
		const item = (id) => manifest.menu.find((entry) => entry.id === id)
		expect(item('Queue').label).toBe('Team work queue')
		expect(item('CasesCaption').label).toBe('Shared workplaces')
		expect(item('CaseTypesMenu').icon).toBe('Book')
		expect(item('Contacts').label).toBe('Persons')
		expect(item('Contacts').icon).toBe('Account')
		expect(item('Documentation').label).toBe('Help')
		expect(manifest.nav.settingsLabel).toBe('Settings')
		expect(item('WorkGroup').count).toEqual({
			register: 'dossiq',
			schema: 'case',
			filter: {
				assignee: '@me',
				isFinalStatus: false,
				statusHiddenInLists: false,
				isDraft: false,
				isTemplate: false,
			},
		})
		expect(item('Queue').count).toEqual({
			register: 'dossiq',
			schema: 'case',
			filter: {
				assignedGroup: '@myTeam',
				isFinalStatus: false,
				statusHiddenInLists: false,
				isDraft: false,
				isTemplate: false,
			},
		})
		expect(item('WorkGroup').counterVariant).toBeUndefined()
		for (const text of [
			'Team work queue',
			'Shared workplaces',
			'Persons',
			'Help',
			'Settings',
		]) {
			expect(en[text], text).toBe(text)
			expect(nl[text], text).toBeTruthy()
			expect(nl[text], text).not.toBe(text)
		}
		expect(nl['Team work queue']).toBe('Werkvoorraad team')
		expect(nl.Persons).toBe('Personen')
		expect(nl.Help).toBe('Hulp')
		expect(nl.Settings).toBe('Instellingen')
	})

	it('ships the two views board Sidebar pins under My views', () => {
		const views = build(withProfileOverlay(simpleFile, overlay())).pages.find(
			(page) => page.id === 'Cases',
		).config.defaultSavedViews
		const onboardings = views.find(
			(item) => item.slug === 'onboardings-this-month',
		)
		const waiting = views.find((item) => item.slug === 'awaiting-organisation')
		expect(onboardings.filters).toEqual({
			caseType: '20a2df1a-202e-5e1f-a716-16fcb279025f',
			'deadline[gte]': '@monthStart',
			'deadline[lte]': '@monthEnd',
		})
		expect(waiting.filters).toEqual({
			isFinalStatus: false,
			waitingOnApplicant: true,
		})
		const caseType = readJson(
			'lib',
			'Settings',
			'packages',
			'organisatie-onboarding',
			'case-type.json',
		).caseType
		expect(caseType.id).toBe(onboardings.filters.caseType)
		expect(nl[onboardings.name]).toBe('Onboardings deze maand')
		expect(nl[waiting.name]).toBe('Wacht op de organisatie')
		for (const view of [onboardings, waiting]) {
			expect(en[view.name]).toBe(view.name)
			expect(nl[view.description]).toBeTruthy()
		}
	})
})

describe('the La Frankendesk case page header (board frankendesk/DqCase)', () => {
	const page = () =>
		build(withProfileOverlay(simpleFile, overlay())).pages.find(
			(item) => item.id === 'CaseDetail',
		)

	it('draws the breadcrumb above, plain facts and the actions under the line', () => {
		const config = page().config
		expect(config).toMatchObject({
			breadcrumbPlacement: 'above',
			headerActionsBelow: true,
			headerFieldsPlain: true,
			editInMenu: true,
			headerLine: '{description}',
		})
		expect(config.headerFields[0]).toBe('identifier')
		expect(config.headerFields[1]).toMatchObject({
			key: 'step',
			format: 'steps',
		})
		expect(config.headerFields[1].widgetProps.text).toBe(
			'stap {current} van {total}',
		)
		expect(nl[config.headerFields[2].text]).toBe('behandelaar {assignee|user}')
	})

	it('keeps the rest of the case page config', () => {
		expect(page().config.register).toBeTruthy()
		expect(page().config.layout.length).toBeGreaterThan(0)
	})
})
