<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  A case type field's calculation, built from OpenRegister's operator catalogue
  and tried before it is saved (dossiq#2751).
-->
<template>
	<div class="calculation-field" data-testid="calculation-field">
		<p v-if="catalogueState === 'failed'" class="calculation-field__hint" data-testid="calculation-catalogue-unread">
			{{ t('dossiq', 'The operator catalogue could not be read. The expression can still be written as JSON.') }}
		</p>

		<div class="calculation-field__row">
			<NcSelect
				:modelValue="selectedType"
				:options="typeOptions"
				:disabled="disabled"
				:inputLabel="t('dossiq', 'Result type')"
				@update:modelValue="(v) => setType(v ? v.id : '')" />
		</div>

		<div v-if="catalogueState === 'ready'" class="calculation-field__row">
			<NcSelect
				:modelValue="pickedOperator"
				:options="operatorOptions"
				:disabled="disabled"
				:inputLabel="t('dossiq', 'Operator')"
				@update:modelValue="(v) => (pickedOperator = v)" />
			<p v-if="pickedOperator" class="calculation-field__hint" data-testid="calculation-operator-description">
				{{ pickedOperator.description }}
			</p>
			<NcButton
				:disabled="disabled || !pickedOperator || parseError !== ''"
				data-testid="calculation-insert-operator"
				@click="insertOperator">
				{{ expression === null ? t('dossiq', 'Start with this operator') : t('dossiq', 'Wrap the expression in this operator') }}
			</NcButton>
		</div>

		<NcTextArea
			:modelValue="expressionText"
			:disabled="disabled"
			:label="t('dossiq', 'Expression (JSON)')"
			:error="parseError !== '' || !!error"
			:helperText="parseError || error"
			rows="6"
			@update:modelValue="setExpressionText" />

		<section class="calculation-field__trial" :aria-label="t('dossiq', 'Try')">
			<NcTextArea
				:modelValue="sampleText"
				:label="t('dossiq', 'Sample case answers (JSON)')"
				rows="3"
				@update:modelValue="(v) => (sampleText = v)" />
			<NcButton
				:disabled="expression === null || parseError !== '' || trying"
				data-testid="calculation-try"
				@click="tryExpression">
				{{ t('dossiq', 'Try') }}
			</NcButton>
			<p v-if="trial && trial.ok" class="calculation-field__result" data-testid="calculation-trial-value">
				{{ t('dossiq', 'Result: {value}', { value: shown(trial.value) }) }}
				<template v-if="trialDependencies.length">
					· {{ t('dossiq', 'Reads: {fields}', { fields: trialDependencies.join(', ') }) }}
				</template>
			</p>
			<p v-else-if="trial" class="calculation-field__result calculation-field__result--error" data-testid="calculation-trial-error">
				{{ trialError }}
			</p>
		</section>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcSelect, NcTextArea } from '@nextcloud/vue'

/**
 * A skeleton node for an operator: a single operand as a placeholder, more
 * than one as a list with one placeholder per required operand.
 *
 * @param {object} operator A catalogue row `{op, arity, operands}`.
 * @param {*} first What goes in the first operand slot.
 * @return {object} The single-key AST node.
 * @spec openspec/specs/property-definition-management/spec.md
 */
export function operatorNode(operator, first = null) {
	const arity = String(operator.arity || '1')
	const required = Math.max(1, parseInt(arity, 10) || 1)
	if (arity === '1') {
		return { [operator.op]: first }
	}
	const operands = Array.from({ length: required }, () => null)
	operands[0] = first
	return { [operator.op]: operands }
}

