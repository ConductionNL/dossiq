/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqNextStep: a move the engine withholds is in the lifecycle menu, grey,
 * with what it still waits for ("Naar Publiceren"), after the offered moves.
 * `/available-transitions` answers it under `withheld` with its `reasons`.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

import { describe, expect, it } from 'vitest'
import { buildActsMenu } from '../../src/utils/caseActsMenu.js'

const WITHHELD = [
	{
		id: 't-publish',
		label: 'Naar publicatie',
		toStatus: 's-pub',
		reasons: ['het besluit (stel het besluit op)', ' '],
	},
	{ id: '', label: 'no id', reasons: ['x'] },
]

describe('the lifecycle menu shows withheld moves', () => {
	it('lists each withheld move disabled, with its reasons, after the offered moves', () => {
		const entries = buildActsMenu({
			transitions: [
				{ id: 't-decide', label: 'Naar Besluit', guardsPassed: true },
			],
			withheld: WITHHELD,
		})
		expect(entries.map((entry) => entry.id).slice(0, 2)).toEqual([
			't-decide',
			't-publish',
		])
		expect(entries[1]).toMatchObject({
			kind: 'transition',
			label: 'Naar publicatie',
			disabled: true,
			withheld: true,
			reason: 'het besluit (stel het besluit op)',
			toStatus: 's-pub',
		})
		expect(entries.some((entry) => entry.label === 'no id')).toBe(false)
	})

	it('adds nothing when the answer withholds nothing', () => {
		expect(buildActsMenu({ transitions: [], withheld: undefined })).toEqual(
			buildActsMenu({ transitions: [] }),
		)
	})
})
