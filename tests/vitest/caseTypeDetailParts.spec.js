/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case type page draws each part of the type (statuses, results, roles,
 * fields) as a widget placed in its layout, and every list is scoped to the
 * case being opened.
 *
 * @spec openspec/specs/result-type-management/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const page = manifest.pages.find((p) => p.id === 'CaseTypeDetail')
const { widgets, layout } = page.config

describe('the case type page', () => {
	it('places every widget it declares in its layout, and nothing else', () => {
		const declared = widgets.map((w) => w.id).sort()
		const placed = layout.map((l) => l.widgetId).sort()
		expect(placed).toEqual(declared)
	})

	it('gives every widget a unique id', () => {
		const ids = widgets.map((w) => w.id)
		expect(new Set(ids).size).toBe(ids.length)
	})

	it('draws the statuses, results and attributes of the type in one blueprint widget', () => {
		const blueprint = widgets.find((w) => w.id === 'case-type-blueprint')
		expect(blueprint.type).toBe('custom')
		expect(blueprint.title).toBe('Statuses, results and attributes')
	})

	it('scopes the status and field lists to the case type that is open', () => {
		for (const id of ['case-type-statuses-editor', 'case-type-fields-editor']) {
			const widget = widgets.find((w) => w.id === id)
			expect(widget.type).toBe('object-list')
			expect(widget.content.filter).toEqual({ caseType: '@objectId' })
		}
	})
})
