/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An organisation's name and description are edited from its page: the header
 * offers an open-form action that saves them with PATCH.
 *
 * @spec openspec/specs/organisation-edit/spec.md#requirement-an-organisation-is-edited-from-its-page
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const fragment = JSON.parse(
	fs.readFileSync(
		path.resolve(
			__dirname,
			'../../src/manifest.d/67-environment-organisations.json',
		),
		'utf8',
	),
)
const config = fragment.pages.find(
	(entry) => entry.id === 'EnvironmentOrganisationDetail',
).config
const edit = config.headerActions.find((entry) => entry.id === 'organisation-edit')

describe('the organisation edit action', () => {
	it('is an open-form action in the header of the organisation page', () => {
		expect(edit).toBeDefined()
		expect(edit.type).toBe('open-form')
		expect(edit.label).toBe('Edit')
	})

	it('saves to the organisation itself with PATCH and shows the saved one', () => {
		expect(edit.endpoint.method).toBe('PATCH')
		expect(edit.endpoint.url).toBe(
			'/apps/openregister/api/organisations/@objectId',
		)
		expect(edit.endpoint.responsePath).toBe('organisation')
	})

	it('offers the name and the description, and nothing else', () => {
		expect(Object.keys(edit.formProperties)).toEqual(['name', 'description'])
		expect(edit.formProperties.name.type).toBe('string')
		expect(edit.formProperties.description.format).toBe('textarea')
	})

	it('says whether it saved', () => {
		expect(edit.successMessage).toBe('The organisation is saved.')
		expect(edit.errorMessage).toBe('The organisation was not saved.')
	})
})
