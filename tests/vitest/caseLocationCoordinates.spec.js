// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The coordinates of a chosen address (dossiq#6052): what the address search
 * emitted, else the GeoJSON point of integriq's normalised result.
 *
 * @spec openspec/specs/case-dashboard-view/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	caseLocationRecord,
	coordinatesOf,
} from '../../src/services/caseLocationApi.js'

const INTEGRIQ_RESULT = {
	bagAddressId: '0518200000747141',
	location: { type: 'Point', coordinates: [4.31, 52.08] },
}

describe('coordinatesOf', () => {
	it('takes the coordinates the search emitted first', () => {
		expect(
			coordinatesOf({
				result: INTEGRIQ_RESULT,
				coordinates: { lat: 52.1, lng: 4.3 },
			}),
		).toEqual({ lat: 52.1, lng: 4.3 })
	})

	it("reads integriq's GeoJSON point ([lng, lat]) when the search emitted none", () => {
		expect(
			coordinatesOf({ result: INTEGRIQ_RESULT, coordinates: null }),
		).toEqual({ lat: 52.08, lng: 4.31 })
	})

	it('is null when neither names coordinates', () => {
		expect(coordinatesOf({ result: { bagAddressId: 'x' } })).toBeNull()
		expect(
			coordinatesOf({
				result: { location: { type: 'Polygon', coordinates: [[0, 0]] } },
			}),
		).toBeNull()
		expect(coordinatesOf(null)).toBeNull()
	})
})

describe('caseLocationRecord with an integriq result', () => {
	it('saves the GeoJSON point as latitude and longitude', () => {
		const record = caseLocationRecord('case-1', {
			result: INTEGRIQ_RESULT,
			coordinates: null,
			address: 'Stationsweg 1',
		})
		expect(record.latitude).toBe(52.08)
		expect(record.longitude).toBe(4.31)
		expect(record.addressDesignationId).toBe('0518200000747141')
	})
})
