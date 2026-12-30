/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The navigation's dedup and grouping, read off the menu the layout files
 * build: one "My work" group without a duplicate child, the work surfaces
 * under it in the full structure, no substitution entry, and the reports as
 * one Reports page in the settings foldout.
 *
 * @spec openspec/specs/nav-dedup-and-grouping/spec.md
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { buildProfiledManifest } from '../../src/utils/structureProfile.js'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}

const base = readJson('src', 'manifest.json')
const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))

function build(layout) {
	return buildProfiledManifest(
		buildManifest,
		base,
		fragments,
		readJson('src', layout),
	)
}
const full = build('menu-layout.json')
const simple = build('menu-layout.simple.json')

/**
 * Every menu entry, nested ones included.
 *
 * @param {Array<object>} menu The built menu.
 * @return {Array<object>} The entries.
 */
function flatten(menu) {
	return menu.flatMap((item) => [item, ...flatten(item.children ?? [])])
}

function mainNav(manifest) {
	return manifest.menu.filter((item) => (item.section ?? '') === '')
}

const WORK_SURFACES = [
	'Queue',
	'PersonalQueueMenu',
	'EndOfDayMenu',
	'MyWork',
	'Cases',
	'Tasks',
	'CaseObjectsMenu',
	'WorkflowBoard',
]

describe('the My work group (REQ-PNDG-001, REQ-PNDG-003)', () => {
	const group = full.menu.find((item) => item.id === 'WorkGroup')
	const child = (id) => group.children.find((item) => item.id === id)

	it('has no child labelled My work, and names its two case lists apart', () => {
		expect(group.label).toBe('My work')
		expect(group.children.map((item) => item.label)).not.toContain('My work')
		expect(child('MyWork').label).toBe('Assigned to me')
		expect(child('MyWork').route).toBe('Cases')
		expect(JSON.stringify(child('MyWork'))).toContain('default:my-work')
		expect(child('Cases').label).toBe('All cases')
		expect(child('Cases').route).toBe('Cases')
	})

	it('holds the eight work surfaces, none of them top-level, each on its own route', () => {
		const declared = flatten([
			...base.menu,
			...fragments.flatMap((f) => f.menu ?? []),
		])
		expect(group.children.map((item) => item.id).sort()).toEqual(
			[...WORK_SURFACES].sort(),
		)
		const topLevel = full.menu.map((item) => item.id)
		for (const id of WORK_SURFACES) {
			expect(topLevel, id).not.toContain(id)
			const original = declared.find((item) => item.id === id)
			expect(child(id).route, id).toEqual(original.route)
		}
	})
})

describe('no substitution entry (REQ-PNDG-002)', () => {
	it.each([
		['full', full],
		['simple', simple],
	])('the %s structure renders none', (_name, manifest) => {
		const substitution = flatten(manifest.menu).filter(
			(item) =>
				/substitut/i.test(item.label ?? '')
				|| item.id === 'SubstitutionAdminMenu',
		)
		expect(substitution).toEqual([])
	})
})

describe('Reports is one page of cards (REQ-PNDG-004)', () => {
	it.each([
		['full', full],
		['simple', simple],
	])(
		'the %s structure offers Reports in the settings foldout only',
		(_name, manifest) => {
			const reports = manifest.menu.find(
				(item) => item.id === 'AnalyticsGroup',
			)
			expect(reports.label).toBe('Reports')
			expect(reports.route).toBe('Reports')
			expect(reports.section).toBe('settings')
			const main = flatten(mainNav(manifest)).map((item) => item.id)
			for (const id of [
				'AnalyticsGroup',
				'Analytics',
				'TermijnDashboardMenu',
				'ProcessMiningDashboardMenu',
			]) {
				expect(main, id).not.toContain(id)
			}
			const routes = Object.fromEntries(
				manifest.pages.map((page) => [page.id, page.route]),
			)
			expect(routes.Reports).toBe('/reports')
			expect(routes.Doorlooptijd).toBe('/doorlooptijd')
			expect(routes.TermijnDashboard).toBe('/termijn-dashboard')
			expect(routes.ProcessMiningDashboard).toBe('/process-mining')
		},
	)
})

describe('one manifest carries both structures (REQ-PNDG-008)', () => {
	it('builds the full structure exactly as buildManifest builds it from the layout file', () => {
		const plain = buildManifest(
			base,
			fragments,
			readJson('src', 'menu-layout.json'),
		)
		expect(full.menu).toEqual(plain.menu)
		expect(full.pages.map((page) => [page.id, page.route])).toEqual(
			plain.pages.map((page) => [page.id, page.route]),
		)
		expect(full.menu).toHaveLength(32)
	})

	it('holds the same pages, with the same ids and routes, in both structures', () => {
		const ids = (manifest) => manifest.pages.map((page) => page.id)
		const routes = (manifest) =>
			Object.fromEntries(manifest.pages.map((page) => [page.id, page.route]))
		expect(new Set(ids(full)).size).toBe(ids(full).length)
		expect(ids(simple)).toEqual(ids(full))
		expect(routes(simple)).toEqual(routes(full))
		expect(ids(full)).toHaveLength(78)
	})
})

describe('the Tasks page and its menu place', () => {
	it.each([
		['full', full],
		['simple', simple],
	])('keeps /tasks as the Tasks index page in the %s structure', (_name, manifest) => {
		const page = manifest.pages.find((candidate) => candidate.id === 'Tasks')

		expect(page).toBeDefined()
		expect(page.route).toBe('/tasks')
		expect(page.type).toBe('index')
	})

	it('puts Tasks under the Cases caption of the simple menu, after Board and before Objects', () => {
		const ids = mainNav(simple).map((item) => item.id)

		expect(ids.indexOf('Tasks')).toBeGreaterThan(ids.indexOf('CasesCaption'))
		expect(ids.indexOf('Tasks')).toBeGreaterThan(ids.indexOf('WorkflowBoard'))
		expect(ids.indexOf('Tasks')).toBeLessThan(ids.indexOf('CaseObjectsMenu'))
		expect(ids.indexOf('Tasks')).toBeLessThan(ids.indexOf('RelationsCaption'))
	})
})
