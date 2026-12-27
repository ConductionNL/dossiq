/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The seeded complaint case type carries the look of its own list in
 * `x-index`: the heading Complaints and the add button Register a complaint,
 * and the case type schema accepts those keys.
 *
 * @spec openspec/specs/case-type-list-layout/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const register = read('lib/Settings/dossiq_register.json')
const presentation = read('lib/Settings/register.d/96-case-type-list-presentation.json')
const nl = read('l10n/source/nl.json').translations

const find = (node, identifier) => {
	if (Array.isArray(node)) {
		for (const entry of node) {
			const hit = find(entry, identifier)
			if (hit) return hit
		}
	} else if (node && typeof node === 'object') {
		if (node.identifier === identifier && node['x-index']) return node
		for (const value of Object.values(node)) {
			const hit = find(value, identifier)
			if (hit) return hit
		}
	}
	return null
}
const complaints = find(register, 'klacht-behandeling')['x-index']

describe('the complaint case type list', () => {
	it('heads the list Complaints and labels the add button Register a complaint', () => {
		expect(complaints.title).toBe('Complaints')
		expect(complaints.addLabel).toBe('Register a complaint')
	})

	it('reads in Dutch too', () => {
		expect(nl[complaints.title]).toBe('Klachten')
		expect(nl[complaints.addLabel]).toBe('Klacht registreren')
	})

	it('only uses keys the case type schema declares for x-index', () => {
		const declared = Object.keys(
			presentation.components.schemas.caseType.properties['x-index'].properties,
		)
		for (const key of ['title', 'addLabel', 'headerMeta', 'footerNote', 'breadcrumb']) {
			expect(declared, key).toContain(key)
		}
	})
})
