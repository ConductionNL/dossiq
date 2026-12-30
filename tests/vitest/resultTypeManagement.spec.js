/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A result type is edited on its own admin page and its schema refuses an
 * empty name and a missing case type.
 *
 * @spec openspec/specs/result-type-management/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

// Case-type part pages live in a manifest fragment that main.js merges at boot.
const fragment = JSON.parse(
	fs.readFileSync(
		path.resolve(__dirname, '../../src/manifest.d/68-case-type-parts.json'),
		'utf8',
	),
)
const page = fragment.pages.find((p) => p.id === 'ResultTypeDetail')
const register = JSON.parse(
	fs.readFileSync(
		path.resolve(__dirname, '../../lib/Settings/dossiq_register.json'),
		'utf8',
	),
)
const schema = register.components.schemas.resultType

describe('the result type page', () => {
	it('is an admin-only detail page on the resultType schema', () => {
		expect(page.type).toBe('detail')
		expect(page.permission).toBe('admin')
		expect(page.config.schema).toBe('resultType')
		expect(page.config.titleField).toBe('name')
	})

	it('shows the name and the archival rules an admin edits', () => {
		const widget = page.config.widgets.find((w) => w.id === 'result-type-core')
		expect(widget.content.include).toEqual(
			expect.arrayContaining(['name', 'archivalAction', 'archivalPeriod']),
		)
	})

	it('returns to the case types list', () => {
		expect(page.config.breadcrumb.route).toBe('CaseTypes')
	})
})

describe('the resultType schema', () => {
	it('requires a name and the case type it belongs to', () => {
		expect(schema.required).toEqual(expect.arrayContaining(['name', 'caseType']))
	})

	it('carries the archival action and period as properties', () => {
		expect(Object.keys(schema.properties)).toEqual(
			expect.arrayContaining(['archivalAction', 'archivalPeriod']),
		)
	})
})
