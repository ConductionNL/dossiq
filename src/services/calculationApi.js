/*!
 * OpenRegister's calculation endpoints, for the case type field editor
 * (dossiq#2751). Both are reads: the catalogue lists the operators the engine
 * accepts, and a trial evaluates an unsaved declaration and writes nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/property-definition-management/spec.md#requirement-a-computed-field-declares-a-json-expression-not-a-template-req-pdm-13
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The operator catalogue, or null when it cannot be read.
 *
 * @return {Promise<{operators: Array<object>, categories: Array<string>}|null>} The catalogue.
 * @spec openspec/specs/property-definition-management/spec.md#requirement-a-computed-field-declares-a-json-expression-not-a-template-req-pdm-13
 */
export async function fetchCalculationOperators() {
	try {
		const { data } = await axios.get(
			generateUrl('/apps/openregister/api/schemas/calculation-operators'),
		)
		return data && Array.isArray(data.operators) ? data : null
	} catch {
		return null
	}
}

/**
 * Evaluate an unsaved declaration against sample answers.
 *
 * @param {object} calculation The declaration `{type?, expression}`.
 * @param {object} object      The sample answers.
 * @return {Promise<object>} `{ok: true, value, dependencies}` or `{ok: false, error}`.
 * @spec openspec/specs/property-definition-management/spec.md#requirement-a-computed-field-declares-a-json-expression-not-a-template-req-pdm-13
 */
export async function tryCalculation(calculation, object) {
	try {
		const { data } = await axios.post(
			generateUrl('/apps/openregister/api/schemas/calculation-evaluate'),
			{ calculation, object },
		)
		return data
	} catch (e) {
		const body = e?.response?.data
		return body && typeof body === 'object'
			? { ok: false, ...body }
			: { ok: false, error: {} }
	}
}
