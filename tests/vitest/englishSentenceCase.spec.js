// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * English labels read in sentence case (dossiq#5300). The manifest, menu and
 * schema titles keep their Title Case keys; the English catalogue renders them
 * in sentence case, as the Dutch catalogue and Nextcloud do. Acronyms and
 * names keep their capitals.
 *
 * @spec openspec/specs/translated-percent-sign/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const en = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n/source/en.json'), 'utf8'),
).translations

const EXPECTED = {
	'Open Cases': 'Open cases',
	'Completed This Month': 'Completed this month',
	'Stalled Cases': 'Stalled cases',
	'Cases by Status': 'Cases by status',
	'Cases by Type': 'Cases by type',
	'Avg Actual (days)': 'Avg actual (days)',
	'Compliance by Case Type': 'Compliance by case type',
	'Distance to Labour Market': 'Distance to labour market',
	'Monthly SLA Trend': 'Monthly SLA trend',
	'My Tasks': 'My tasks',
	'SLA Compliance %': 'SLA compliance %',
	'Follow-Up Required': 'Follow-up required',
	'Contact Date/Time': 'Contact date/time',
	'Mijn Overheid Berichtenbox': 'Mijn Overheid Berichtenbox',
	'StUF-ZKN Endpoints': 'StUF-ZKN endpoints',
}

describe('English catalogue sentence case', () => {
	it.each(Object.entries(EXPECTED))('renders %s as %s', (key, value) => {
		expect(en[key]).toBe(value)
	})

	it('leaves no short Title Case label of three or more words', () => {
		const titleCase = /^[A-Z][a-z]+( [A-Z][a-z]+){2,}$/
		// Dutch names and schema titles, out of scope of the English sentence-case sweep.
		const names = new Set([
			'Mijn Overheid Berichtenbox',
			'Medewerker Rol Toewijzing',
			'Portaal Notificatie Voorkeur',
		])
		const left = Object.values(en).filter(
			(value) =>
				typeof value === 'string'
				&& titleCase.test(value)
				&& !names.has(value),
		)
		expect(left).toEqual([])
	})
})
