/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqContacts draws "Geheimhouding" beside the BSN of a resident whose
 * data is protected.
 *
 * @spec openspec/changes/archive/2026-11-28-contacts-secrecy-pill/specs/party-pages/spec.md#requirement-the-contacts-list-marks-a-protected-resident-beside-the-bsn
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const contacts = read('src/manifest.json').pages.find(
	(page) => page.id === 'Contacts' && page.config.schema === 'brpPerson',
).config
const nl = read('l10n/source/nl.json').translations

describe('contacts list secrecy pill (DqContacts)', () => {
	it('puts "Geheimhouding" beside the BSN of a protected resident', () => {
		const bsn = contacts.columns.find(
			(column) => column.key === 'citizenServiceNumber',
		)
		expect(bsn.pills).toEqual([
			{
				field: 'indicatieGeheim',
				equals: true,
				label: 'Data protection',
				variant: 'warning',
			},
		])
		expect(nl['Data protection']).toBe('Geheimhouding')
	})

	it('gives the BSN 240px and wraps it, so "Data protection" fits beside the masked BSN and is never cut by the ellipsis (dossiq#5820)', () => {
		const bsn = contacts.columns.find(
			(column) => column.key === 'citizenServiceNumber',
		)
		expect(bsn.width).toBe('240px')
		expect(bsn.cellClass).toBe('cn-cell--wrap')
	})
})
