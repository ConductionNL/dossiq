/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Retiring the standalone locations page retired a page, not data: the
 * register still holds the case-location schema, with the case link, and the
 * case detail still draws the locations that point at the case.
 *
 * @spec openspec/specs/case-location-surface/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')

const register = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'lib', 'Settings', 'dossiq_register.json'), 'utf8'),
)
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)

/** The first object under `node` whose id is `id`, at any depth. */
function findById(node, id) {
	if (Array.isArray(node)) {
		return node.map((item) => findById(item, id)).find(Boolean)
	}
	if (node !== null && typeof node === 'object') {
		return node.id === id ? node : Object.values(node).map((item) => findById(item, id)).find(Boolean)
	}
	return undefined
}

describe('location data survives the retired locations page', () => {
	it('keeps the case-location schema, which links a location to its case', () => {
		const schema = register.components.schemas['case-location']

		expect(schema, 'the schema is in the register').toBeTruthy()
		expect(Object.keys(schema.properties)).toEqual(
			expect.arrayContaining(['case', 'latitude', 'longitude', 'formattedAddress']),
		)
		expect(schema.required).toContain('case')
	})

	it('draws the locations that point at the case on the case detail', () => {
		const caseDetail = manifest.pages.find((page) => page.id === 'CaseDetail')
		const widget = findById(caseDetail.config.widgets, 'case-location-map')

		expect(widget, 'the map widget is declared on the case detail').toBeTruthy()
		expect(widget.type).toBe('map')
		expect(JSON.stringify(widget)).toContain('"schema":"case-location"')
		expect(JSON.stringify(widget)).toContain('@objectId')
	})
})
