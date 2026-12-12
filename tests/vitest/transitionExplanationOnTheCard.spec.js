/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-TRD-02 "The handler reads the guidance while choosing": the explanation
 * an administrator wrote on a transition travels from `/available-transitions`
 * onto the menu entry, trimmed, and is empty when nobody wrote one (the card
 * then falls back to the general sentence).
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

import { describe, expect, it } from 'vitest'
import { buildActsMenu } from '../../src/utils/caseActsMenu.js'

describe('a transition carries its explanation onto the menu', () => {
	it('copies the administrator\'s explanation, trimmed', () => {
		const [entry] = buildActsMenu({
			transitions: [{ id: 't1', label: 'Start', guardsPassed: true, explanation: '  Check the drawings first. ' }],
		})
		expect(entry.explanation).toBe('Check the drawings first.')
	})

	it('is empty when the transition declares none', () => {
		const [entry] = buildActsMenu({ transitions: [{ id: 't1', label: 'Start', guardsPassed: true }] })
		expect(entry.explanation).toBe('')
	})
})
