/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The adaptive case plan on the case page: that it is a library plan widget
 * placed in the layout, that it says what a case type without a plan reads,
 * and that dossiq carries no plan engine of its own.
 *
 * The request gating (no call for a BPMN case, an error with retry when the
 * read fails) lives in the library's plan widget and in OpenRegister's
 * /api/cases, so it is not asserted here.
 *
 * @spec openspec/specs/case-plan-read/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')

const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const registrySource = fs.readFileSync(path.join(ROOT, 'src', 'registry.js'), 'utf8')

const caseDetail = manifest.pages.find((page) => page.id === 'CaseDetail')
const PLAN = 'cmmn-case-plan'

describe('the adaptive case plan on the case page', () => {
	it('is a library plan widget that says what a case type without a plan reads', () => {
		const widget = caseDetail.config.widgets.find((entry) => entry.id === PLAN)

		expect(widget, 'the plan widget is declared').toBeTruthy()
		expect(widget.type).toBe('plan')
		expect(widget.content.emptyText).toBe('This case type has no adaptive plan')
	})

	it('is placed in the layout, so the panel is not dark', () => {
		const placed = caseDetail.config.layout.filter((entry) => entry.widgetId === PLAN)

		expect(placed).toHaveLength(1)
		expect(placed[0].gridWidth).toBeGreaterThan(0)
		expect(placed[0].gridHeight).toBeGreaterThan(0)
	})

	it('has no plan engine or plan component of its own in the registry', () => {
		expect(registrySource).not.toContain('CasePlanPanel')
		expect(registrySource).not.toContain("'case-plan': {")
	})
})
