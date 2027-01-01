/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The VTH settings' fee table names each shillinq fee rule, its basis and
 * how its amount is worked out (board DqVthSettings, Legesregels).
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-fee-table-names-each-rule-and-its-calculation
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import {
	feeRuleBasis,
	feeRuleCalculation,
	feeRuleName,
} from '../../src/utils/feeRules.js'

function t(text, vars) {
	return text.replace(/\{(\w+)\}/g, (m, k) =>
		vars && vars[k] !== undefined ? vars[k] : m,
	)
}

// The Dutch catalogue the fee table reads in a Dutch Nextcloud.
const nl = JSON.parse(
	readFileSync(new URL('../../l10n/source/nl.json', import.meta.url), 'utf8'),
).translations

function tNl(text, vars) {
	return t(nl[text] || text, vars)
}

describe('fee rules in the VTH settings', () => {
	/**
	 * @spec openspec/specs/admin-settings/spec.md#scenario-building-costs
	 */
	it('reads the building costs rule as its Dutch row', () => {
		const rule = {
			name: 'Bouwen, per euro bouwkosten',
			calculation: 'percentage',
			percentage: 2.35,
			baseProperty: 'bouwkosten',
			minimumAmount: 125,
			legalBasis: { regulation: 'Legesverordening 2026', article: '2.3.1' },
		}
		const row = [
			feeRuleName(rule),
			feeRuleBasis(rule),
			feeRuleCalculation(rule, { t: tNl, locale: 'nl-NL' }).replace(
				/\u00A0/g,
				' ',
			),
		]
		expect(row).toEqual([
			'Bouwen, per euro bouwkosten',
			'Legesverordening 2026, 2.3.1',
			'2,35 % van de bouwkosten, minimaal € 125,00',
		])
	})

	it('names the rule, falling back to its type value', () => {
		expect(
			feeRuleName({ name: 'Kappen', typeValue: 'omgevingsvergunning' }),
		).toBe('Kappen')
		expect(feeRuleName({ typeValue: 'omgevingsvergunning' })).toBe(
			'omgevingsvergunning',
		)
	})

	it('cites the regulation and article', () => {
		expect(
			feeRuleBasis({
				legalBasis: {
					regulation: 'Legesverordening 2026',
					article: '2.3.1',
				},
			}),
		).toBe('Legesverordening 2026, 2.3.1')
	})

	it('says how each kind of rule works the amount out', () => {
		const fmt = (rule) =>
			feeRuleCalculation(rule, { t, locale: 'nl-NL' }).replace(/\u00A0/g, ' ')
		expect(
			fmt({
				calculation: 'percentage',
				percentage: 2.35,
				minimumAmount: 125,
				baseProperty: 'bouwkosten',
			}),
		).toBe('2,35 % of the bouwkosten, at least € 125,00')
		expect(
			fmt({ calculation: 'per_unit', unitPrice: 82.4, unitLabel: 'boom' }),
		).toBe('€ 82,40 per boom')
		expect(fmt({ calculation: 'refund_percentage', percentage: 75 })).toBe(
			'75 % refunded',
		)
		expect(fmt({ amount: 245 })).toBe('€ 245,00')
	})
})
