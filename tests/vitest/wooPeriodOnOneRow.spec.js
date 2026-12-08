/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * dossiq#4076: on the two-column New case form the Woo request's "Periode van"
 * and "Periode tot" share one row. The form lays the case type's own fields
 * out in their `order`, two to a row from the left, so the pair is adjacent
 * and "Periode van" takes an odd place (1st, 3rd, 5th...).
 */

import { describe, expect, it } from 'vitest'
const wooVersion2 = require('../../lib/Settings/register.d/81-woo-verzoek-version-2.json')

const CASE_TYPE = '3c0f5a00-0000-4000-a000-00000000a002'

/**
 * The Woo request's own fields as the create form places them.
 *
 * @return {Array<string>} The field names, in form order.
 */
function formOrder() {
	return wooVersion2.components.objects
		.filter((object) => object['@self']?.schema === 'propertyDefinition' && object.caseType === CASE_TYPE && typeof object.order === 'number')
		.sort((a, b) => a.order - b.order)
		.map((object) => object.name)
}

describe('the Woo request period on the New case form', () => {
	it('puts Periode van and Periode tot next to each other', () => {
		const names = formOrder()
		expect(names.indexOf('periodeTot') - names.indexOf('periodeVan')).toBe(1)
	})

	it('starts the pair on the left, so it shares one row', () => {
		expect(formOrder().indexOf('periodeVan') % 2).toBe(0)
	})
})
