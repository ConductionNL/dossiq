/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The buyer reads a supplier's replies on the supplier's own record
 * (supplier-portal-reads-its-collections task 3, REQ-SUP-COL-01; decision
 * 29 Nov 2026: a supplier reply carries no caseRef, so it is shown on the
 * supplier, not on a tender case).
 *
 * @spec openspec/changes/archive/2026-11-29-supplier-portal-reads-its-collections/tasks.md#task-3
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const pages = read('src/manifest.d/70-privacy-and-procurement.json').pages
const detail = pages.find((page) => page.id === 'SupplierDetail')
const widget = (id) => detail.config.widgets.find((w) => w.id === id)
const register = read('lib/Settings/dossiq_register.json')
const registerFragments = fs
	.readdirSync(path.join(ROOT, 'lib/Settings/register.d'))
	.filter((file) => file.endsWith('.json'))
	.map((file) => read(`lib/Settings/register.d/${file}`))
/**
 * The property names of a schema, in the register and the fragments that extend it.
 *
 * @param {string} name Schema slug.
 * @return {string[]} Property names.
 */
function propertiesOf(name) {
	return [register, ...registerFragments].flatMap((source) =>
		Object.keys(findSchema(source, name)?.properties ?? {}),
	)
}
/**
 * The schema of that name anywhere in the register.
 *
 * @param {object} node Register (or part of it) to search.
 * @param {string} name Schema slug.
 * @return {object|null} The schema.
 */
function findSchema(node, name) {
	if (!node || typeof node !== 'object') {
		return null
	}
	for (const [key, value] of Object.entries(node)) {
		if (key === name && value && typeof value === 'object' && value.properties) {
			return value
		}
		const found = findSchema(value, name)
		if (found) {
			return found
		}
	}
	return null
}
const nl = read('l10n/source/nl.json').translations

describe('the supplier detail page', () => {
	it('is the one detail page of the supplier schema, under the Suppliers list', () => {
		expect(detail.type).toBe('detail')
		expect(detail.config.schema).toBe('supplier')
		expect(detail.route).toBe(
			`${pages.find((page) => page.id === 'Suppliers').route}/:id`,
		)
		expect(
			pages.filter(
				(page) =>
					page.type === 'detail' && page.config.schema === 'supplier',
			),
		).toHaveLength(1)
	})

	it("lists the supplier's own messages, both directions, newest first", () => {
		const messages = widget('supplier-messages')
		expect(messages.type).toBe('object-list')
		expect(messages.content.schema).toBe('supplierMessage')
		expect(messages.content.filter).toEqual({ supplierRef: '@objectId' })
		expect(messages.content.filter.direction).toBeUndefined()
		expect(messages.content.sort).toEqual({ field: 'sentAt', dir: 'desc' })
	})

	it('binds every list column to a property of its schema', () => {
		for (const [id, schema] of [
			['supplier-messages', 'supplierMessage'],
			['supplier-contracts', 'supplierContract'],
		]) {
			const props = propertiesOf(schema)
			widget(id).content.columns.forEach((column) =>
				expect(props).toContain(column.key),
			)
			expect(widget(id).content.filter.supplierRef).toBe('@objectId')
		}
		const supplierProps = propertiesOf('supplier')
		widget('supplier-data').content.include.forEach((key) =>
			expect(supplierProps).toContain(key),
		)
	})

	it('puts every widget on the layout and has Dutch for its texts', () => {
		const placed = detail.config.layout.map((cell) => cell.widgetId)
		detail.config.widgets.forEach((w) => {
			expect(placed).toContain(w.id)
			expect(nl[w.title]).toBeTruthy()
			if (w.content.emptyText) {
				expect(nl[w.content.emptyText]).toBeTruthy()
			}
		})
	})
})
