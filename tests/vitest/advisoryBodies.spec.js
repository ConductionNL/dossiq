// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The advisory bodies card on Advanced (board DqAdminAdvanced 'Adviesinstanties'):
 * search order, the words of a row, the saved object, and the card reading,
 * adding and editing `advisoryBody` objects in OpenRegister.
 *
 * @spec openspec/changes/archive/2026-12-07-advisory-bodies-in-the-admin-settings/specs/admin-settings/spec.md#requirement-an-administrator-keeps-the-advisory-bodies-on-the-advanced-tab
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import {
	ADVISORY_BODIES_SHOWN,
	advisoryBodyForm,
	advisoryBodyPayload,
	advisoryBodyProblem,
	advisoryBodyRow,
	orderAdvisoryBodies,
	specialisationMatches,
} from '../../src/views/settings/advisoryBodies.js'

const mockGet = vi.fn()
const mockPost = vi.fn()
const mockPut = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...a) => mockGet(...a),
		post: (...a) => mockPost(...a),
		put: (...a) => mockPut(...a),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
vi.mock('@nextcloud/l10n', () => {
	const fill = (text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m))
	return {
		translate: (app, text, vars) => fill(text, vars),
		translatePlural: (app, one, many, count, vars) =>
			fill(count === 1 ? one : many, vars),
	}
})
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'error', 'loading', 'primaryDisabled'],
		emits: ['primary', 'close', 'closing'],
		setup:
			(props, { slots, emit }) =>
			() =>
				h('div', { class: 'stub-dialog' }, [
					h('h2', props.name),
					props.error
						? h('p', { class: 'stub-dialog-error' }, props.error)
						: null,
					slots.default?.(),
					h(
						'button',
						{
							class: 'stub-dialog-primary',
							disabled: props.primaryDisabled,
							onClick: () => emit('primary'),
						},
						'Save',
					),
				]),
	},
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: {
		name: 'NcButton',
		emits: ['click'],
		setup:
			(props, { slots, emit, attrs }) =>
			() =>
				h(
					'button',
					{
						'data-testid': attrs['data-testid'],
						onClick: () => emit('click'),
					},
					slots.default?.(),
				),
	},
}))
vi.mock('@nextcloud/vue/components/NcTextField', () => ({
	default: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		setup:
			(props, { emit, attrs }) =>
			() =>
				h('input', {
					'data-testid': attrs['data-testid'],
					value: props.modelValue,
					onInput: (e) => emit('update:modelValue', e.target.value),
				}),
	},
}))
vi.mock('@nextcloud/vue/components/NcCheckboxRadioSwitch', () => ({
	default: {
		name: 'NcCheckboxRadioSwitch',
		setup:
			(props, { slots }) =>
			() =>
				h('label', slots.default?.()),
	},
}))
vi.mock('@nextcloud/vue/components/NcLoadingIcon', () => ({
	default: {
		name: 'NcLoadingIcon',
		render: () => h('span', { class: 'stub-loading' }),
	},
}))

const { default: AdvisoryBodiesTable } =
	await import('../../src/views/settings/components/AdvisoryBodiesTable.vue')

function t(app, text, vars = {}) {
	return text.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m))
}

const BODIES = [
	{
		id: 'w',
		name: 'Welstandscommissie',
		type: 'external',
		email: 'secretaris@welstand.example',
		specializations: ['welstand', 'monumenten'],
	},
	{
		id: 'b',
		name: 'Brandweer Zuiddrecht',
		type: 'internal',
		defaultGroup: 'dossiq-brandweer',
		email: 'brandweer@zuiddrecht.example',
		specializations: ['brandveiligheid', 'evenementen'],
	},
	{
		id: 'g',
		name: 'GGD Regio Utrecht',
		type: 'external',
		email: 'advies@ggdru.example',
		specializations: ['brandveiligheid', 'gezondheid'],
	},
	{
		id: 'm',
		name: 'Mobiliteit en verkeer',
		type: 'internal',
		defaultGroup: 'dossiq-mobiliteit',
		specializations: ['verkeer', 'parkeren'],
	},
	{
		id: 'v',
		name: 'Veiligheidsregio Midden',
		type: 'external',
		email: 'advies@vrmidden.example',
		specializations: ['brandveiligheid', 'crisisbeheersing'],
	},
	{
		id: 'a',
		name: 'Afdeling Brandpreventie Archief',
		type: 'internal',
		specializations: [],
		active: false,
	},
]

beforeEach(() => {
	mockGet.mockReset()
	mockPost.mockReset()
	mockPut.mockReset()
})

describe('the advisory bodies order', () => {
	it('puts a specialisation match on top, then a name match, and leaves nobody out', () => {
		const ids = orderAdvisoryBodies(BODIES, ' Brand ').map((b) => b.id)
		// Three carry brandveiligheid (by name within the rank), then the one whose name holds "brand".
		expect(ids.slice(0, 3)).toEqual(['b', 'g', 'v'])
		expect(ids[3]).toBe('a')
		expect([...ids].sort()).toEqual(BODIES.map((b) => b.id).sort())
		expect(specialisationMatches(BODIES, 'brand')).toBe(3)
	})

	it('orders by name without a search', () => {
		expect(orderAdvisoryBodies(BODIES, '').map((b) => b.name)[0]).toBe(
			'Afdeling Brandpreventie Archief',
		)
		expect(specialisationMatches(BODIES, '')).toBe(0)
	})
})

