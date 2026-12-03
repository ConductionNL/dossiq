/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case's status badge in its status's colour (REQ-CT-19): a header chip
 * that resolves the status to its statusType and paints the authored hue.
 *
 * @spec openspec/specs/case-types/spec.md#requirement-you-give-each-status-a-colour-and-a-list-visibility-req-ct-19
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const detail = manifest.pages.find((entry) => entry.id === 'CaseDetail').config

describe('the case status badge', () => {
	it('is a badge chip on status, labelled by name and coloured by the status type colour', () => {
		const chip = detail.headerFields.find(
			(field) => field && field.key === 'status',
		)
		expect(chip).toMatchObject({
			format: 'badge',
			labelField: 'name',
			colorField: 'colour',
		})
	})

	it('gives way to the step chip on a case type with stepProgress', () => {
		const chip = detail.headerFields.find(
			(field) => field && field.key === 'status',
		)
		expect(chip.visibleWhen).toEqual({
			field: '@context.caseType.stepProgress',
			op: 'neq',
			value: true,
		})
		expect(detail.visibilityContext.caseType).toBeTruthy()
	})
})
