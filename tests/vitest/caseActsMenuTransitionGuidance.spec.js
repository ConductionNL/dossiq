/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A move carries the guidance an administrator wrote for it into the lifecycle
 * menu, so the handler reads it while choosing (status-transition-engine,
 * "The handler reads the guidance while choosing").
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

import { describe, expect, it } from 'vitest'
import { buildActsMenu } from '../../src/utils/caseActsMenu.js'

function move(extra = {}) {
	return buildActsMenu({
		transitions: [
			{ id: 't1', label: 'Start behandeling', guardsPassed: true, ...extra },
		],
		state: {},
		acts: { acts: [] },
	}).find((entry) => entry.id === 't1')
}

describe('a move carries its guidance', () => {
	it("copies the engine's explanation onto the menu entry", () => {
		expect(
			move({ explanation: '  Check the drawings before you send this out. ' })
				.explanation,
		).toBe('Check the drawings before you send this out.')
	})

	it('carries an empty explanation for a move that has none, so the dialog says the general line', () => {
		expect(move().explanation).toBe('')
		expect(move({ explanation: null }).explanation).toBe('')
	})
})
