// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The case type's Decisions section offers the engines filinq reports, keeps
 * a stored engine filinq no longer reports, and writes only the template and
 * engine of each kind (decision-templates-render-through-a-vendor 2.3).
 *
 * @spec openspec/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it } from 'vitest'
import CaseTypeDecisionsWidget from '../../src/components/caseType/CaseTypeDecisionsWidget.vue'
import {
	decisionDocumentsPayload,
	decisionRowsFrom,
	engineOptions,
	enginesFrom,
} from '../../src/services/caseTypeDecisionEngines.js'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => fs.readFileSync(path.join(ROOT, file), 'utf8')

const ENGINES = {
	results: [
		{ id: 'filinq', name: 'Filinq', type: 'filinq' },
		{ id: 'vendor:smartdocuments', name: 'SmartDocuments', type: 'vendor' },
	],
}

const CASE_TYPE = {
	id: 'ct-1',
	decisionDocuments: {
		omgevingsvergunning: {
			template: 'Beschikking omgevingsvergunning',
			engine: 'vendor:xential',
			signed: true,
			decisionKind: 'Beschikking omgevingsvergunning',
		},
		ontvangst: { template: 'Ontvangstbevestiging', remedyRequired: false },
	},
}

const stubs = {
	NcButton: { template: '<button @click="$emit(\'click\')"><slot /></button>' },
	NcLoadingIcon: true,
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		template: '<input />',
	},
	NcSelect: {
		name: 'NcSelect',
		props: ['modelValue', 'options', 'inputLabel'],
		template: '<div />',
	},
}

/**
 * Answer the two reads the widget makes.
 *
 * @param {object|Error} engines What filinq answers, an Error when it does not.
 */
function answer(engines) {
	axios.get.mockImplementation((url) => {
		if (url.includes('/apps/filinq/api/templates/engines')) {
			return engines instanceof Error
				? Promise.reject(engines)
				: Promise.resolve({ data: engines })
		}
		return Promise.resolve({ data: CASE_TYPE })
	})
}

beforeEach(() => {
	axios.get.mockReset()
	axios.patch.mockReset()
})

describe('the engines and rows', () => {
	it('keeps only well-formed engines from filinq, once each', () => {
		expect(
			enginesFrom({
				results: [
					...ENGINES.results,
					{ id: 'vendor:smartdocuments', name: 'again' },
					{ id: 'nonsense', name: 'Nonsense' },
				],
			}).map((e) => e.id),
		).toEqual(['filinq', 'vendor:smartdocuments'])
		expect(enginesFrom({})).toBeNull()
	})

	it('reads one row per kind, filinq when none is named', () => {
		expect(decisionRowsFrom(CASE_TYPE)).toEqual([
			{
				kind: 'omgevingsvergunning',
				label: 'Beschikking omgevingsvergunning',
				template: 'Beschikking omgevingsvergunning',
				engine: 'vendor:xential',
			},
			{
				kind: 'ontvangst',
				label: 'ontvangst',
				template: 'Ontvangstbevestiging',
				engine: 'filinq',
			},
		])
		expect(decisionRowsFrom({})).toEqual([])
	})

	it('keeps a stored engine filinq no longer reports, marked unavailable', () => {
		const options = engineOptions(enginesFrom(ENGINES), 'vendor:xential')
		expect(options.map((o) => [o.id, o.available])).toEqual([
			['filinq', true],
			['vendor:smartdocuments', true],
			['vendor:xential', false],
		])
	})

	it('invents no vendor when filinq did not answer', () => {
		expect(engineOptions(null, 'filinq').map((o) => o.id)).toEqual(['filinq'])
		expect(engineOptions(null, 'vendor:xential').map((o) => o.id)).toEqual([
			'filinq',
			'vendor:xential',
		])
	})

	it('writes the template and engine and keeps every other key', () => {
		const rows = decisionRowsFrom(CASE_TYPE)
		rows[0].engine = 'vendor:smartdocuments'
		rows[1].template = ''
		expect(decisionDocumentsPayload(CASE_TYPE, rows)).toEqual({
			decisionDocuments: {
				omgevingsvergunning: {
					template: 'Beschikking omgevingsvergunning',
					engine: 'vendor:smartdocuments',
					signed: true,
					decisionKind: 'Beschikking omgevingsvergunning',
				},
				ontvangst: { remedyRequired: false, engine: 'filinq' },
			},
		})
	})

	it('names an engine by its id when filinq gives it no name', () => {
		expect(enginesFrom({ results: [{ id: 'vendor:xential', type: 'vendor' }] })).toEqual([
			{ id: 'vendor:xential', name: 'vendor:xential', type: 'vendor' },
		])
	})

	it('writes filinq for a row whose engine was left empty', () => {
		expect(
			decisionDocumentsPayload({}, [{ kind: 'ontvangst', template: 'T', engine: '' }]),
		).toEqual({ decisionDocuments: { ontvangst: { engine: 'filinq', template: 'T' } } })
	})

	it('refuses an engine the register would refuse', () => {
		const rows = decisionRowsFrom(CASE_TYPE)
		rows[0].engine = 'smartdocuments'
		expect(() => decisionDocumentsPayload(CASE_TYPE, rows)).toThrow(
			/neither filinq nor vendor/,
		)
	})
})

