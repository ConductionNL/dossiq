/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A closed case shows its result prominently (case-dashboard-view CDV-11a):
 * a header chip on the case's `result` reference, labelled by the result
 * record's name, only while the case is at a final status.
 *
 * @spec openspec/specs/case-dashboard-view/spec.md#scenario-cdv-11a-final-status-read-only
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const manifest = read('src/manifest.json')
const detail = manifest.pages.find((entry) => entry.id === 'CaseDetail').config
const register = read('lib/Settings/dossiq_register.json')
const schemas = register.components.schemas

describe('the case result chip', () => {
	const chip = detail.headerFields.find((field) => field && field.key === 'result')

	it('is a badge on the result reference, labelled by the result name', () => {
		expect(chip).toMatchObject({ format: 'badge', labelField: 'name' })
		expect(schemas.case.properties.result.$ref).toBe('result')
		expect(schemas.result.properties.name).toBeTruthy()
	})

	it('shows only on a case at a final status', () => {
		expect(chip.visibleWhen).toEqual({
			field: 'isFinalStatus',
			op: 'eq',
			value: true,
		})
	})

	it('is not dropped by the simple profile', () => {
		const simple = read('src/menu-layout.simple.json')
		const text = JSON.stringify(simple)
		expect(text).not.toMatch(/"headerFields":\{[^}]*"result":null/)
	})
})
