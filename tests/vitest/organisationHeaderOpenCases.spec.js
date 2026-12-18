/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqOrganisation names the open cases in the header line, "· 1 lopende
 * zaak", not as a pill beside the legal form (DqContact keeps its pill).
 *
 * @spec openspec/changes/archive/2026-11-28-organisation-header-open-cases/specs/party-pages/spec.md#requirement-the-organisation-header-line-counts-its-open-cases
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { expandedManifest } from './helpers/expandedManifest.js'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const config = expandedManifest().pages.find(
	(page) => page.id === 'OrganisationDetail',
).config
const nl = read('l10n/source/nl.json').translations

describe('organisation header open cases (DqOrganisation)', () => {
	it('counts the open cases the organisation requested', () => {
		expect(config.headerMetaCounts).toEqual({
			open: {
				register: 'dossiq',
				schema: 'case',
				filter: { requester: '@objectId', isFinalStatus: false },
			},
		})
	})

	it('names them in the singular or plural, and nothing for none', () => {
		expect(config.headerMeta.count).toBe('open')
		expect(config.headerMeta.zero).toBe('')
		expect(nl[config.headerMeta.one]).toBe('{count:open} lopende zaak')
		expect(nl[config.headerMeta.other]).toBe('{count:open} lopende zaken')
	})

	it('draws no open-case pill any more', () => {
		// The template's legal-status pill stays, drawn for no value (an empty
		// `values` list), and it counts nothing: the count is the header line's.
		expect(config.statusPill?.countFrom).toBeUndefined()
		expect(config.statusPill?.values ?? []).toEqual([])
	})
})
