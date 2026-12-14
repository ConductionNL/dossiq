/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The organisation page is an instance of nextcloud-vue's
 * `cn:organisation-detail` (organisation-register-profile-adoption 2.1).
 *
 * What has to stay true, and fails silently when it does not:
 *
 *  - The instance EXPANDS. At boot `buildManifest` skips an instance that
 *    does not expand and only warns, so a missing required parameter would
 *    leave `/organisations/:id` without a page and every link to it a 404.
 *  - The register cards are the TEMPLATE's, not a copy of them, so a change
 *    to the library's cards reaches dossiq without a manifest edit.
 *  - The boot path sees the page. The specs read the expanded manifest through
 *    `helpers/expandedManifest.js`; this one also builds it the way
 *    `src/main.js` does.
 *
 * @spec openspec/changes/archive/2026-12-01-organisation-register-profile-adoption/tasks.md
 */

import { LIBRARY_PAGE_TEMPLATES } from '@conduction/nextcloud-vue/src/pageTemplates/index.js'
import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { expandPageTemplates } from '@conduction/nextcloud-vue/src/utils/expandPageTemplates.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { expandedManifest, expandManifest } from './helpers/expandedManifest.js'

const ROOT = path.resolve(__dirname, '../..')
const raw = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const template = LIBRARY_PAGE_TEMPLATES['cn:organisation-detail']
const instance = (raw.pageInstances || []).find(
	(entry) => entry.params?.id === 'OrganisationDetail',
)
const page = expandedManifest().pages.find((p) => p.id === 'OrganisationDetail')
const widget = (id) => page.config.widgets.find((w) => w.id === id)
const templateWidget = (id) => template.page.config.widgets.find((w) => w.id === id)

describe('OrganisationDetail as an instance of cn:organisation-detail', () => {
	it('is declared as an instance, not as a page of its own', () => {
		expect(instance).toBeDefined()
		expect(instance.templateRef).toBe('cn:organisation-detail')
		expect(instance.register).toBe('dossiq')
		expect(instance.schema).toBe('kvkCompany')
		expect(raw.pages.find((p) => p.id === 'OrganisationDetail')).toBeUndefined()
	})

	it('supplies every parameter the template requires and no undeclared one', () => {
		const declared = new Set(template.params.map((param) => param.name))
		const required = template.params
			.filter((param) => param.required)
			.map((param) => param.name)
		const given = {
			register: instance.register,
			schema: instance.schema,
			...instance.params,
		}
		for (const name of required) {
			expect(given, name).toHaveProperty(name)
		}
		for (const name of Object.keys(instance.params)) {
			expect(declared.has(name), name).toBe(true)
		}
	})

	it('expands without an error', () => {
		const result = expandPageTemplates(raw, { throwOnError: false })
		expect(result.errors).toEqual([])
		expect(result.expandedCount).toBe(1)
	})

	it('is the organisation page on its route, over the company schema', () => {
		expect(page.route).toBe('/organisations/:id')
		expect(page.type).toBe('detail')
		expect(page.config.register).toBe('dossiq')
		expect(page.config.schema).toBe('kvkCompany')
	})

	it('takes the register cards from the template', () => {
		for (const id of [
			'org-establishments',
			'org-officers',
			'org-beneficial-owners',
			'org-related',
		]) {
			expect(widget(id), id).toEqual(templateWidget(id))
		}
		const facts = widget('org-key-facts').content.fields
		expect(facts[0]).toEqual({ path: 'kvkNumber', label: 'KvK number' })
		expect(facts[1]).toEqual({ path: 'legalForm', label: 'Legal form' })
		expect(facts.slice(2).map((field) => field.path)).toEqual(
			templateWidget('org-key-facts')
				.content.fields.slice(2)
				.filter((field) => typeof field === 'object')
				.map((field) => field.path),
		)
	})

	it('drops the template cards dossiq draws with its own ids', () => {
		for (const id of ['org-cases', 'org-history', 'org-panels']) {
			expect(widget(id), id).toBeUndefined()
		}
		expect(page.config.layout.map((cell) => cell.widgetId)).toEqual([
			'contact-panels',
		])
		for (const id of [
			'contact-panels',
			'contact-open-cases',
			'contact-history',
			'org-contact-persons',
		]) {
			expect(widget(id), id).toBeDefined()
		}
	})

	it('names every widget the tabs, the layout and the side column point at', () => {
		const ids = new Set(page.config.widgets.map((w) => w.id))
		const tabs = widget('contact-panels').content.tabs
		const pointed = [
			...page.config.layout.map((cell) => cell.widgetId),
			...tabs.flatMap(
				(tab) => tab.widgetIds || (tab.widgetId ? [tab.widgetId] : []),
			),
			...page.config.sideColumn.filter((entry) => typeof entry === 'string'),
		]
		for (const id of pointed) {
			expect(ids.has(id), id).toBe(true)
		}
	})

	it('keeps the header the dossiq boards draw: no register-number chip, no legal-status pill', () => {
		expect(page.config.headerFields).toEqual([])
		expect(page.config.statusPill.values).toEqual([])
		expect(page.config.typePill).toEqual({ field: 'legalForm', variant: 'teal' })
		expect(page.config.headerMeta.count).toBe('open')
	})

	it('is on the manifest the app boots', () => {
		const built = buildManifest(raw, [], {})
		expect(built.pages.find((p) => p.id === 'OrganisationDetail')).toEqual(page)
		expect(built.pageInstances).toBeUndefined()
	})
})

describe('the expanded-manifest helper', () => {
	it('leaves a manifest without instances as it is', () => {
		const plain = { pages: [{ id: 'A', route: '/a', type: 'index' }] }
		expect(expandManifest(plain).pages).toEqual(plain.pages)
	})

	it('refuses an instance that does not expand, naming it', () => {
		const broken = {
			pages: [],
			pageInstances: [
				{ templateRef: 'cn:organisation-detail', params: { id: 'Broken' } },
			],
		}
		expect(() => expandManifest(broken)).toThrow(/requires parameter/)
	})
})