export default {
	name: 'CalculationField',
	components: { NcButton, NcSelect, NcTextArea },
	props: {
		modelValue: { type: Object, default: null },
		field: { type: Object, default: () => ({}) },
		error: { type: String, default: '' },
		disabled: { type: Boolean, default: false },
	},

	emits: ['update:modelValue'],
	data() {
		const expression = this.modelValue?.expression ?? null
		return {
			catalogue: null,
			catalogueState: 'loading',
			type: this.modelValue?.type || '',
			expression,
			expressionText: expression === null ? '' : JSON.stringify(expression, null, 2),
			parseError: '',
			pickedOperator: null,
			sampleText: '{}',
			trial: null,
			trying: false,
		}
	},

	computed: {
		/**
		 * The catalogue's operators as options, grouped by category in the label.
		 *
		 * @return {Array<object>} `{id, label, op, arity, operands, description}`.
		 * @spec openspec/specs/property-definition-management/spec.md
		 */
		operatorOptions() {
			const rows = Array.isArray(this.catalogue?.operators) ? this.catalogue.operators : []
			return rows
				.filter((row) => row && typeof row.op === 'string' && row.op !== '')
				.map((row) => ({
					...row,
					id: row.op,
					label: `${row.category ? row.category + ' · ' : ''}${row.op} (${row.arity})`,
				}))
		},

		/**
		 * The result types the catalogue's operators produce, plus the stored one.
		 *
		 * @return {Array<{id: string, label: string}>} The options.
		 * @spec openspec/specs/property-definition-management/spec.md
		 */
		typeOptions() {
			const types = []
			for (const row of this.operatorOptions) {
				if (row.result && row.result !== 'any' && !types.includes(row.result)) {
					types.push(row.result)
				}
			}
			if (this.type && !types.includes(this.type)) {
				types.push(this.type)
			}
			return types.map((type) => ({ id: type, label: type }))
		},

		/** @spec openspec/specs/property-definition-management/spec.md */
		selectedType() {
			return this.typeOptions.find((o) => o.id === this.type) || null
		},

		/** @spec openspec/specs/property-definition-management/spec.md */
		trialDependencies() {
			return Array.isArray(this.trial?.dependencies) ? this.trial.dependencies : []
		},

		/**
		 * The refusal as one line: its message and the node that refused.
		 *
		 * @return {string} The line.
		 * @spec openspec/specs/property-definition-management/spec.md
		 */
		trialError() {
			const error = this.trial?.error || {}
			const message = error.message || t('dossiq', 'The expression could not be tried.')
			return error.node ? `${message} (${this.shown(error.node)})` : message
		},
	},

	mounted() {
		this.loadCatalogue()
	},

	methods: {
		t,

		/**
		 * Read OpenRegister's operator catalogue.
		 *
		 * @spec openspec/specs/property-definition-management/spec.md
		 */
		async loadCatalogue() {
			try {
				const { data } = await axios.get(generateUrl('/apps/openregister/api/schemas/calculation-operators'))
				if (!data || !Array.isArray(data.operators)) {
					throw new Error('no operators')
				}
				this.catalogue = data
				this.catalogueState = 'ready'
			} catch {
				this.catalogueState = 'failed'
			}
		},

		/**
		 * @param {string} type The result type.
		 * @spec openspec/specs/property-definition-management/spec.md
		 */
		setType(type) {
			this.type = type
			this.emitDeclaration()
		},

		/**
		 * Parse the typed JSON; a parse error is shown and nothing is emitted.
		 *
		 * @param {string} text The typed expression.
		 * @spec openspec/specs/property-definition-management/spec.md
		 */
		setExpressionText(text) {
			this.expressionText = text
			this.trial = null
			if (String(text).trim() === '') {
				this.parseError = ''
				this.expression = null
				this.emitDeclaration()
				return
			}
			try {
				this.expression = JSON.parse(text)
				this.parseError = ''
				this.emitDeclaration()
			} catch {
				this.parseError = t('dossiq', 'This is not valid JSON.')
			}
		},

		/**
		 * Start the expression with the picked operator, or wrap the current
		 * expression in it as its first operand.
		 *
		 * @spec openspec/specs/property-definition-management/spec.md
		 */
		insertOperator() {
			if (!this.pickedOperator) return
			const node = operatorNode(this.pickedOperator, this.expression)
			this.setExpressionText(JSON.stringify(node, null, 2))
		},

		/**
		 * The declaration as the property stores it, or null when there is no expression.
		 *
		 * @spec openspec/specs/property-definition-management/spec.md
		 */
		emitDeclaration() {
			if (this.expression === null) {
				this.$emit('update:modelValue', null)
				return
			}
			const declaration = { expression: this.expression }
			if (this.type) declaration.type = this.type
			this.$emit('update:modelValue', declaration)
		},

		/**
		 * Evaluate the unsaved expression against the sample answers. Nothing is written.
		 *
		 * @spec openspec/specs/property-definition-management/spec.md
		 */
		async tryExpression() {
			let object
			try {
				object = JSON.parse(this.sampleText || '{}')
			} catch {
				this.trial = { ok: false, error: { message: t('dossiq', 'The sample answers are not valid JSON.') } }
				return
			}
			this.trying = true
			const calculation = { expression: this.expression }
			if (this.type) calculation.type = this.type
			try {
				const { data } = await axios.post(
					generateUrl('/apps/openregister/api/schemas/calculation-evaluate'),
					{ calculation, object },
				)
				this.trial = data
			} catch (e) {
				this.trial = e?.response?.data && typeof e.response.data === 'object'
					? { ok: false, ...e.response.data }
					: { ok: false, error: {} }
			} finally {
				this.trying = false
			}
		},

		/**
		 * @param {*} value A value to show.
		 * @return {string} The value as text.
		 * @spec openspec/specs/property-definition-management/spec.md
		 */
		shown(value) {
			return typeof value === 'string' ? value : JSON.stringify(value)
		},
	},
}
</script>

<style scoped lang="scss">
.calculation-field {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.calculation-field__row,
.calculation-field__trial {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.calculation-field__hint {
	color: var(--color-text-maxcontrast);
}

.calculation-field__result--error {
	color: var(--color-error-text);
}
</style>
