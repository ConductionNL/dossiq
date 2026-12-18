/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The New case dialog places its fields as the board DqNieuweZaak draws them:
 * Case type has the first row to itself, Title and Requester share the second
 * (dossiq#5331). CnFormDialog fills a two-column grid left to right, so the case
 * type asks for the full width.
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-006-the-dialog-reads-as-a-form-not-a-schema
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { buildProfiledManifest } from '../../src/utils/structureProfile.js'

const ROOT = path.resolve(__dirname, '../..')

/**
 * Read a JSON file under the repository root.
 *
 * @param {...string} parts The path parts.
 * @return {object} The parsed file.
 */
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}

const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))

/**
 * Every `new-case` open-form action on the built pages of one structure.
 *
 * @param {string} file The layout file.
 * @return {object[]} The actions.
 */
function newCaseForms(file) {
	const built = buildProfiledManifest(
		buildManifest,
		readJson('src', 'manifest.json'),
		fragments,
		readJson('src', file),
	)
	return built.pages
		.flatMap((page) => (page.config && page.config.headerActions) || [])
		.filter((action) => action.id === 'new-case' && action.type === 'open-form')
}

/**
 * The fields in the order the dialog shows them: overrides with an `order` first, then the rest as included.
 *
 * @param {object} form The open-form action.
 * @return {string[]} The field keys.
 */
function shownOrder(form) {
	const overrides = form.fieldOverrides || {}
	const orderOf = (key) =>
		overrides[key] && Number.isFinite(overrides[key].order)
			? overrides[key].order
			: Infinity
	return [...form.includeFields].sort((a, b) => orderOf(a) - orderOf(b))
}

describe.each(['menu-layout.simple.json', 'menu-layout.json'])(
	'the New case dialog rows in %s',
	(file) => {
		const forms = newCaseForms(file)

		it('has a two-column New case form', () => {
			expect(forms.length).toBeGreaterThan(0)
			forms.forEach((form) => expect(form.columns).toBe(2))
		})

		it('gives Case type the first row to itself', () => {
			forms.forEach((form) => {
				expect(shownOrder(form)[0]).toBe('caseType')
				expect(form.fieldOverrides.caseType.width).toBe('full')
			})
		})

		it('puts Title on the left and Requester on the right of the second row', () => {
			forms.forEach((form) => {
				const order = shownOrder(form)
				expect(order.slice(1, 3)).toEqual(['title', 'requester'])
				expect(form.fieldOverrides.title?.width).not.toBe('full')
				expect(form.fieldOverrides.requester?.width).not.toBe('full')
			})
		})
	},
)
