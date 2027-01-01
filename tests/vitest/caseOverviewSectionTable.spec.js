/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqGrant, Verantwoording en vaststelling: one card holds the rows, the
 * Bewijsstukken table and the explanation. An overview section may carry a
 * `table` over a case endpoint and `notes` paragraphs.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({ getLanguage: () => 'nl' }))

const { resolveOverviewSections, rowSourcesOf, tableOf } =
	await import('../../src/utils/caseOverviewSections.js')
const { formatDate } = await import('../../src/utils/caseHelpers.js')

const subsidie = JSON.parse(
	fs.readFileSync(
		path.join(
			__dirname,
			'../..',
			'lib/Settings/packages/subsidie/case-type.json',
		),
		'utf8',
	),
)
const declared = subsidie.caseType.overviewSections
const verantwoording = declared.find((section) => section.id === 'verantwoording')
const caseObject = { id: 'c-1', properties: [] }

const accountability = {
	interimReports: [],
	recoveries: [],
	evidence: [
		{
			title: 'tussenrapportage-2026.pdf',
			sha256: '3f9a0b6e5d4c3b2a19f8e7d6c5b4a39281706f5e4d3c2b1a0f9e8d7c6b5ac21e',
			kind: 'voortgangsrapport',
			keepUntil: '2033-12-31',
			keepYears: 7,
			archiveStatus: 'active',
		},
		{ title: '', kind: 'invoice', keepUntil: '', archiveStatus: 'archived' },
	],
}

describe('an overview section with a table', () => {
	it('reads its table from the same case endpoint as the rows', () => {
		expect(rowSourcesOf(declared)).toContain('grant-accountability')
		expect(
			rowSourcesOf([
				{
					id: 'x',
					title: 'X',
					table: {
						source: 'other-list',
						columns: [{ label: 'A', value: '{a}' }],
					},
				},
			]),
		).toEqual(['other-list'])
	})

	it("draws the evidence as DqGrant's Bewijsstukken table, values in words", () => {
		const section = resolveOverviewSections(
			declared,
			caseObject,
			{},
			{},
			{ 'grant-accountability': accountability },
		).find((entry) => entry.id === 'verantwoording')
		expect(section.table.title).toBe('Bewijsstukken')
		expect(section.table.columns).toEqual([
			'Bestand',
			'Soort',
			'Bewaren tot',
			'Archief',
		])
		expect(section.table.rows).toEqual([
			[
				'tussenrapportage-2026.pdf',
				'Tussenrapportage',
				formatDate('2033-12-31') + ', 7 jaar',
				'Actief',
			],
			['Zonder titel', 'Kostenbewijs', 'Niet ingesteld', 'Gearchiveerd'],
		])
		expect(section.table.state).toBe('ready')
		expect(section.notes).toHaveLength(2)
		expect(section.notes[0]).toMatch(/^De soort wordt herkend bij het uploaden/)
	})

	it('writes the retention years after the keep-until day when the document holds them, as DqGrant', () => {
		// @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3-checks
		const evidence = [
			{
				title: 'activiteitenverslag-q3.pdf',
				kind: 'voortgangsrapport',
				keepUntil: '2033-12-31',
				keepYears: null,
				archiveStatus: 'active',
			},
		]
		const table = tableOf(verantwoording.table, caseObject, {
			'grant-accountability': { ...accountability, evidence },
		})
		expect(table.rows[0][2]).toBe(formatDate('2033-12-31'))
	})

	it('puts the shortened sha256 under the file and draws the archive state as a pill', () => {
		const table = tableOf(verantwoording.table, caseObject, {
			'grant-accountability': accountability,
		})
		expect(table.subs).toEqual([
			['sha256 3f9a…c21e', '', '', ''],
			['', '', '', ''],
		])
		expect(table.tones).toEqual([
			['', '', '', 'success'],
			['', '', '', 'neutral'],
		])
		const unknown = tableOf(
			{
				source: 'x',
				columns: [
					{
						label: 'A',
						value: '{s}',
						pill: { field: 's', tones: { a: 'loud' } },
					},
				],
			},
			caseObject,
			{ x: [{ s: 'a' }, { s: '' }] },
		)
		expect(unknown.tones).toEqual([['neutral'], ['']])
		// A pill reads a text value only: a number or a missing field draws no pill.
		const notText = tableOf({ source: 'x', columns: [{ label: 'A', value: '{s}', pill: { field: 's', tones: { 3: 'error' } } }] }, caseObject, { x: [{ s: 3 }, {}] })
		expect(notText.tones).toEqual([[''], ['']])
	})

	it('says so while reading, on an error, and when the list is empty', () => {
		expect(tableOf(verantwoording.table, caseObject, {}).state).toBe('loading')
		expect(
			tableOf(verantwoording.table, caseObject, {
				'grant-accountability': null,
			}).state,
		).toBe('error')
		const empty = tableOf(verantwoording.table, caseObject, {
			'grant-accountability': { evidence: [] },
		})
		expect(empty.state).toBe('ready')
		expect(empty.rows).toEqual([])
		expect(empty.empty).toBe('Nog geen bewijsstukken op deze zaak')
	})

	it('leaves a section without a table as it was', () => {
		const verlening = resolveOverviewSections(
			declared,
			caseObject,
			{},
			{},
			{},
		).find((entry) => entry.id === 'verlening')
		expect(verlening.table).toBeNull()
		expect(verlening.notes).toEqual([])
	})
})
