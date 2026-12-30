/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An overview card that looks the case up in another register: the query it
 * sends, and what it shows for found, not found, unknown and still reading.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import {
	lookupParamsOf,
	lookupPathOf,
	resolveOverviewSections,
} from '../../src/utils/caseOverviewSections.js'

const section = {
	id: 'address',
	title: 'Address',
	note: 'Checked',
	lookup: {
		register: 'bag',
		schema: 'nummeraanduiding',
		match: { postcode: 'postcode', huisnummer: 'number' },
		label: 'Address',
		value: '{street} {number}{letter}, {postcode}',
		found: 'Exists',
		notFoundPill: 'Not found',
		notFound: 'Not in the register',
		unknown: 'Fill in the address',
	},
}
const caseObject = {
	properties: [
		{ name: 'postcode', value: '3811KX' },
		{ name: 'number', value: ' 12 ' },
	],
}

describe('lookupParamsOf', () => {
	it('sends each match key with the value of the named case property, and a limit', () => {
		expect(lookupParamsOf(section, caseObject)).toEqual({
			postcode: '3811KX',
			huisnummer: '12',
			_limit: 10,
		})
	})

	it('keeps a filter key with brackets as it is written', () => {
		const nested = {
			lookup: {
				...section.lookup,
				match: { '_element[adressen][postcode]': 'postcode' },
				limit: 3,
			},
		}
		expect(lookupParamsOf(nested, caseObject)).toEqual({
			'_element[adressen][postcode]': '3811KX',
			_limit: 3,
		})
	})

	it('reads nothing while a matched property is empty or the lookup is incomplete', () => {
		expect(
			lookupParamsOf(section, {
				properties: [{ name: 'postcode', value: '3811KX' }],
			}),
		).toBeNull()
		expect(
			lookupParamsOf({ lookup: { register: 'bag', match: {} } }, caseObject),
		).toBeNull()
		expect(lookupParamsOf(section, null)).toBeNull()
	})

	it('reads on the register and schema of the lookup', () => {
		expect(lookupPathOf(section)).toBe(
			'/apps/openregister/api/objects/bag/nummeraanduiding',
		)
	})
})

describe('a lookup section', () => {
	const resolve = (found, object = caseObject) =>
		resolveOverviewSections([section], object, {}, { address: found })[0]

	it('shows a row per found object, filled from its fields, with the found pill', () => {
		const resolved = resolve([
			{ street: 'Broodmarkt', number: 12, postcode: '3811KX' },
		])

		expect(resolved.pill).toBe('Exists')
		expect(resolved.rows).toEqual([
			{ label: 'Address', value: 'Broodmarkt 12, 3811KX' },
		])
		expect(resolved.note).toBe('Checked')
	})

	it('says so when the register has no match', () => {
		const resolved = resolve([])

		expect(resolved.pill).toBe('Not found')
		expect(resolved.rows).toEqual([])
		expect(resolved.note).toBe('Not in the register')
	})

	it('asks for the data when the case lacks it or the read failed', () => {
		expect(resolve(undefined, { properties: [] }).note).toBe(
			'Fill in the address',
		)
		expect(resolve(null).note).toBe('Fill in the address')
	})

	it('shows nothing yet while the read is on its way', () => {
		expect(resolve(undefined)).toMatchObject({ rows: [], pill: '', note: '' })
	})
})

describe('the sole proprietorship registration', () => {
	const pkg = JSON.parse(
		fs.readFileSync(
			path.join(
				__dirname,
				'../../lib/Settings/packages/handelsregister-inschrijving/case-type.json',
			),
			'utf8',
		),
	)
	const caseType = pkg.caseType.find(
		(type) => type.identifier === 'kvk-inschrijving-eenmanszaak',
	)
	const names = pkg.propertyDefinitions
		.filter((row) => row.caseType === caseType.id)
		.map((row) => row.name)

	it('looks its visiting address up in the BAG and in the KVK register by fields it carries', () => {
		const lookups = caseType.overviewSections.map((entry) => entry.lookup)

		expect(
			lookups.map((lookup) => `${lookup.register}/${lookup.schema}`),
		).toEqual(['bag/nummeraanduiding', 'kvk/vestiging'])
		for (const lookup of lookups) {
			for (const field of Object.values(lookup.match)) {
				expect(names).toContain(field)
			}
		}
	})
})
