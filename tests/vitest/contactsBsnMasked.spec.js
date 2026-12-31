// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Contacts list shows a resident's BSN masked: only the last four digits
 * are readable, as the BSN column's `masked` formatter draws it.
 *
 * @spec openspec/specs/initiator-display/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const contacts = manifest.pages.find(
	(page) => page.id === 'Contacts' && page.config.schema === 'brpPerson',
).config
const bsn = contacts.columns.find(
	(column) => column.key === 'citizenServiceNumber',
)

// Loaded at collection, as formatters.spec.js does: a cold transform of the
// library's import graph inside a test can outrun the test's timeout.
const { BUILT_IN_FORMATTERS } =
	await import('@conduction/nextcloud-vue/src/utils/builtInFormatters.js')

describe('initiator-display: the BSN is masked in the list', () => {
	it('draws the BSN column with the masked formatter', () => {
		expect(bsn.formatter).toBe('masked')
	})

	it('reads *****7609 for the seeded BSN 123457609', () => {
		const format = BUILT_IN_FORMATTERS[bsn.formatter]
		const row = { citizenServiceNumber: '123457609' }

		expect(format(row.citizenServiceNumber, row, null, bsn.formatterOptions)).toBe('*****7609')
	})
})
