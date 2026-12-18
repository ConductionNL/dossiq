/**
 * A case type's question carries where it sits on the case form (`order`), the
 * heading it sits under (`group`) and the example text in its empty input
 * (`placeholder`), set on the attribute catalogue form.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

function read(path) {
	return JSON.parse(readFileSync(resolve(__dirname, '../..', path), 'utf8'))
}
const register = read('lib/Settings/dossiq_register.json')
const manifest = read('src/manifest.json')
const definition = register.components.schemas.propertyDefinition.properties
const extendsForm =
	register.components.schemas.case.properties.caseType[
		'x-openregister-extends-form'
	]

describe('propertyDefinition form layout fields', () => {
	it('declares order as an integer and group and placeholder as short strings', () => {
		expect(definition.order.type).toBe('integer')
		expect(definition.group).toMatchObject({ type: 'string', maxLength: 255 })
		expect(definition.placeholder).toMatchObject({
			type: 'string',
			maxLength: 255,
		})
		for (const key of ['order', 'group', 'placeholder']) {
			expect(definition[key].title).toBeTruthy()
			expect(definition[key].description).toBeTruthy()
			expect(
				register.components.schemas.propertyDefinition.required || [],
			).not.toContain(key)
		}
	})

	it("maps them onto the case form as OpenRegister's layout roles", () => {
		// OpenRegister accepts sort, group and placeholder as extends-form roles
		// since openregister#11163; an older one refuses the whole case schema.
		const fragment = read(
			'lib/Settings/register.d/99-case-form-layout-roles.json',
		)
		const map =
			fragment.components.schemas.case.properties.caseType[
				'x-openregister-extends-form'
			].map
		expect(extendsForm.definitions.schema).toBe('propertyDefinition')
		expect(map).toEqual({
			sort: 'order',
			group: 'group',
			placeholder: 'placeholder',
		})
		const vocabulary = read(
			'tests/schemas/openregister-accepted-vocabulary.json',
		)
		expect(vocabulary.extendsForm.formRoles).toEqual(
			expect.arrayContaining(['sort', 'group', 'placeholder']),
		)
	})

	it('lets an administrator set them on the attribute catalogue form', () => {
		const page = manifest.pages.find(
			(candidate) => candidate.id === 'PropertyDefinitions',
		)
		expect(page.config.includeFields).toEqual(
			expect.arrayContaining(['order', 'group', 'placeholder']),
		)
	})
})

describe('the portal level of a question (decision D16)', () => {
	const fragment = read('lib/Settings/register.d/99-field-portal-level.json')

	it('declares portal on propertyDefinition as none, read or edit, none by default', () => {
		const portal =
			fragment.components.schemas.propertyDefinition.properties.portal
		expect(portal).toMatchObject({
			type: 'string',
			enum: ['none', 'read', 'edit'],
			default: 'none',
		})
		expect(portal.title).toBeTruthy()
		expect(portal.description).toBeTruthy()
	})

	it("hands it to the case form's field as OpenRegister's portal key, whose values it accepts", () => {
		const map =
			fragment.components.schemas.case.properties.caseType[
				'x-openregister-extends-form'
			].map
		expect(map).toEqual({ portal: 'portal' })
		const vocabulary = read(
			'tests/schemas/openregister-accepted-vocabulary.json',
		)
		expect(vocabulary.keys).toContain('portal')
		expect(vocabulary.allowedValues.portal).toEqual(['none', 'read', 'edit'])
	})

	it('lets an administrator set it on the attribute catalogue form', () => {
		const page = manifest.pages.find(
			(candidate) => candidate.id === 'PropertyDefinitions',
		)
		expect(page.config.includeFields).toContain('portal')
	})
})
