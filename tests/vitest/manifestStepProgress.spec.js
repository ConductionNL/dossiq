/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Step progress as configuration: the Cases column, the case header chip and
 * the stage strip's missed state, all reading one blueprint and all turned on
 * per case type by `stepProgress`.
 *
 * @spec openspec/changes/archive/2026-11-30-step-progress/specs/step-progress/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const manifest = read('src/manifest.json')

/**
 * One manifest page by id.
 *
 * @param {string} id The page id.
 * @return {object} The page.
 */
function page(id) {
	return manifest.pages.find((entry) => entry.id === id)
}

const BLUEPRINT =
	'/apps/dossiq/api/case-types/@object.caseType/blueprint?case=@objectId'

describe('step progress in the manifest', () => {
	it('offers a hidden, unsortable steps column on the Cases list, read per case', () => {
		const column = page('Cases').config.columns.find(
			(col) => col && col.key === 'step',
		)
		expect(column).toMatchObject({
			widget: 'steps',
			hidden: true,
			sortable: false,
		})
		expect(column.widgetProps.stepsSource).toMatchObject({
			url: BLUEPRINT,
			path: 'statusTypes',
			dateField: 'reachedAt',
			offPathField: 'offPath',
		})
		expect(column.widgetProps.missedWhenSkipped).toBe('caseType.stepProgress')
	})

	it('shows the steps chip in the case header only for a case type with stepProgress', () => {
		const detail = page('CaseDetail').config
		const chip = detail.headerFields.find((field) => field.format === 'steps')
		expect(chip.visibleWhen).toEqual({
			field: '@context.caseType.stepProgress',
			op: 'eq',
			value: true,
		})
		expect(chip.widgetProps.stepsSource.url).toBe(BLUEPRINT)
		expect(detail.visibilityContext.caseType).toBeTruthy()
	})

	it('marks a skipped status missed in the stage strip where the case type says so', () => {
		const stages = page('CaseDetail').config.widgets.find(
			(widget) => widget.id === 'case-stages',
		)
		expect(stages.content.missedWhenSkipped).toBe('caseType.stepProgress')
		expect(stages.content.stagesEndpoint.url).toBe(BLUEPRINT)
	})
})

describe('step progress per case type', () => {
	it('declares stepProgress on the case type schema', () => {
		const fragment = read(
			'lib/Settings/register.d/99-case-type-step-progress.json',
		)
		expect(
			fragment.components.schemas.caseType.properties.stepProgress.type,
		).toBe('boolean')
	})

	it('turns it on for every case type of the handelsregister packages', () => {
		for (const pkg of [
			'handelsregister-inschrijving',
			'handelsregister-mutaties',
		]) {
			const types = read(
				`lib/Settings/packages/${pkg}/case-type.json`,
			).caseType
			expect(types.length).toBeGreaterThan(0)
			expect(types.every((type) => type.stepProgress === true)).toBe(true)
		}
	})
})
