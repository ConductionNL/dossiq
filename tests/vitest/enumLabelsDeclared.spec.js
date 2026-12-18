// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * User-facing enums declare x-enum-labels, so a generic surface renders a
 * label instead of the stored token (dossiq#2619), and every label has an
 * English and a Dutch catalogue entry.
 *
 * @spec openspec/specs/translated-percent-sign/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const en = read('l10n/source/en.json').translations
const nl = read('l10n/source/nl.json').translations

const DECLARED = [
	['lib/Settings/dossiq_register.json', 'case', 'confidentiality'],
	['lib/Settings/dossiq_register.json', 'case', 'archiveStatus'],
	['lib/Settings/dossiq_register.json', 'case', 'archiveNomination'],
	['lib/Settings/dossiq_register.json', 'case', 'paymentIndication'],
	['lib/Settings/dossiq_register.json', 'case', 'procedureType'],
	['lib/Settings/dossiq_register.json', 'case', 'qualityStatus'],
	['lib/Settings/dossiq_register.json', 'case', 'firstResponseStatus'],
	['lib/Settings/dossiq_register.json', 'case', 'priority'],
	['lib/Settings/dossiq_register.json', 'complaint', 'priority'],
	['lib/Settings/register.d/50-zaakportaal.json', 'portaalBericht', 'direction'],
	['lib/Settings/register.d/dso-omgevingsloket.json', 'case', 'procedureType'],
	[
		'lib/Settings/register.d/70-documents-of-the-case.json',
		'informatieobject',
		'direction',
	],
	[
		'lib/Settings/register.d/70-documents-of-the-case.json',
		'informatieobject',
		'vertrouwelijkheidaanduiding',
	],
	[
		'lib/Settings/register.d/89-search-outcome-and-admissibility.json',
		'case',
		'documentSearchOutcome',
	],
	[
		'lib/Settings/register.d/54-data-subject-request.json',
		'case',
		'dataSubjectRequestType',
	],
]

describe('x-enum-labels on user-facing enums', () => {
	it.each(DECLARED)('%s %s.%s labels every value', (file, schema, property) => {
		const definition = read(file).components.schemas[schema].properties[property]
		const values = definition.enum.filter((value) => value !== null)
		expect(Object.keys(definition['x-enum-labels'] ?? {}).sort()).toEqual(
			[...values].sort(),
		)
	})

	it.each(DECLARED)(
		'%s %s.%s has catalogue entries for its labels',
		(file, schema, property) => {
			const labels = Object.values(
				read(file).components.schemas[schema].properties[property][
					'x-enum-labels'
				],
			)
			expect(
				labels.filter((label) => !(label in en) || !(label in nl)),
			).toEqual([])
		},
	)
})
