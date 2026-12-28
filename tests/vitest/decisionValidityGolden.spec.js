// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Characterisation tests for `getDecisionValidity` (src/utils/decisionHelpers.js),
 * with the clock frozen: every validity window and its wording.
 *
 * @spec openspec/specs/roles-decisions/spec.md
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
	formatDecisionDate,
	getDecisionValidity,
} from '../../src/utils/decisionHelpers.js'

describe('decision validity golden', () => {
	beforeEach(() => {
		vi.useFakeTimers()
		vi.setSystemTime(new Date(2026, 10, 10, 15, 30))
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('is not yet effective before its effective date', () => {
		expect(
			getDecisionValidity({
				effectiveDate: '2026-11-11',
				expiryDate: '2027-01-01',
			}),
		).toEqual({
			status: 'not_effective',
			label: 'Not yet effective',
			style: 'validity--pending',
			remaining: `Effective from ${formatDecisionDate('2026-11-11')}`,
		})
	})

	it.each([['2026-11-09'], ['2026-11-01']])(
		'is expired after its expiry date (%s)',
		(expiryDate) => {
			expect(
				getDecisionValidity({ effectiveDate: '2026-11-10', expiryDate }),
			).toEqual({
				status: 'expired',
				label: 'Expired',
				style: 'validity--expired',
				remaining: null,
			})
		},
	)

	it.each([
		['2026-11-10', 0],
		['2026-11-20', 10],
		['2026-12-10', 30],
	])('expires soon up to 30 days ahead (%s)', (expiryDate, days) => {
		expect(getDecisionValidity({ expiryDate })).toEqual({
			status: 'expiring_soon',
			label: `Expires in ${days} days`,
			style: 'validity--warning',
			remaining: `Expires ${formatDecisionDate(expiryDate)}`,
		})
	})

	it('is active until a later expiry date', () => {
		expect(
			getDecisionValidity({
				effectiveDate: '2026-01-01',
				expiryDate: '2026-12-11',
			}),
		).toEqual({
			status: 'active',
			label: 'Active',
			style: 'validity--active',
			remaining: `Valid until ${formatDecisionDate('2026-12-11')}`,
		})
	})

	it('is active from its effective date without an expiry date', () => {
		expect(getDecisionValidity({ effectiveDate: '2026-11-10' })).toEqual({
			status: 'active',
			label: 'Active',
			style: 'validity--active',
			remaining: `From ${formatDecisionDate('2026-11-10')}`,
		})
	})

	it.each([[{}], [{ effectiveDate: '', expiryDate: null }]])(
		'is unknown without dates (%j)',
		(decision) => {
			expect(getDecisionValidity(decision)).toEqual({
				status: 'unknown',
				label: '',
				style: '',
				remaining: null,
			})
		},
	)
})

describe('decision validity, as the roles-decisions scenarios give it', () => {
	afterEach(() => {
		vi.useRealTimers()
	})

	const on = (year, month, day) => {
		vi.useFakeTimers()
		vi.setSystemTime(new Date(year, month - 1, day, 12, 0))
	}

	it('shows a future decision as not yet effective with its window', () => {
		on(2026, 2, 25)
		const validity = getDecisionValidity({ effectiveDate: '2026-03-01', expiryDate: '2031-03-01' })

		expect(validity.status).toBe('not_effective')
		expect(validity.label).toBe('Not yet effective')
		expect(validity.remaining).toBe(`Effective from ${formatDecisionDate('2026-03-01')}`)
	})

	it('shows a decision inside its window as active', () => {
		on(2026, 6, 15)
		const validity = getDecisionValidity({ effectiveDate: '2026-01-01', expiryDate: '2031-01-01' })

		expect(validity.status).toBe('active')
		expect(validity.label).toBe('Active')
		expect(validity.style).toBe('validity--active')
	})

	it('warns in amber 18 days before the expiry', () => {
		on(2026, 2, 25)
		const validity = getDecisionValidity({ expiryDate: '2026-03-15' })

		expect(validity.status).toBe('expiring_soon')
		expect(validity.label).toBe('Expires in 18 days')
		expect(validity.style).toBe('validity--warning')
	})

	it('shows a decision past its expiry as expired in red', () => {
		on(2026, 2, 25)
		const validity = getDecisionValidity({ expiryDate: '2025-12-31' })

		expect(validity.status).toBe('expired')
		expect(validity.label).toBe('Expired')
		expect(validity.style).toBe('validity--expired')
	})

	it('treats a decision with no expiry as valid from its effective date, with no end', () => {
		on(2026, 4, 1)
		const validity = getDecisionValidity({ effectiveDate: '2026-03-01' })

		expect(validity.status).toBe('active')
		expect(validity.remaining).toBe(`From ${formatDecisionDate('2026-03-01')}`)
	})

	it('shows no validity for a decision without dates', () => {
		on(2026, 4, 1)

		expect(getDecisionValidity({})).toMatchObject({ status: 'unknown', label: '', remaining: null })
	})
})
