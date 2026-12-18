/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqAdminAdvanced 'Verwerkingen (FG)' on its in-app page: the catalogue row
 * counts only dossiq's activities, the unclassified row counts the case types that
 * name no activity.
 *
 * @spec openspec/specs/admin-data-access/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import {
	catalogueState,
	DOSSIQ_ACTIVITY_CODES,
	unclassifiedCaseTypes,
} from '../../src/views/settings/processingRegisterRows.js'

const ROOT = path.resolve(__dirname, '../..')

describe('the processing register rows', () => {
	it('knows the same activities the repair step seeds', () => {
		const catalogue = JSON.parse(
			fs.readFileSync(
				path.join(ROOT, 'lib/Settings/verwerkingsactiviteiten.json'),
				'utf8',
			),
		)
		expect(DOSSIQ_ACTIVITY_CODES).toEqual(
			catalogue.activities.map((activity) => activity.code),
		)
	})

	it("counts only dossiq's activities, and the confirmed ones among them", () => {
		const state = catalogueState([
			{
				code: 'zaakafhandeling',
				status: 'published',
				updated: '2026-10-01T12:00:00+00:00',
			},
			{
				code: 'behandelen-klacht',
				status: 'concept',
				updated: '2026-09-01T12:00:00+00:00',
			},
			{
				code: 'pipelinq-leads',
				status: 'published',
				updated: '2026-12-01T12:00:00+00:00',
			},
		])
		expect(state).toEqual({
			total: 2,
			confirmed: 1,
			lastChanged: '2026-10-01T12:00:00+00:00',
		})
	})

	it('reads an empty or missing answer as an empty catalogue', () => {
		expect(catalogueState(undefined)).toEqual({
			total: 0,
			confirmed: 0,
			lastChanged: null,
		})
	})

	it('counts the case types that name no processing activity', () => {
		const left = unclassifiedCaseTypes([
			{ title: 'Klacht', verwerkingsactiviteit: 'behandelen-klacht' },
			{ title: 'Melding' },
			{ title: 'Subsidie', verwerkingsactiviteit: ' ' },
		])
		expect(left.map((caseType) => caseType.title)).toEqual([
			'Melding',
			'Subsidie',
		])
	})
})
