/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Handelsregister packages give their queue team a read on every case
 * type, through the generic `handling.teams` (case-access-by-handling-team).
 *
 * @spec openspec/specs/case-access-control/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const PACKAGES = [
	'handelsregister-inschrijving',
	'handelsregister-mutaties',
	'handelsregister-kwaliteit',
]
const caseTypes = PACKAGES.flatMap(
	(id) =>
		JSON.parse(
			fs.readFileSync(
				path.join(ROOT, 'lib/Settings/packages', id, 'case-type.json'),
				'utf8',
			),
		).caseType,
)

describe('Handelsregister queue team', () => {
	it('lets the queue team handle every case type, as its own team or beside it', () => {
		expect(caseTypes.length).toBeGreaterThan(0)
		for (const caseType of caseTypes) {
			const teams = [
				caseType.handling.defaultGroup,
				...(caseType.handling.teams || []),
			]
			expect(teams, caseType.identifier).toContain('kvk-registratie')
		}
	})

	it('keeps the specialist team as the default group and never repeats it', () => {
		const ubo = caseTypes.find(
			(caseType) => caseType.identifier === 'kvk-ubo-opgave',
		)
		expect(ubo.handling).toEqual({
			defaultGroup: 'kvk-ubo-register',
			teams: ['kvk-registratie'],
		})
		const own = caseTypes.find(
			(caseType) => caseType.identifier === 'kvk-inschrijving-eenmanszaak',
		)
		expect(own.handling).toEqual({ defaultGroup: 'kvk-registratie' })
	})
})