describe('a row and the form', () => {
	it('says the kind in words and a dash for an empty cell', () => {
		const row = advisoryBodyRow(t, BODIES[0])
		expect(row).toMatchObject({
			id: 'w',
			kind: 'External organisation',
			group: '—',
			specialisations: 'welstand, monumenten',
			active: true,
		})
		expect(advisoryBodyRow(t, BODIES[1]).kind).toBe('Internal department')
		expect(advisoryBodyRow(t, BODIES[5]).active).toBe(false)
	})

	it('trims a cell before it reads empty, and names an unknown kind as it is stored', () => {
		expect(advisoryBodyRow(t, { id: 'a', name: '  Brandweer  ', defaultGroup: '   ', email: ' a@b.nl ', type: 'other' }))
			.toMatchObject({ name: 'Brandweer', group: '—', email: 'a@b.nl', kind: 'other' })
		expect(advisoryBodyRow(t, { id: 'b', name: 'X' }).kind).toBe('—')
	})

	it('saves the six fields, splits the specialisations and leaves an empty address out', () => {
		const form = advisoryBodyForm(BODIES[3])
		expect(form).toEqual({
			name: 'Mobiliteit en verkeer',
			type: 'internal',
			defaultGroup: 'dossiq-mobiliteit',
			email: '',
			specializations: 'verkeer, parkeren',
			active: true,
		})
		form.specializations = 'verkeer, , parkeren ,fietsen'
		expect(advisoryBodyPayload(form)).toEqual({
			name: 'Mobiliteit en verkeer',
			type: 'internal',
			defaultGroup: 'dossiq-mobiliteit',
			specializations: ['verkeer', 'parkeren', 'fietsen'],
			active: true,
		})
		expect(advisoryBodyForm(null)).toMatchObject({
			type: 'external',
			active: true,
		})
	})

	it('refuses a body without a name, or with an address that is not one', () => {
		expect(advisoryBodyProblem(t, { name: ' ' })).toBe(
			'Give the advisory body a name.',
		)
		expect(advisoryBodyProblem(t, { name: 'GGD', email: 'ggd' })).toBe(
			'The e-mail address is not an e-mail address.',
		)
		expect(
			advisoryBodyProblem(t, { name: 'GGD', email: 'advies@ggd.example' }),
		).toBe('')
	})
})

describe('AdvisoryBodiesTable', () => {
	it('reads every body, shows the first few and says how many of how many', async () => {
		mockGet.mockResolvedValue({ data: { results: BODIES } })
		const wrapper = mount(AdvisoryBodiesTable)
		await flushPromises()

		expect(mockGet).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/advisoryBody',
			{ params: { _limit: 500 } },
		)
		expect(wrapper.findAll('[data-testid="advisory-bodies-row"]')).toHaveLength(
			ADVISORY_BODIES_SHOWN,
		)
		expect(
			wrapper.find('[data-testid="advisory-bodies-footer"]').text(),
		).toMatch(/^5 of 6\. /)
	})

	it('brings the specialisation matches up on a search and says so', async () => {
		mockGet.mockResolvedValue({ data: { results: BODIES } })
		const wrapper = mount(AdvisoryBodiesTable)
		await flushPromises()

		await wrapper
			.find('[data-testid="advisory-bodies-search"]')
			.setValue('brand')
		const names = wrapper
			.findAll('[data-testid="advisory-bodies-row"] td:first-child')
			.map((td) => td.text())
		expect(names.slice(0, 3)).toEqual([
			'Brandweer Zuiddrecht',
			'GGD Regio Utrecht',
			'Veiligheidsregio Midden',
		])
		expect(
			wrapper.find('[data-testid="advisory-bodies-match-note"]').text(),
		).toBe(
			'On "brand" the 3 bodies with that specialisation are on top; all 6 stay to choose.',
		)
	})

	it('adds a body as a new object and reads the list again', async () => {
		mockGet.mockResolvedValue({ data: { results: [] } })
		mockPost.mockResolvedValue({ data: {} })
		const wrapper = mount(AdvisoryBodiesTable)
		await flushPromises()
		expect(wrapper.find('[data-testid="advisory-bodies-empty"]').exists()).toBe(
			true,
		)

		await wrapper.find('[data-testid="advisory-bodies-add"]').trigger('click')
		expect(
			wrapper.find('.stub-dialog-primary').attributes('disabled'),
		).toBeDefined()
		await wrapper
			.find('[data-testid="advisory-body-name"]')
			.setValue('Omgevingsdienst')
		await wrapper
			.find('[data-testid="advisory-body-specialisations"]')
			.setValue('milieu, bodem')
		await wrapper.find('.stub-dialog-primary').trigger('click')
		await flushPromises()

		expect(mockPost).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/advisoryBody',
			{
				name: 'Omgevingsdienst',
				type: 'external',
				specializations: ['milieu', 'bodem'],
				active: true,
			},
		)
		expect(mockGet).toHaveBeenCalledTimes(2)
		expect(wrapper.find('.stub-dialog').exists()).toBe(false)
	})

	it('edits a body in place and keeps the form open with the reason when the save is refused', async () => {
		mockGet.mockResolvedValue({ data: { results: [BODIES[1]] } })
		mockPut.mockRejectedValueOnce({
			response: { data: { message: 'Validation failed: email' } },
		})
		const wrapper = mount(AdvisoryBodiesTable)
		await flushPromises()

		await wrapper.find('[data-testid="advisory-bodies-edit"]').trigger('click')
		expect(
			wrapper.find('[data-testid="advisory-body-name"]').element.value,
		).toBe('Brandweer Zuiddrecht')
		await wrapper.find('.stub-dialog-primary').trigger('click')
		await flushPromises()

		expect(mockPut).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/advisoryBody/b',
			expect.objectContaining({
				name: 'Brandweer Zuiddrecht',
				type: 'internal',
				defaultGroup: 'dossiq-brandweer',
			}),
		)
		expect(wrapper.find('.stub-dialog-error').text()).toBe(
			'Validation failed: email',
		)
	})
})
