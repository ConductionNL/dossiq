// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * A field's calculation is built from OpenRegister's operator catalogue and
 * tried before it is saved (dossiq#2751): the operators and result types are
 * the catalogue's, an operator starts or wraps the expression, Try posts the
 * unsaved declaration with sample answers, and an unreadable catalogue leaves
 * the JSON editable.
 *
 * @spec openspec/specs/property-definition-management/spec.md#requirement-a-computed-field-declares-a-json-expression-not-a-template-req-pdm-13
 */
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const mockGet = vi.fn()
const mockPost = vi.fn()

vi.mock('@nextcloud/axios', () => ({
	default: { get: (...a) => mockGet(...a), post: (...a) => mockPost(...a) },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

/**
 * A stub for one form control that keeps its v-model.
 *
 * @param {string} name The component name.
 * @return {object} The stub component.
 */
function control(name) {
	return defineComponent({
		name,
		props: [
			'modelValue',
			'options',
			'disabled',
			'inputLabel',
			'label',
			'error',
			'helperText',
			'rows',
		],
		emits: ['update:modelValue', 'click'],
		render() {
			return h(
				'div',
				{ class: name, onClick: () => this.$emit('click') },
				this.$slots.default ? this.$slots.default() : [],
			)
		},
	})
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: control('NcButton'),
	NcSelect: control('NcSelect'),
	NcTextArea: control('NcTextArea'),
}))

const { default: CalculationField, operatorNode } =
	await import('../../src/components/caseType/CalculationField.vue')

const CATALOGUE = {
	operators: [
		{
			op: 'prop',
			category: 'reference',
			arity: '1',
			operands: ['string'],
			result: 'any',
			description: 'Reads a property of the object.',
		},
		{
			op: 'add',
			category: 'arithmetic',
			arity: '1+',
			operands: ['number'],
			result: 'number',
			description: 'Adds its operands.',
		},
		{
			op: 'if',
			category: 'logic',
			arity: '3',
			operands: ['boolean', 'any', 'any'],
			result: 'any',
			description: 'Returns the second operand when the first is true.',
		},
		{
			op: 'not',
			category: 'logic',
			arity: '1',
			operands: ['boolean'],
			result: 'boolean',
			description: 'Negates its operand.',
		},
	],
	categories: ['reference', 'arithmetic', 'logic'],
}

/**
 * @param {object|null} modelValue The stored declaration.
 * @return {object} The mounted field.
 */
function mountField(modelValue = null) {
	return mount(CalculationField, { props: { modelValue } })
}

/**
 * @param {object} wrapper The field.
 * @param {string} label The control's label.
 * @return {object} The control.
 */
function byLabel(wrapper, label) {
	return [
		...wrapper.findAllComponents({ name: 'NcSelect' }),
		...wrapper.findAllComponents({ name: 'NcTextArea' }),
	].find((c) => c.props('inputLabel') === label || c.props('label') === label)
}

/**
 * @param {object} wrapper The field.
 * @return {object|undefined} The last declaration the field emitted.
 */
function lastEmitted(wrapper) {
	const events = wrapper.emitted('update:modelValue') || []
	return events.length ? events[events.length - 1][0] : undefined
}

beforeEach(() => {
	mockGet.mockReset()
	mockPost.mockReset()
	mockGet.mockResolvedValue({ data: CATALOGUE })
})

describe('CalculationField', () => {
	it('offers the catalogue operators and the result types they produce', async () => {
		const wrapper = mountField()
		await flushPromises()

		expect(mockGet.mock.calls[0][0]).toBe(
			'/apps/openregister/api/schemas/calculation-operators',
		)
		expect(
			byLabel(wrapper, 'Operator')
				.props('options')
				.map((o) => o.op),
		).toEqual(['prop', 'add', 'if', 'not'])
		expect(
			byLabel(wrapper, 'Result type')
				.props('options')
				.map((o) => o.id),
		).toEqual(['number', 'boolean'])
	})

	it('starts the expression with a picked operator, then wraps it', async () => {
		const wrapper = mountField()
		await flushPromises()

		byLabel(wrapper, 'Operator').vm.$emit(
			'update:modelValue',
			wrapper.vm.operatorOptions[1],
		)
		await wrapper.vm.$nextTick()
		expect(
			wrapper.find('[data-testid="calculation-operator-description"]').text(),
		).toBe('Adds its operands.')
		wrapper.vm.insertOperator()
		expect(lastEmitted(wrapper)).toEqual({ expression: { add: [null] } })

		wrapper.vm.pickedOperator = wrapper.vm.operatorOptions[3]
		wrapper.vm.insertOperator()
		expect(lastEmitted(wrapper)).toEqual({
			expression: { not: { add: [null] } },
		})
	})

	it('builds a skeleton per arity', () => {
		expect(operatorNode({ op: 'if', arity: '3' }, { prop: 'a' })).toEqual({
			if: [{ prop: 'a' }, null, null],
		})
		expect(operatorNode({ op: 'prop', arity: '1' })).toEqual({ prop: null })
	})

	it('emits typed JSON with its result type, and nothing while it does not parse', async () => {
		const wrapper = mountField({ type: 'number', expression: { prop: 'a' } })
		await flushPromises()

		byLabel(wrapper, 'Expression (JSON)').vm.$emit(
			'update:modelValue',
			'{"add": [',
		)
		expect(wrapper.vm.parseError).not.toBe('')
		expect(wrapper.emitted('update:modelValue')).toBeUndefined()

		byLabel(wrapper, 'Expression (JSON)').vm.$emit(
			'update:modelValue',
			'{"add": [{"prop": "a"}, 2]}',
		)
		expect(lastEmitted(wrapper)).toEqual({
			type: 'number',
			expression: { add: [{ prop: 'a' }, 2] },
		})

		byLabel(wrapper, 'Expression (JSON)').vm.$emit('update:modelValue', '')
		expect(lastEmitted(wrapper)).toBeNull()
	})

	it('tries the unsaved declaration against the sample answers', async () => {
		mockPost.mockResolvedValue({
			data: { ok: true, value: 5, dependencies: ['a'] },
		})
		const wrapper = mountField({
			type: 'number',
			expression: { add: [{ prop: 'a' }, 2] },
		})
		await flushPromises()

		byLabel(wrapper, 'Sample case answers (JSON)').vm.$emit(
			'update:modelValue',
			'{"a": 3}',
		)
		await wrapper.vm.tryExpression()
		await flushPromises()

		expect(mockPost).toHaveBeenCalledWith(
			'/apps/openregister/api/schemas/calculation-evaluate',
			{
				calculation: {
					type: 'number',
					expression: { add: [{ prop: 'a' }, 2] },
				},
				object: { a: 3 },
			},
		)
		expect(
			wrapper.find('[data-testid="calculation-trial-value"]').text(),
		).toContain('Result: 5')
		expect(
			wrapper.find('[data-testid="calculation-trial-value"]').text(),
		).toContain('Reads: a')
	})

	it('shows a refusal with the node that refused', async () => {
		mockPost.mockRejectedValue({
			response: {
				status: 422,
				data: {
					ok: false,
					error: {
						code: 'calculation-trial-failed',
						message: 'Unknown operator "plus".',
						node: { plus: [1] },
					},
				},
			},
		})
		const wrapper = mountField({ expression: { plus: [1] } })
		await flushPromises()

		await wrapper.vm.tryExpression()
		await flushPromises()

		expect(wrapper.find('[data-testid="calculation-trial-error"]').text()).toBe(
			'Unknown operator "plus". ({"plus":[1]})',
		)
	})

	it('keeps the JSON editable when the catalogue cannot be read', async () => {
		mockGet.mockRejectedValue({ response: { status: 404 } })
		const wrapper = mountField({ type: 'date', expression: { prop: 'a' } })
		await flushPromises()

		expect(
			wrapper.find('[data-testid="calculation-catalogue-unread"]').exists(),
		).toBe(true)
		expect(byLabel(wrapper, 'Operator')).toBeUndefined()
		expect(
			byLabel(wrapper, 'Result type')
				.props('options')
				.map((o) => o.id),
		).toEqual(['date'])
		expect(byLabel(wrapper, 'Expression (JSON)').props('modelValue')).toContain(
			'"prop": "a"',
		)
	})
})
