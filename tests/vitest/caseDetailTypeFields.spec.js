/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case details card shows the fields the case type adds
 * (case-page-type-fields, REQ-CTP-FIELDS-01).
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(new URL('../../src/manifest.json', import.meta.url), 'utf8'),
)
const page = manifest.pages.find((p) => p.id === 'CaseDetail')
const sections = page.config.widgets.find((w) => w.id === 'case-data-panel').content
	.sections
const core = sections.find((s) => s.widget.id === 'case-core').widget

describe('CaseDetail case details card', () => {
	it("reads the case type fields through the widget's extends-form read path", () => {
		expect(core.type).toBe('data')
		expect(core.content.showExtendsFormFields).toBe(true)
	})

	it('names the standard rows, which the added rows follow', () => {
		expect(core.content.include).toContain('title')
		expect(core.content.include).not.toContain('properties')
	})

	it('reads them in the simple profile\'s Case details card too', () => {
		const simple = JSON.parse(readFileSync(new URL('../../src/menu-layout.simple.json', import.meta.url), 'utf8'))
		const details = simple.pages
			.find((p) => p.id === 'CaseDetail')
			.configAppend.widgets.find((w) => w.id === 'case-details')
		expect(details.type).toBe('data')
		expect(details.content.showExtendsFormFields).toBe(true)
	})

	it('keeps the case type declaration the create form reads on the case schema', () => {
		const register = JSON.parse(
			readFileSync(
				new URL('../../lib/Settings/dossiq_register.json', import.meta.url),
				'utf8',
			),
		)
		const text = JSON.stringify(register)
		expect(text).toContain('"x-openregister-extends-form"')
	})
})
