/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Cases page declares two columns only so a case type can ask for them
 * (Decision date, Procedure). Declared as ordinary columns they showed on All
 * cases as well, so picking a case type and then All cases left that type's
 * columns standing beside the shared ones (live red, columns-follow-the-case-type
 * "All types changes it back"). They are `hidden: true`: the library leaves a
 * hidden column out of the page's own list and shows it when a scope names it.
 *
 * The checks run the library's own resolver over the real manifest and the
 * real seeded case types, so a library that stopped unhiding a named column
 * turns this red as well.
 *
 * @spec openspec/specs/case-search-and-lists/spec.md#scenario-picking-a-case-type-changes-the-header
 */

import { resolveScopeLayout } from '@conduction/nextcloud-vue/src/utils/scopeListLayout.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')

/**
 * Read a JSON file from the repository.
 *
 * @param {...string} parts Path parts under the repository root.
 * @return {object} The parsed document.
 */
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}

/**
 * The key of a column entry, in either shape the manifest accepts.
 *
 * @param {(string|object)} column A column entry.
 * @return {string} The column key.
 */
function keyOf(column) {
	return typeof column === 'string' ? column : (column && column.key) || ''
}

const manifest = readJson('src', 'manifest.json')
const vthPackage = readJson('lib', 'Settings', 'packages', 'vth', 'case-type.json')
const pageColumns = manifest.pages.find((page) => page.id === 'Cases').config.columns

/** The columns that are on the page for a case type to select. */
const SCOPE_ONLY = ['besluitdatum', 'procedureType']

describe('a case type column is not a shared column', () => {
	it.each(SCOPE_ONLY)(
		'%s is declared on the Cases page, hidden by default',
		(key) => {
			const column = pageColumns.find((c) => keyOf(c) === key)

			expect(
				column,
				`${key} must stay declared, or a case type naming it has it dropped`,
			).toBeTruthy()
			expect(
				column.hidden,
				`${key} shows on All cases unless it is hidden`,
			).toBe(true)
		},
	)

	it('All cases takes no layout from a scope, so the hidden columns stay out', () => {
		const resolved = resolveScopeLayout({ scope: null, row: null, pageColumns })

		expect(resolved.columns).toBeNull()
	})

	it('a seeded case type that names them shows them', () => {
		const naming = vthPackage.caseType.filter((caseType) => {
			const columns =
				(caseType['x-index'] && caseType['x-index'].columns) || []
			return SCOPE_ONLY.some((key) => columns.includes(key))
		})
		expect(
			naming.length,
			'no seeded case type names a scope-only column, so nothing is checked',
		).toBeGreaterThan(0)

		for (const caseType of naming) {
			const resolved = resolveScopeLayout({
				scope: { id: 'folder-1', name: caseType.title },
				row: { 'x-index': caseType['x-index'] },
				pageColumns,
			})
			for (const key of SCOPE_ONLY.filter((k) =>
				caseType['x-index'].columns.includes(k),
			)) {
				const shown = resolved.columns.find((c) => keyOf(c) === key)
				expect(shown, `${caseType.title} lost ${key}`).toBeTruthy()
				expect(
					shown.hidden,
					`${caseType.title} names ${key}, so it shows`,
				).toBeUndefined()
			}
		}
	})
})
