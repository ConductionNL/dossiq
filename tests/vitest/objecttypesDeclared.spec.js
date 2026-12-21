/**
 * dossiq publishes its objecttypes through integriq's Objecten API by declaring
 * them in lib/Settings/objecttypes.json, which integriq reads from every
 * enabled app. Each entry names its register and schema, both of which dossiq
 * ships, under a fixed uuid counterparties register.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#27
 */

import { readdirSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = resolve(__dirname, '../..')
const read = (path) => JSON.parse(readFileSync(resolve(root, path), 'utf8'))
const declaration = read('lib/Settings/objecttypes.json')
const base = read('lib/Settings/dossiq_register.json')
const shippedSchemas = new Set(Object.keys(base.components.schemas))
for (const file of readdirSync(resolve(root, 'lib/Settings/register.d')).filter(
	(name) => name.endsWith('.json'),
)) {
	Object.keys(
		read(`lib/Settings/register.d/${file}`).components?.schemas || {},
	).forEach((slug) => shippedSchemas.add(slug))
}

describe('the objecttypes dossiq declares for integriq', () => {
	it('is a list under objecttypes, each with uuid, name, register, schema and versions', () => {
		expect(Array.isArray(declaration.objecttypes)).toBe(true)
		expect(declaration.objecttypes.length).toBeGreaterThan(0)
		for (const entry of declaration.objecttypes) {
			expect(entry.uuid).toMatch(
				/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/,
			)
			expect(entry.name.trim()).not.toBe('')
			expect(Array.isArray(entry.versions)).toBe(true)
		}
		const uuids = declaration.objecttypes.map((entry) => entry.uuid)
		expect(new Set(uuids).size).toBe(uuids.length)
	})

	it('names only a register and schemas dossiq ships', () => {
		const registers = Object.values(base.components.registers).map(
			(register) => register.slug,
		)
		for (const entry of declaration.objecttypes) {
			expect(registers).toContain(entry.register)
			expect(shippedSchemas.has(entry.schema), entry.schema).toBe(true)
		}
	})

	it('publishes the permit under its fixed uuid, and not the case-to-object link', () => {
		const permit = declaration.objecttypes.find(
			(entry) => entry.schema === 'permit',
		)
		expect(permit.uuid).toBe('4a574bbd-521d-5c9c-92db-d19b52f3cfff')
		expect(declaration.objecttypes.map((entry) => entry.schema)).not.toContain(
			'caseObject',
		)
	})

	it('declares a classification from the Objecttypen API list and a plural name for every entry', () => {
		// integriq serves an entry that names no classification as `open` and
		// refuses one outside this list (objecten-api-facade REQ-OAF-006).
		const classifications = [
			'open',
			'intern',
			'confidential',
			'strictly_confidential',
		]
		for (const entry of declaration.objecttypes) {
			expect(classifications, entry.schema).toContain(entry.dataClassification)
			expect(entry.namePlural.trim(), entry.schema).not.toBe('')
		}
	})

	it('does not publish the permit as open data: it carries a plate, an address and its holder', () => {
		const permit = declaration.objecttypes.find(
			(entry) => entry.schema === 'permit',
		)
		expect(permit.dataClassification).toBe('confidential')
		expect(permit.namePlural).toBe('Vergunningen')
	})
})
