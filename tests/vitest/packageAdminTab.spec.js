// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A package's admin tab: one card with a row per list the package declares
 * (count and state); Open unfolds the items it installed here, each opening
 * the editor the app has for it.
 *
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */

import { mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

// The shared stub leaves %n in place; the real translatePlural fills in the count.
vi.mock('@nextcloud/l10n', async (importOriginal) => {
	const actual = await importOriginal()
	return {
		...actual,
		translatePlural: (app, singular, plural, count) =>
			(count === 1 ? singular : plural).replace(/%n/g, String(count)),
	}
})
import PackageAdminTab from '../../src/views/settings/components/PackageAdminTab.vue'
import {
	PACKAGE_LISTS,
	packageItemStatus,
	packageItemUrl,
	packageListLabel,
	packageListState,
	packageTabsOf,
} from '../../src/utils/packageAdminTab.js'

const ROOT = path.resolve(__dirname, '../..')
const vth = JSON.parse(
	fs.readFileSync(
		path.join(ROOT, 'lib/Settings/packages/vth/package.json'),
		'utf8',
	),
)

const stubs = {
	CnSettingsSection: {
		props: ['name', 'description'],
		template: '<section :data-name="name"><h3>{{ name }}</h3><slot /></section>',
	},
}

const pkg = {
	id: 'vth',
	title: 'VTH',
	version: '1.4.0',
	lists: {
		caseTypes: [{ id: 'ct-1', title: 'Sloopmelding', status: '' }],
		flows: [
			{ id: 'fl-1', title: 'Handhavingstraject', status: 'published' },
			{ id: 'fl-2', title: '', status: 'draft' },
		],
		templates: [],
		checklists: [{ id: 'ck-1', title: 'Fundering', status: 'active' }],
	},
}

describe('the VTH package declares its tab', () => {
	it('titles it VTH and lists all six kinds of configuration', () => {
		expect(vth.adminTab).toEqual({ title: 'VTH', lists: PACKAGE_LISTS })
		// At least the version that added the tab; a later package fix bumps it
		// again (1.4.1), and the importer skips a package whose version is unchanged.
		const [major, minor] = vth.version.split('.').map(Number)
		expect(major > 1 || (major === 1 && minor >= 4)).toBe(true)
	})
})

describe('what a package tab reads', () => {
	it('makes one tab per listed package, titled as the package declares', () => {
		expect(
			packageTabsOf([
				{ id: 'vth', title: 'VTH' },
				{ id: 'woo' },
				{ title: 'no id' },
				null,
			]),
		).toEqual([
			{ id: 'vth', label: 'VTH' },
			{ id: 'woo', label: 'woo' },
		])
		expect(packageTabsOf(undefined)).toEqual([])
	})

	it('opens case types and flows in their own editor, and fee rules and connections where they are kept', () => {
		expect(packageItemUrl('caseTypes', 'ct 1')).toBe(
			'/index.php/apps/dossiq/settings/case-types/ct%201',
		)
		expect(packageItemUrl('flows', 'fl-1')).toBe(
			'/index.php/apps/dossiq/flows/fl-1',
		)
		expect(packageItemUrl('feeRules', 'f')).toBe(
			'/index.php/apps/shillinq/overheid/fee-schedules',
		)
		expect(packageItemUrl('connections', 'c')).toBe(
			'/index.php/apps/dossiq/settings/integrations',
		)
		expect(packageItemUrl('templates', 't')).toBe('')
		expect(packageItemUrl('checklists', 'k')).toBe('')
		expect(packageItemUrl('constructor', 'k')).toBe('')
		expect(packageItemUrl('toString', 'k')).toBe('')
	})

	it('names each list and each status', () => {
		expect(PACKAGE_LISTS.map(packageListLabel)).toEqual([
			'Case types',
			'Flows',
			'Fee rules',
			'Templates',
			'Connections',
			'Inspection checklists',
		])
		expect(packageListLabel('other')).toBe('other')
		expect(
			['draft', 'published', 'active', 'paused', undefined].map(
				packageItemStatus,
			),
		).toEqual(['Draft', 'Published', 'Active', 'paused', ''])
	})
})

describe('the package tab', () => {
	it('draws one card with a row per declared list: its count and its draft or published state', () => {
		const wrapper = mount(PackageAdminTab, { props: { pkg }, global: { stubs } })

		expect(
			wrapper
				.findAll('section')
				.map((section) => section.attributes('data-name')),
		).toEqual(['Installed by VTH 1.4.0'])
		const rows = wrapper.findAll('tr.dq-package-tab__row')
		expect(rows.map((row) => row.attributes('data-testid'))).toEqual([
			'package-list-caseTypes',
			'package-list-flows',
			'package-list-templates',
			'package-list-checklists',
		])
		const cells = (row) =>
			row
				.findAll('td')
				.slice(0, 3)
				.map((cell) => cell.text())
		expect(cells(rows[0])).toEqual(['Case types', '1', ''])
		expect(cells(rows[1])).toEqual(['Flows', '2', '1 published · 1 draft'])
		expect(cells(rows[2])).toEqual(['Templates', '0', 'Nothing loaded'])
		expect(rows[2].find('[data-testid="package-open-templates"]').exists()).toBe(
			false,
		)
		expect(wrapper.findAll('[data-testid^="package-item-"]')).toHaveLength(0)
	})

	it('unfolds a list on Open, each item opening its editor where the app has one', async () => {
		const wrapper = mount(PackageAdminTab, { props: { pkg }, global: { stubs } })

		const open = wrapper.find('[data-testid="package-open-flows"]')
		expect(open.attributes('aria-expanded')).toBe('false')
		await open.trigger('click')
		expect(open.attributes('aria-expanded')).toBe('true')
		const flows = wrapper.findAll('[data-testid="package-item-flows"]')
		expect(flows.map((row) => row.text())).toEqual([
			'HandhavingstrajectPublished',
			'fl-2Draft',
		])
		expect(flows[0].find('a').attributes('href')).toBe(
			'/index.php/apps/dossiq/flows/fl-1',
		)

		await wrapper.find('[data-testid="package-open-caseTypes"]').trigger('click')
		expect(
			wrapper
				.find('[data-testid="package-item-caseTypes"] a')
				.attributes('href'),
		).toBe('/index.php/apps/dossiq/settings/case-types/ct-1')
		await wrapper
			.find('[data-testid="package-open-checklists"]')
			.trigger('click')
		expect(
			wrapper.find('[data-testid="package-item-checklists"] a').exists(),
		).toBe(false)

		await open.trigger('click')
		expect(wrapper.findAll('[data-testid="package-item-flows"]')).toHaveLength(0)
	})

	it('words the state of a list', () => {
		expect(packageListState([])).toBe('Nothing loaded')
		expect(packageListState(undefined)).toBe('Nothing loaded')
		expect(packageListState([{ status: 'active' }, { status: '' }])).toBe('')
		expect(
			packageListState([
				{ status: 'published' },
				{ status: 'draft' },
				{ status: 'draft' },
			]),
		).toBe('1 published · 2 drafts')
	})

	it('draws nothing for a package that lists nothing', () => {
		const wrapper = mount(PackageAdminTab, {
			props: { pkg: { id: 'x', title: 'X' } },
			global: { stubs },
		})
		expect(wrapper.findAll('section')).toHaveLength(0)
	})
})
