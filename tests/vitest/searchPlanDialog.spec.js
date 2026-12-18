// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The search plan of a Woo request.
 *
 * Record stays off until whose files, which systems, the period and the terms
 * are all given; the plan is sent to dossiq's PUT /woo/plan; and the history
 * is the plan's OpenRegister audit trail.
 *
 * @spec openspec/specs/woo-case-type/spec.md#requirement-a-search-plan-is-recorded-before-collection-req-wrc-001
 */

import { flushPromises, mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import SearchPlanDialog from '../../src/dialogs/SearchPlanDialog.vue'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const registrySource = fs.readFileSync(path.join(ROOT, 'src', 'registry.js'), 'utf8')
const CASE_ID = '11111111-1111-4111-8111-111111111111'
const TEMPLATE = '77777777-7777-4777-8777-777777777777'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn(), put: vi.fn() },
}))

vi.mock('@nextcloud/event-bus', () => ({ emit: vi.fn() }))

/**
 * Mount the dialog over a case with the given plan.
 *
 * @param {object|null} plan What GET /woo/plan answers as `plan`.
 * @return {Promise<{wrapper: object, axios: object}>} The dialog and the axios double.
 */
async function mountDialog(plan = null) {
	const axios = (await import('@nextcloud/axios')).default
	axios.get.mockImplementation((url) => {
		if (String(url).endsWith('/woo/sources')) {
			return Promise.resolve({
				data: {
					sources: [
						{ id: 'files', label: 'Files', available: true },
						{
							id: 'microsoft365',
							label: 'SharePoint, Teams and mail',
							available: false,
						},
					],
				},
			})
		}
		if (String(url).endsWith('/woo/plan')) {
			return Promise.resolve({
				data: {
					plan,
					recorded: Boolean(plan?.recordedAt),
					templateSchema: '42',
				},
			})
		}
		if (String(url).endsWith('/api/record-templates')) {
			return Promise.resolve({
				data: {
					results: [
						{
							uuid: TEMPLATE,
							name: 'Ruimtelijke verzoeken',
							schema: '42',
							values: {
								custodians: [
									{
										name: 'Wethouder Ruimte',
										function: 'College',
									},
								],
								systems: ['files'],
								terms: 'Stationsweg',
								triageRules: ['kept by the server'],
							},
						},
					],
					total: 1,
				},
			})
		}
		if (String(url).includes('/audit-trails')) {
			return Promise.resolve({
				data: {
					results: [
						{
							id: 1,
							action: 'create',
							userName: 'P. Jansen',
							created: '2026-10-01T10:00:00',
						},
						{
							id: 2,
							action: 'update',
							userName: 'A. Bakker',
							created: '2026-10-02T09:30:00',
						},
					],
				},
			})
		}
		return Promise.reject(new Error(`unexpected GET ${url}`))
	})
	axios.put.mockImplementation((url, body) =>
		Promise.resolve({
			data: {
				plan: {
					id: 'plan-1',
					...body,
					recordedBy: 'pjansen',
					recordedAt: '2026-10-10T12:00:00Z',
				},
			},
		}),
	)

	const wrapper = mount(SearchPlanDialog, {
		props: { caseId: CASE_ID },
		global: {
			stubs: {
				NcDialog: { template: '<div><slot /><slot name="actions" /></div>' },
				CnDialog: { template: '<div><slot /><slot name="actions" /></div>' },
				NcButton: {
					props: ['disabled'],
					emits: ['click'],
					template:
						'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
				},
				NcTextField: {
					props: ['modelValue', 'label'],
					emits: ['update:modelValue'],
					template:
						'<input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">',
				},
				NcSelect: {
					props: ['options'],
					emits: ['update:modelValue'],
					template:
						'<div data-testid="record-template-select"><button v-for="option in options" :key="option.uuid" class="template" @click="$emit(\'update:modelValue\', option)">{{ option.name }}</button></div>',
				},
				NcCheckboxRadioSwitch: {
					props: ['modelValue'],
					emits: ['update:modelValue'],
					template:
						'<label><input type="checkbox" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)"><slot /></label>',
				},
			},
		},
	})
	await flushPromises()

	return { wrapper, axios }
}

