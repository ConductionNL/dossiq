/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Fields tab of a case type lists the type's own fields with their kind and
 * whether they are required, adds and edits them in place, and offers the
 * property vocabulary as kinds.
 *
 * @spec openspec/specs/property-definition-management/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

function read(path) {
	return JSON.parse(readFileSync(resolve(__dirname, '../..', path), 'utf8'))
}
const manifest = read('src/manifest.json')
const register = read('lib/Settings/dossiq_register.json')
const definition = register.components.schemas.propertyDefinition
const page = manifest.pages.find((p) => p.id === 'CaseTypeDetail')
const widget = page.config.widgets.find((w) => w.id === 'case-type-fields-editor')
const content = widget.content

describe('the fields tab of a case type', () => {
	it('lists the property definitions linked to the case being edited', () => {
		expect(widget.type).toBe('object-list')
		expect(content.schema).toBe('propertyDefinition')
		expect(content.filter).toEqual({ caseType: '@objectId' })
	})

	it('shows the name, the kind and the required flag of each row', () => {
		const keys = content.columns.map((c) => c.key)
		expect(keys).toEqual(
			expect.arrayContaining(['name', 'propertyType', 'isRequired']),
		)
		const required = content.columns.find((c) => c.key === 'isRequired')
		expect(required.formatter).toBe('fieldFill')
	})

	it('offers an Add button that opens a create form on the same schema', () => {
		expect(content.addLabel).toBe('Add field')
		expect(content.formTitle.create).toBe('Add field')
		expect(content.formIncludeFields).toEqual(
			expect.arrayContaining(['name', 'propertyType', 'isRequired']),
		)
	})

	it('edits a row in place and titles the form for an edit', () => {
		expect(content.editable).toBe(true)
		expect(content.formTitle.edit).toBe('Edit field')
		expect(definition.properties.isRequired).toMatchObject({
			type: 'boolean',
			default: false,
		})
	})

	it('needs only a name, so a field saved with a name, a kind and required is valid', () => {
		expect(definition.required).toEqual(['name'])
		expect(definition.properties.caseType.$ref).toBe('caseType')
	})
})

describe('the kind of a field', () => {
	const kinds = definition.properties.propertyType.enum

	it('offers the number and date kinds the scenario names', () => {
		expect(kinds).toEqual(expect.arrayContaining(['string', 'number', 'date']))
	})

	it('keeps the kinds the editor no longer offers readable for a stored field', () => {
		expect(kinds).toEqual(
			expect.arrayContaining(['enum', 'json', 'url', 'email']),
		)
	})

	it('has no repeated kind', () => {
		expect(new Set(kinds).size).toBe(kinds.length)
	})
})
