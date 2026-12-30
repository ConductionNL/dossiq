/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The enforcement advice page (LhsRecommendationDetail) names the intervention
 * in its header pill and names the advice's case in its side column.
 *
 * @spec openspec/specs/enforcement-advice/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const manifest = read('src/manifest.json')
const page = manifest.pages.find((entry) => entry.id === 'LhsRecommendationDetail')
const config = page.config

describe('the enforcement advice page header', () => {
	it('is the detail page of an lhsRecommendation', () => {
		expect(page.type).toBe('detail')
		expect(config.schema).toBe('lhsRecommendation')
	})

	it('reads "Order subject to a penalty" in the pill for a penalty order', () => {
		expect(config.typePill.labels.last_under_penaltypayment).toBe(
			'Order subject to a penalty',
		)
	})

	it('has a pill label for every intervention the page offers a next step for', () => {
		const stages = Object.keys(config.nextStep.stages)
		for (const stage of stages) {
			expect(config.typePill.labels, stage).toHaveProperty(stage)
		}
	})

	it('names the advice\'s case in the side column and links it to the case', () => {
		const side = config.sideColumn.find((card) => card.id === 'side-case')
		const field = side.content.fields.find((entry) => entry.label === 'Case')
		expect(field.path).toBe('case')
		expect(field.resolve).toMatchObject({ schema: 'case', labelField: 'title' })
		expect(field.route.name).toBe('CaseDetail')
	})

	it('has Enforcement as breadcrumb and the calculation date in the meta line', () => {
		expect(config.breadcrumb.label).toBe('Enforcement')
		expect(config.headerMeta).toContain('{@self.created|date}')
	})
})