describe('SearchPlanDialog', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('is a registered modal opened from a header action on the Woo case type only', () => {
		const caseDetail = manifest.pages.find((p) => p.id === 'CaseDetail')
		const action = caseDetail.config.headerActions.find(
			(a) => a.id === 'woo-search-plan',
		)
		expect(action.target).toBe('SearchPlanDialog')
		expect(action.visibleWhen.all).toContainEqual({
			field: 'caseTypeIdentifier',
			op: 'eq',
			value: 'woo-verzoek',
		})
		expect(registrySource).toMatch(/SearchPlanDialog: \{\s*kind: 'modal'/)
	})

	it('testCustodiansSystemsPeriodAndTermsAreRequired', async () => {
		const { wrapper, axios } = await mountDialog()
		const save = () => wrapper.find('[data-testid="woo-plan-save"]')

		expect(save().attributes('disabled')).toBeDefined()
		await wrapper
			.find('[data-testid="woo-plan-custodian-name-0"]')
			.setValue('Wethouder Ruimte')
		expect(save().attributes('disabled')).toBeDefined()
		await wrapper
			.find('[data-testid="woo-plan-system-files"] input')
			.setValue(true)
		expect(save().attributes('disabled')).toBeDefined()
		await wrapper.find('[data-testid="woo-plan-from"]').setValue('2025-12-31')
		await wrapper.find('[data-testid="woo-plan-to"]').setValue('2025-01-01')
		await wrapper.find('[data-testid="woo-plan-terms"]').setValue('Stationsweg')
		expect(
			save().attributes('disabled'),
			'a period that ends before it starts',
		).toBeDefined()
		await wrapper.find('[data-testid="woo-plan-from"]').setValue('2025-01-01')
		await wrapper.find('[data-testid="woo-plan-to"]').setValue('2025-12-31')
		expect(save().attributes('disabled')).toBeUndefined()

		await save().trigger('click')
		await flushPromises()

		expect(axios.put).toHaveBeenCalledWith(
			expect.stringContaining(`/apps/dossiq/api/cases/${CASE_ID}/woo/plan`),
			{
				custodians: [{ name: 'Wethouder Ruimte', function: '' }],
				systems: ['files'],
				periodFrom: '2025-01-01',
				periodTo: '2025-12-31',
				terms: 'Stationsweg',
			},
		)
		expect(wrapper.find('[data-testid="woo-plan-recorded"]').text()).toBe(
			'Recorded by pjansen on 2026-10-10',
		)
	})

	it('testANewRequestStartsFromANamedTemplate', async () => {
		const { wrapper, axios } = await mountDialog()

		// The select and its read of /api/record-templates are the library's
		// CnTemplateSelect; the dialog hands it the schema and takes what it applies.
		const select = wrapper.findComponent({ name: 'CnTemplateSelect' })
		expect(select.props('schema')).toBe('42')
		expect(select.props('inputLabel')).toBe('Start from a template')
		select.vm.$emit('apply', {
			id: TEMPLATE,
			name: 'Ruimtelijke verzoeken',
			values: {
				custodians: [{ name: 'Wethouder Ruimte', function: 'College' }],
				systems: ['files'],
				terms: 'Stationsweg',
				triageRules: ['kept by the server'],
			},
		})
		await flushPromises()

		expect(
			wrapper.find('[data-testid="woo-plan-custodian-name-0"]').element.value,
		).toBe('Wethouder Ruimte')
		expect(
			wrapper.find('[data-testid="woo-plan-system-files"] input').element
				.checked,
		).toBe(true)
		expect(wrapper.find('[data-testid="woo-plan-terms"]').element.value).toBe(
			'Stationsweg',
		)
		expect(
			wrapper.find('[data-testid="woo-plan-from"]').element.value,
			'a template never carries the period',
		).toBe('')
		expect(
			wrapper.find('[data-testid="woo-plan-save"]').attributes('disabled'),
			'the handler still completes the plan',
		).toBeDefined()

		await wrapper.find('[data-testid="woo-plan-from"]').setValue('2026-01-01')
		await wrapper.find('[data-testid="woo-plan-to"]').setValue('2026-06-30')
		await wrapper.find('[data-testid="woo-plan-save"]').trigger('click')
		await flushPromises()

		expect(axios.put).toHaveBeenCalledWith(
			expect.stringContaining(`/apps/dossiq/api/cases/${CASE_ID}/woo/plan`),
			{
				custodians: [{ name: 'Wethouder Ruimte', function: 'College' }],
				systems: ['files'],
				periodFrom: '2026-01-01',
				periodTo: '2026-06-30',
				terms: 'Stationsweg',
				startedFrom: TEMPLATE,
			},
		)
		expect(
			wrapper.find('[data-testid="record-template-select"]').exists(),
			'a recorded plan no longer offers a template',
		).toBe(false)
	})

	it('shows a recorded plan and its history from the audit trail', async () => {
		const { wrapper, axios } = await mountDialog({
			id: 'plan-1',
			custodians: [{ name: 'A', function: 'B' }],
			systems: ['files'],
			periodFrom: '2025-01-01',
			periodTo: '2025-06-30',
			terms: 'x',
			recordedBy: 'pjansen',
			recordedAt: '2026-10-01T10:00:00Z',
		})

		expect(
			wrapper.find('[data-testid="woo-plan-custodian-name-0"]').element.value,
		).toBe('A')
		const history = wrapper.find('[data-testid="woo-plan-history"]').text()
		expect(history).toContain('P. Jansen')
		expect(history).toContain('A. Bakker')
		expect(axios.get).toHaveBeenCalledWith(
			expect.stringContaining(
				'/apps/openregister/api/objects/dossiq/wooSearchPlan/plan-1/audit-trails',
			),
		)
	})

	it("keeps each custodian row's Remove button from shrinking (#5381)", async () => {
		const { wrapper } = await mountDialog()
		await wrapper.vm.$nextTick()
		const row = wrapper.find('.woo-search-plan__custodian')
		expect(row.exists()).toBe(true)
		expect(row.find('.woo-search-plan__remove').text()).toBe('Remove')
	})

	it('fills the form from a partial plan and from none', async () => {
		const { wrapper, axios } = await mountDialog()
		const before = axios.get.mock.calls.length
		wrapper.vm.fill({
			custodians: [{ name: 'A' }, { function: 'F' }],
			systems: 'files',
		})
		expect(wrapper.vm.custodians).toEqual([
			{ name: 'A', function: '' },
			{ name: '', function: 'F' },
		])
		expect(wrapper.vm.systems).toEqual([])
		expect([
			wrapper.vm.periodFrom,
			wrapper.vm.periodTo,
			wrapper.vm.terms,
		]).toEqual(['', '', ''])
		expect(axios.get.mock.calls.length, 'no history without a plan id').toBe(
			before,
		)

		wrapper.vm.fill({
			custodians: [],
			systems: ['files'],
			periodFrom: '2025-01-01',
			periodTo: '2025-02-01',
			terms: 'x',
		})
		expect(wrapper.vm.custodians).toEqual([{ name: '', function: '' }])
		expect(wrapper.vm.systems).toEqual(['files'])
		expect([
			wrapper.vm.periodFrom,
			wrapper.vm.periodTo,
			wrapper.vm.terms,
		]).toEqual(['2025-01-01', '2025-02-01', 'x'])

		wrapper.vm.fill(null)
		expect(wrapper.vm.plan).toBeNull()
		expect(wrapper.vm.systems, 'a cleared plan leaves the form').toEqual([
			'files',
		])
	})

	it('applies a template of names and drops the blank ones, and clears on none', async () => {
		const { wrapper } = await mountDialog()
		wrapper.vm.periodFrom = '2025-01-01'
		wrapper.vm.applyTemplate({
			id: 'tpl',
			values: {
				custodians: [
					' Wethouder ',
					{ name: ' ' },
					null,
					{ name: 'B', function: ' F ' },
				],
				systems: [1, 'files'],
				terms: 7,
			},
		})
		expect(wrapper.vm.startedFrom).toBe('tpl')
		expect(wrapper.vm.custodians).toEqual([
			{ name: 'Wethouder', function: '' },
			{ name: 'B', function: 'F' },
		])
		expect(wrapper.vm.systems).toEqual(['1', 'files'])
		expect(wrapper.vm.terms).toBe('7')
		expect(wrapper.vm.periodFrom).toBe('2025-01-01')

		wrapper.vm.applyTemplate({ values: { custodians: 'x', systems: 'files' } })
		expect(wrapper.vm.startedFrom).toBe('')
		expect(wrapper.vm.custodians).toEqual([{ name: '', function: '' }])
		expect(wrapper.vm.systems).toEqual([])
		expect(wrapper.vm.terms).toBe('')

		wrapper.vm.applyTemplate({ id: 'tpl2' })
		expect(wrapper.vm.terms).toBe('')
		wrapper.vm.terms = 'kept'
		wrapper.vm.applyTemplate(null)
		expect(wrapper.vm.startedFrom).toBe('')
		expect(wrapper.vm.terms).toBe('kept')
	})

	it('is complete only with a custodian, a system, a valid period and terms', async () => {
		const { wrapper } = await mountDialog()
		const set = async (fields) => {
			Object.assign(wrapper.vm.$data, fields)
			await wrapper.vm.$nextTick()
			return wrapper.vm.complete
		}
		const full = {
			custodians: [{ name: 'A', function: '' }],
			systems: ['files'],
			periodFrom: '2025-01-01',
			periodTo: '2025-01-01',
			terms: 'x',
		}
		expect(await set(full)).toBe(true)
		expect(
			await set({ ...full, custodians: [{ name: ' ', function: '' }] }),
		).toBe(false)
		expect(await set({ ...full, systems: [] })).toBe(false)
		expect(await set({ ...full, periodFrom: '2025-1-01' })).toBe(false)
		expect(await set({ ...full, periodTo: '' })).toBe(false)
		expect(await set({ ...full, periodFrom: '2025-01-02' })).toBe(false)
		expect(await set({ ...full, terms: '  ' })).toBe(false)
	})

	it('reads the history from a plain list and fills its gaps', async () => {
		const { wrapper, axios } = await mountDialog()
		axios.get.mockResolvedValueOnce({
			data: [
				{ action: 'create', user: 'pj', created: '2026-10-01T10:00:00Z' },
				{ id: 9 },
			],
		})
		await wrapper.vm.loadHistory('plan-1')
		expect(wrapper.vm.history).toEqual([
			{ id: '0', when: '2026-10-01 10:00', who: 'pj', what: 'created' },
			{ id: '9', when: '', who: '', what: 'changed' },
		])
		axios.get.mockResolvedValueOnce({ data: {} })
		await wrapper.vm.loadHistory('plan-1')
		expect(wrapper.vm.history).toEqual([])
		axios.get.mockRejectedValueOnce(new Error('down'))
		wrapper.vm.history = [{ id: 'x' }]
		await wrapper.vm.loadHistory('plan-1')
		expect(wrapper.vm.history).toEqual([])
	})
})
