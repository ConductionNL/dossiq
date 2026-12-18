/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A contact and an organisation say which source owns them, and a
 * source-owned contact offers no plain delete (DOSSIQ-FIXES #3187).
 *
 * @spec openspec/specs/party-pages/spec.md#requirement-a-party-says-which-source-owns-it-and-a-source-owned-party-offers-no-plain-delete
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { expandedManifest } from './helpers/expandedManifest.js'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const pages = expandedManifest().pages
const nl = read('l10n/source/nl.json').translations
const page = (id) => pages.find((candidate) => candidate.id === id).config
function widgetIn(config, id) {
	return config.sideColumn
		.map((entry) =>
			typeof entry === 'string'
				? (config.widgets || []).find((widget) => widget.id === entry)
				: entry,
		)
		.find((widget) => widget && widget.id === id)
}

describe.each([
	['ContactDetail', 'side-source', 'brpPerson'],
	['OrganisationDetail', 'org-source', 'kvkCompany'],
])('%s Source card', (pageId, cardId, schema) => {
	const card = widgetIn(page(pageId), cardId)

	it('sits in the side column', () => {
		expect(card).toBeTruthy()
	})

	it("reads dossiq's ownership answer for its own schema", () => {
		expect(card.content.endpointSource.url).toBe(
			'/apps/dossiq/api/parties/@objectId/ownership',
		)
		expect(card.content.endpointSource.params.schema).toBe(schema)
	})

	it('shows only for a source-owned party', () => {
		expect(card.visibleWhen).toEqual({
			endpoint: `/apps/dossiq/api/parties/@objectId/ownership?schema=${schema}`,
			field: 'sourceOwned',
			op: 'eq',
			value: true,
		})
	})

	it('speaks Dutch', () => {
		for (const field of card.content.fields) {
			const words = field.label || field.text
			expect(nl[words], words).toBeTruthy()
			for (const value of Object.values(field.map || {})) {
				expect(nl[value], value).toBeTruthy()
			}
		}
	})
})

describe('ContactDetail delete', () => {
	const remove = page('ContactDetail').headerActions.find(
		(action) => action.id === 'contact-delete',
	)

	it('is offered only for a party no source owns', () => {
		expect(remove.visibleWhen).toEqual({
			endpoint:
				'/apps/dossiq/api/parties/@objectId/ownership?schema=brpPerson',
			field: 'sourceOwned',
			op: 'eq',
			value: false,
		})
	})

	it('keeps its rights check', () => {
		expect(remove.requires.action).toBe('delete')
	})
})