describe('the Decisions section', () => {
	it('offers the engines filinq reports and saves a vendor choice', async () => {
		answer(ENGINES)
		axios.patch.mockImplementation((url, body) =>
			Promise.resolve({ data: { ...CASE_TYPE, ...body } }),
		)
		const wrapper = mount(CaseTypeDecisionsWidget, {
			global: { stubs, mocks: { $route: { params: { id: 'ct-1' } } } },
		})
		await flushPromises()

		const selects = wrapper.findAllComponents({ name: 'NcSelect' })
		expect(selects).toHaveLength(2)
		expect(selects[1].props('options').map((o) => o.id)).toEqual([
			'filinq',
			'vendor:smartdocuments',
		])
		expect(selects[0].props('modelValue').label).toBe(
			'vendor:xential (not available)',
		)

		selects[0].vm.$emit('update:modelValue', {
			id: 'vendor:smartdocuments',
			label: 'SmartDocuments',
		})
		await wrapper
			.find('[data-testid="case-type-decisions-save"]')
			.trigger('click')
		await flushPromises()

		const [url, body] = axios.patch.mock.calls[0]
		expect(url).toContain('/apps/openregister/api/objects/dossiq/caseType/ct-1')
		expect(body.decisionDocuments.omgevingsvergunning.engine).toBe(
			'vendor:smartdocuments',
		)
		expect(body.decisionDocuments.omgevingsvergunning.signed).toBe(true)
		expect(wrapper.text()).toContain('Decisions saved.')
	})

	it('says so when filinq does not answer', async () => {
		answer(new Error('404'))
		const wrapper = mount(CaseTypeDecisionsWidget, {
			global: { stubs, mocks: { $route: { params: { id: 'ct-1' } } } },
		})
		await flushPromises()

		expect(
			wrapper.find('[data-testid="case-type-decisions-source"]').text(),
		).toContain('Filinq did not answer')
		const options = wrapper
			.findAllComponents({ name: 'NcSelect' })[1]
			.props('options')
		expect(options.map((o) => o.id)).toEqual(['filinq'])
	})

	it('shows the refusal sentence when the save is refused', async () => {
		answer(ENGINES)
		axios.patch.mockRejectedValue({
			response: { data: { message: 'Engine refused' } },
		})
		const wrapper = mount(CaseTypeDecisionsWidget, {
			global: { stubs, mocks: { $route: { params: { id: 'ct-1' } } } },
		})
		await flushPromises()
		await wrapper
			.find('[data-testid="case-type-decisions-save"]')
			.trigger('click')
		await flushPromises()

		expect(
			wrapper.find('[data-testid="case-type-decisions-error"]').text(),
		).toBe('Engine refused')
	})
})

describe('its place on the case type page', () => {
	const manifest = JSON.parse(read('src/manifest.json'))
	const page = manifest.pages.find((p) => p.id === 'CaseTypeDetail')
	const simple = JSON.parse(read('src/menu-layout.simple.json')).pages.find(
		(p) => p.id === 'CaseTypeDetail',
	)

	it('is a widget with a cell and a slot in the full profile', () => {
		expect(
			page.config.widgets.find((w) => w.id === 'case-type-decisions')?.type,
		).toBe('custom')
		expect(
			page.config.layout.some((c) => c.widgetId === 'case-type-decisions'),
		).toBe(true)
		expect(page.slots['widget-case-type-decisions']).toBe(
			'CaseTypeDecisionsWidget',
		)
		expect(read('src/registry.js')).toContain('CaseTypeDecisionsWidget: {')
	})

	it('sits on the overflow Properties tab of the simple profile, which no board draws', () => {
		const tabs = simple.configAppend.widgets[0].content.tabs
		const properties = tabs.find((t) => t.id === 'properties')
		expect(properties.overflow).toBe(true)
		expect(properties.widgetIds).toContain('case-type-decisions')
		expect(tabs.find((t) => t.id === 'statuses').widgetIds).not.toContain(
			'case-type-decisions',
		)
		expect(simple.configPatch.widgets['case-type-decisions'].type).toBe(
			'CaseTypeDecisionsWidget',
		)
	})
})
