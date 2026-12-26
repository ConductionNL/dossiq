/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqVthSettings' last band: the package's flows with version, state and
 * the act each offers, and the checklist the phone preview shows.
 *
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */

import { describe, expect, it } from 'vitest'
import {
	flowAct,
	flowIsActive,
	previewChecklist,
	previewQuestions,
	workflowRows,
} from '../../src/utils/packageWorkflows.js'

const FLOWS = [
	{
		id: 'f-reg',
		title: 'Omgevingsvergunning regulier',
		version: 3,
		lifecycleStatus: 'published',
		isActive: true,
	},
	{
		id: 'f-uit',
		title: 'Omgevingsvergunning uitgebreid',
		version: 2,
		lifecycleStatus: 'published',
		isActive: true,
	},
	{
		id: 'f-lhs',
		title: 'Handhaving volgens de LHS',
		version: 1,
		lifecycleStatus: 'draft',
		isActive: false,
	},
	{
		id: 'f-old',
		title: 'Oude route',
		version: 1,
		lifecycleStatus: 'deprecated',
		isActive: false,
	},
	{
		id: 'other',
		title: 'Not this package',
		version: 1,
		lifecycleStatus: 'published',
		isActive: true,
	},
]

describe('packageWorkflows', () => {
	it("lists the package's flows in its order with version and state, as the board draws them", () => {
		const rows = workflowRows(
			[{ id: 'f-reg' }, { id: 'f-uit' }, { id: 'f-lhs' }, { id: 'gone' }],
			FLOWS,
		)
		expect(
			rows.map((row) => [row.title, row.version, row.state, row.act]),
		).toEqual([
			['Omgevingsvergunning regulier', 'v3', 'Active', 'deactivate'],
			['Omgevingsvergunning uitgebreid', 'v2', 'Active', 'deactivate'],
			['Handhaving volgens de LHS', 'v1', 'Not active', 'activate'],
		])
	})

	it('offers no act on a deprecated version, and reads a row from before the lifecycle enum by isActive', () => {
		expect(flowAct(FLOWS[3])).toBe('')
		expect(flowIsActive({ isActive: true })).toBe(true)
		expect(flowAct({ isActive: false, isDraft: true })).toBe('activate')
	})

	it('previews the first active checklist the package installed, its questions numbered over the sections', () => {
		const checklists = [
			{ id: 'c-asbest', name: 'Asbest', active: false, sections: [] },
			{
				id: 'c-fund',
				name: 'Bouwtoezicht fase 1 - Fundering',
				active: true,
				sections: [
					{
						order: 2,
						items: [
							{
								order: 1,
								label: 'Foto van de bekisting',
								responseType: 'photo',
								required: true,
							},
						],
					},
					{
						order: 1,
						items: [
							{
								order: 2,
								label: 'Betonkwaliteit',
								responseType: 'meerkeuze',
							},
							{
								order: 1,
								label: 'Wapening conform tekening?',
								responseType: 'yes_no_na',
								required: true,
								helpText: 'Meet op drie punten.',
							},
						],
					},
				],
			},
		]
		const checklist = previewChecklist(
			[{ id: 'c-asbest' }, { id: 'c-fund' }],
			checklists,
		)
		expect(checklist.name).toBe('Bouwtoezicht fase 1 - Fundering')
		expect(previewQuestions(checklist)).toEqual([
			{
				number: 1,
				label: 'Wapening conform tekening?',
				kind: 'yes/no',
				required: true,
				help: 'Meet op drie punten.',
			},
			{
				number: 2,
				label: 'Betonkwaliteit',
				kind: 'choice',
				required: false,
				help: '',
			},
			{
				number: 3,
				label: 'Foto van de bekisting',
				kind: 'photo',
				required: true,
				help: '',
			},
		])
	})

	it('has nothing to preview without checklists', () => {
		expect(previewChecklist([], [])).toBeNull()
		expect(previewQuestions(null)).toEqual([])
	})
})

describe('previewChecklist by status', () => {
	it('takes a checklist whose status is active over an earlier inactive one', () => {
		const objects = [
			{ id: 'c1', active: false },
			{ id: 'c2', status: 'active' },
		]
		expect(previewChecklist([{ id: 'c1' }, { id: 'c2' }], objects)?.id).toBe(
			'c2',
		)
	})
})

describe('workflowRows on untidy input', () => {
	it('finds an object by its @self id, titles it from the listing, and shows no version it cannot read', () => {
		const rows = workflowRows(
			[{ id: 'f-x', title: 'Listed title' }],
			[{ '@self': { id: 'f-x' }, version: 'draft', lifecycleStatus: 'draft' }],
		)

		expect(rows).toEqual([
			{
				id: 'f-x',
				title: 'Listed title',
				version: '',
				active: false,
				state: 'Not active',
				act: 'activate',
			},
		])
	})
})
