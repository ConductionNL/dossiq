/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DqVthSettings Handhavingsstrategie: the active matrix as facts (Matrix,
 * Versie, Laatst gewijzigd). The table of every version stays, behind
 * "Eerdere versies", so no version is out of reach.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { fold } from './support/foldSource.js'

const root = path.resolve(__dirname, '../..')
const admin = fs.readFileSync(
	path.join(root, 'src/views/settings/AdminRoot.vue'),
	'utf8',
)
const nl = JSON.parse(
	fs.readFileSync(path.join(root, 'l10n/source/nl.json'), 'utf8'),
).translations
const section = admin.slice(
	admin.indexOf('id="section-enforcement-strategy"'),
	admin.indexOf(
		'</CnSettingsSection>',
		admin.indexOf('id="section-enforcement-strategy"'),
	),
)

describe('the enforcement strategy card (DqVthSettings)', () => {
	it('shows the active matrix as facts', () => {
		expect(section).toContain('<CnFactsWidget')
		expect(section).toContain(':content="enforcementMatrixFacts"')
		expect(admin).toMatch(
			/enforcementMatrixFacts\(\) \{[\s\S]*?filter: \{ active: true \}/,
		)
	})

	it('keeps every version behind Eerdere versies', () => {
		expect(section).toMatch(/<CnWidgetObjectTable\s+v-if="showEarlierMatrices"/)
		expect(nl['Earlier versions']).toBe('Eerdere versies')
	})

	it('warns when more than one matrix is active (dossiq#6031)', () => {
		expect(fold(section)).toMatch(
			/<NcNoteCard v-if="activeMatrixCount > 1" type="warning" data-testid="enforcement-two-active">/,
		)
		expect(admin).toMatch(
			/loadActiveMatrixCount\(\) \{[\s\S]*?lhsMatrix'\)[\s\S]*?params: \{ active: true, _limit: 2 \}/,
		)
		expect(admin).toMatch(
			/handler\(tab\) \{\s*if \(tab === 'vth'\) \{\s*this\.loadActiveMatrixCount\(\)/,
		)
		const key =
			'More than one enforcement matrix is active, and the recommendation reads only one of them. Earlier versions lists them all: keep only one active.'
		expect(section).toContain(key)
		expect(nl[key]).toMatch(/^Er is meer dan één handhavingsmatrix actief/)
	})

	it('drops the description the board does not draw', () => {
		expect(section).not.toContain('The matrix that recommends an intervention')
	})
})
