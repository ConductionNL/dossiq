/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqCaseTypes: every column has the board's width, the name 423px (the
 * board's 439 less the 16px the live table is narrower) so a case type's name
 * and line are not cut off and the table stays inside its card, and the footer
 * says the page size.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import { describe, expect, it } from 'vitest'
import layout from '../../src/menu-layout.simple.json'

const config = layout.pages.find((p) => p.id === 'CaseTypes').config

describe('the case type list', () => {
	it('gives every column the width the board draws, the name 423px', () => {
		// Without a width the fixed table gave the name 18% and cut names and
		// sublines (#7426, vth-cases-run-end-to-end 4.3): DqCaseTypes draws it
		// 439px. Live the table is 1102px against the board's 1119, so at 439
		// it ran 15px past its card; the name gives up those 16px.
		const width = Object.fromEntries(config.columns.map((c) => [c.key, c.width]))
		expect(width).toEqual({ title: '423px', category: '149px', processingDeadline: '158px', version: '115px', isDraft: '130px' })
	})

	it('names the page size in the footer', () => {
		expect(config.footerNote).toBe('20 per page')
	})
})
