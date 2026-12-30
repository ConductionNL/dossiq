/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Overview cards as case type configuration: rows read the case, and the three
 * procedure case types declare their cards and leave the generic ones out.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import {
	labelIn,
	resolveOverviewSections,
} from '../../src/utils/caseOverviewSections.js'

function read(...parts) {
	return JSON.parse(
		fs.readFileSync(path.join(__dirname, '../..', ...parts), 'utf8'),
	)
}

describe('resolveOverviewSections', () => {
	const declared = [
		{
			id: 'hearing',
			title: 'Hearing',
			pillField: 'state',
			rows: [
				{ label: 'When', field: 'when' },
				{ label: 'Case', field: 'title' },
				{ label: 'Report', field: 'report' },
				{ label: 'Fixed', value: 'Text' },
			],
		},
	]

	it('reads the properties first, then the case, and shows a dash for nothing', () => {
		const [section] = resolveOverviewSections(declared, {
			title: 'A case',
			properties: { when: '5 nov', state: 'Planned' },
		})

		expect(section.pill).toBe('Planned')
		expect(section.rows.map((row) => row.value)).toEqual([
			'5 nov',
			'A case',
			'—',
			'Text',
		])
	})

	it('reads the properties as the case stores them, a list of named entries', () => {
		const [section] = resolveOverviewSections(declared, {
			title: 'A case',
			properties: [
				{ name: 'when', value: '5 nov' },
				{ name: 'state', value: 'Planned' },
			],
		})

		expect(section.pill).toBe('Planned')
		expect(section.rows.map((row) => row.value)).toEqual([
			'5 nov',
			'A case',
			'—',
			'Text',
		])
	})

	it('draws nothing without a case or a list, and leaves out a section without a title', () => {
		expect(resolveOverviewSections(declared, null)).toEqual([])
		expect(resolveOverviewSections(null, {})).toEqual([])
		expect(resolveOverviewSections([{ id: 'x' }], {})).toEqual([])
	})

	it('writes a stored date or date-time as a date in words, not as the stored string', () => {
		const rows = [
			{ label: 'Received', field: 'receivedAt' },
			{ label: 'Day', field: 'day' },
			{ label: 'Code', field: 'code' },
		]
		const [section] = resolveOverviewSections([{ id: 'a', title: 'A', rows }], {
			receivedAt: '2026-11-23T00:50:43+00:00',
			day: '2026-11-20',
			code: '2026-4833',
		})
		const words = (iso) =>
			new Date(iso).toLocaleDateString(undefined, {
				month: 'short',
				day: 'numeric',
				year: 'numeric',
			})

		expect(section.rows.map((row) => row.value)).toEqual([
			words('2026-11-23T00:50:43+00:00'),
			words('2026-11-20'),
			'2026-4833',
		])
	})

	it("reads a label written per language in the reader's language, then Dutch", () => {
		expect(labelIn({ nl: 'Gegevens', en: 'Details' }, 'en')).toBe('Details')
		expect(labelIn({ nl: 'Gegevens', en: 'Details' }, 'en_GB')).toBe('Details')
		expect(labelIn({ nl: 'Gegevens', en: 'Details' }, 'de')).toBe('Gegevens')
		expect(labelIn('Gegevens', 'en')).toBe('Gegevens')
		expect(labelIn(undefined, 'en')).toBe('')
		const [section] = resolveOverviewSections(
			[
				{
					id: 'a',
					title: { nl: 'Gegevens', en: 'Details' },
					intro: { nl: 'Uitleg', en: 'Explanation' },
					rows: [
						{ label: { nl: 'Klager', en: 'Complainant' }, field: 'who' },
					],
				},
			],
			{ who: 'R. de Boer' },
		)
		expect(section.title).toBe('Details')
		expect(section.intro).toBe('Explanation')
		expect(section.rows).toEqual([
			{ label: 'Complainant', value: 'R. de Boer', muted: false },
		])
	})

	it('shows no object as a value', () => {
		const [section] = resolveOverviewSections(
			[{ id: 'a', title: 'A', rows: [{ label: 'L', field: 'o' }] }],
			{ o: { secret: 1 } },
		)

		expect(section.rows[0].value).toBe('—')
	})
})

describe('the procedure case types', () => {
	const types = [
		read('lib', 'Settings', 'packages', 'subsidie', 'case-type.json').caseType,
		read(
			'lib',
			'Settings',
			'packages',
			'aanbesteding',
			'case-type.json',
		).caseType.find((row) => row.title === 'Aanbesteding'),
		read('lib', 'Settings', 'dossiq_register.json').components.objects.find(
			(row) => (row.title?.nl ?? row.title) === 'Klacht behandeling',
		),
	]

	it('declare their sections and leave out the generic priority and locations cards', () => {
		for (const type of types) {
			expect(type.overviewSections.length).toBeGreaterThan(0)
			expect(type.overviewCards).toContain('case-overview-sections')
			expect(type.overviewCards).not.toContain('case-priority-card')
			expect(type.overviewCards).not.toContain('case-locations-card')
		}
	})

	it('puts Voorschotten on the way to Beschikt, not after a closed status', () => {
		const pack = read(
			'lib',
			'Settings',
			'packages',
			'subsidie',
			'case-type.json',
		)
		const flow = read(
			'lib',
			'Settings',
			'packages',
			'subsidie',
			'flows',
			'subsidie.json',
		)
		const status = (name) => pack.statusTypes.find((row) => row.name === name)
		const moves = JSON.parse(flow.transitions)

		expect(status('Voorschotten').isFinal).toBe(false)
		expect(
			moves.some(
				(move) =>
					move.fromStatus === status('In behandeling').id
					&& move.toStatus === status('Voorschotten').id,
			),
		).toBe(true)
		expect(
			moves.some(
				(move) =>
					move.fromStatus === status('Voorschotten').id
					&& move.toStatus === status('Beschikt').id,
			),
		).toBe(true)
		expect(moves.some((move) => move.fromStatus === status('Beschikt').id)).toBe(
			false,
		)
	})
})

