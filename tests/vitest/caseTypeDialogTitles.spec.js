/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DOSSIQ-FIXES batch 10, library half: the status and field dialogs are titled
 * "Add status" / "Edit field" (#6407, #6395), and a choice list option's code
 * can be typed on the Choice list card (#6394). Both keys take effect with the
 * nextcloud-vue release carrying `content.formTitle` and `code.editable`.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
function find(node, id) {
	if (!node || typeof node !== 'object') return null
	if (node.id === id) return node
	for (const value of Object.values(node)) {
		const hit = find(value, id)
		if (hit) return hit
	}
	return null
}

describe('case type dialog titles and option codes', () => {
	it('titles the status and field dialogs in words', () => {
		const manifest = read('src/manifest.json')
		expect(
			find(manifest, 'case-type-statuses-editor').content.formTitle,
		).toEqual({ create: 'Add status', edit: 'Edit status' })
		expect(find(manifest, 'case-type-fields-editor').content.formTitle).toEqual({
			create: 'Add field',
			edit: 'Edit field',
		})
	})

	it('lets the Choice list card edit each option code', () => {
		const card = find(
			read('src/menu-layout.simple.json'),
			'side-case-type-choice-list',
		)
		expect(card.content.code).toEqual({ field: 'enumCodes', editable: true })
	})
})
