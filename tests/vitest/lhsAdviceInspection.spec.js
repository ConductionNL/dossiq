/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The LHS advice page reads its inspection without the retiring schemas.
 *
 * inspection-checklists-onto-task step 5 retires the inspection run and report
 * schemas. A side card that resolves a field against one of them would show a
 * blank row once they are gone, and nothing in the build would say so. The
 * violation card reads the inspection through
 * GET /api/lhs/recommendations/{id}/violation, which knows the task model.
 *
 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const page = manifest.pages.find((p) => p.id === 'LhsRecommendationDetail')

const RETIRING = [
	'inspectionChecklistForm',
	'inspectionReport',
	'inspectionChecklistRun',
	'inspectionChecklist',
	'inspectionResult',
	'checklistItem',
	'checklistResult',
]

/**
 * Every `resolve.schema` named anywhere under a node.
 *
 * @param {*} node The manifest node to walk
 * @param {string[]} out Collected schema slugs
 * @return {string[]}
 */
function resolvedSchemas(node, out = []) {
	if (Array.isArray(node)) {
		node.forEach((n) => resolvedSchemas(n, out))
	} else if (node && typeof node === 'object') {
		if (node.resolve && typeof node.resolve.schema === 'string') {
			out.push(node.resolve.schema)
		}
		Object.values(node).forEach((v) => resolvedSchemas(v, out))
	}
	return out
}

describe('LhsRecommendationDetail and the retiring inspection schemas', () => {
	it('exists', () => {
		expect(page).toBeTruthy()
	})

	it('resolves no field against a retiring inspection schema', () => {
		const named = resolvedSchemas(page).filter((s) => RETIRING.includes(s))
		expect(named).toEqual([])
	})

	it('still shows the inspection in the violation card', () => {
		const card = page.config.widgets.find((w) => w.id === 'lhs-violation')
		expect(card.content.source.url).toBe(
			'/apps/dossiq/api/lhs/recommendations/@objectId/violation',
		)
		const paths = card.content.fields.flatMap((f) =>
			[f.path, ...(f.parts || [])].filter(Boolean),
		)
		expect(paths).toEqual(expect.arrayContaining(['location', 'inspector']))
		expect(paths.some((p) => p && p.path === 'inspectionDate')).toBe(true)
	})
})