describe('a section that offers a choice while its record is empty (DqComplaints Oordeel)', () => {
	const declared = [
		{
			id: 'oordeel',
			title: 'Oordeel',
			record: 'finding',
			choice: { from: 'findingVerdicts' },
			rows: [{ label: 'Oordeel', field: 'verdictLabel' }],
		},
	]
	const caseType = {
		findingVerdicts: [
			{
				key: 'upheld',
				label: { nl: 'Gegrond', en: 'Upheld' },
				hint: { nl: 'De klacht klopt.', en: 'It is right.' },
			},
			{ key: '' },
			{ key: 'dismissed', label: 'Ongegrond' },
		],
	}

	it('lists the case type verdicts with their hints before a finding exists', () => {
		const [section] = resolveOverviewSections(
			declared,
			{ title: 'K' },
			{ finding: {} },
			{},
			{},
			caseType,
		)
		expect(section.choices).toEqual([
			{
				key: 'upheld',
				label: labelIn(caseType.findingVerdicts[0].label),
				hint: labelIn(caseType.findingVerdicts[0].hint),
			},
			{ key: 'dismissed', label: 'Ongegrond', hint: '' },
		])
	})

	it('offers nothing once a finding is recorded, or without a case type', () => {
		expect(
			resolveOverviewSections(
				declared,
				{ title: 'K' },
				{ finding: { verdictLabel: 'Gegrond' } },
				{},
				{},
				caseType,
			)[0].choices,
		).toEqual([])
		expect(
			resolveOverviewSections(declared, { title: 'K' }, { finding: {} })[0]
				.choices,
		).toEqual([])
	})

	it("leaves the record's facts out while the choice is open, keeping the fixed rows and the waiting button", () => {
		const withLetter = [
			{
				...declared[0],
				rows: [
					{ label: 'Oordeel', field: 'verdictLabel' },
					{
						label: 'Antwoordbrief',
						value: {
							nl: 'Wordt gemaakt uit de sjabloon',
							en: 'Made from the template',
						},
						muted: true,
					},
				],
				pendingAction: {
					nl: 'Antwoordbrief maken',
					en: 'Write reply letter',
				},
			},
		]

		const [open] = resolveOverviewSections(
			withLetter,
			{ title: 'K' },
			{ finding: {} },
			{},
			{},
			caseType,
		)
		expect(open.rows).toEqual([
			{
				label: 'Antwoordbrief',
				value: labelIn(withLetter[0].rows[1].value),
				muted: true,
			},
		])
		expect(open.pendingAction).toBe(labelIn(withLetter[0].pendingAction))

		const [recorded] = resolveOverviewSections(
			withLetter,
			{ title: 'K' },
			{ finding: { verdictLabel: 'Gegrond' } },
			{},
			{},
			caseType,
		)
		expect(recorded.rows.map((row) => row.value)).toEqual([
			'Gegrond',
			labelIn(withLetter[0].rows[1].value),
		])
	})

	it('is declared on the shipped complaint type with the four verdicts of the board', () => {
		const register = read('lib/Settings/dossiq_register.json')
		const complaint = register.components.objects.find(
			(object) => object['@self']?.slug === 'klacht-behandeling',
		)
		const oordeel = complaint.overviewSections.find(
			(section) => section.id === 'oordeel',
		)
		expect(oordeel.choice).toEqual({ from: 'findingVerdicts' })
		expect(complaint.findingVerdicts.map((verdict) => verdict.label.nl)).toEqual(
			['Gegrond', 'Deels gegrond', 'Ongegrond', 'Niet-ontvankelijk'],
		)
		expect(
			complaint.findingVerdicts.every(
				(verdict) => verdict.hint?.nl && verdict.hint?.en,
			),
		).toBe(true)
		// The board's Antwoordbrief line (muted) and the button that waits for the approved verdict.
		const letter = oordeel.rows.find((row) => row.label.nl === 'Antwoordbrief')
		expect(letter.muted).toBe(true)
		expect(letter.value.nl).toContain('Antwoord op klacht (filinq)')
		expect(
			oordeel.actions.find((action) => action.id === 'reply-letter').label.nl,
		).toBe('Antwoordbrief maken')
		expect(
			oordeel.actions.find((action) => action.id === 'reply-letter')
				.enabledWhen,
		).toEqual({ set: 'approvedAt' })
	})
})
