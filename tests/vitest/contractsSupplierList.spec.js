/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqContracts draws a Leveranciers section under the contracts table.
 * Its first part, the supplier list, names each supplier with its
 * qualification level (verlopen once the qualification lapsed) and its
 * status, and offers a way to add a supplier.
 *
 * @spec openspec/changes/tenders-run-on-the-tender-case-type/tasks.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const readJson = (...parts) => JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
const contracts = readJson('src', 'manifest.d', '70-privacy-and-procurement.json').pages.find((page) => page.id === 'Contracts').config
const supplier = readJson('lib', 'Settings', 'register.d', '99-supplier-qualification-standing.json').components.schemas.supplier
const nl = readJson('l10n', 'nl.json').translations

describe('DqContracts supplier list', () => {
	it('lists the suppliers after the contracts, with their standing and status, and a way to add one', () => {
		const [list] = contracts.afterList
		expect(list).toMatchObject({ id: 'contracts-supplier-list', type: 'record-list' })
		expect(nl[list.title]).toBe('Leverancierslijst')
		expect(list.content).toMatchObject({ register: 'dossiq', schema: 'supplier', title: '{legalName}' })
		expect(nl[list.content.meta]).toBe('Kwalificatieniveau: {qualificationStanding}')
		const levels = list.content.valueLabels.qualificationStanding
		expect([nl[levels.qualified], nl[levels.provisional], nl[levels.expired]]).toEqual(['volledig', 'basis', 'verlopen'])
		expect(nl[list.content.pill.labels.active]).toBe('Actief')
		expect(nl[list.content.pill.labels.suspended]).toBe('Geschorst')
		expect(list.content.footerAction).toMatchObject({ type: 'navigate', target: '/procurement/suppliers' })
		expect(list.content.pill.colorMap).toMatchObject({ active: 'success', suspended: 'error' })
		expect(nl[list.content.footerAction.label]).toBe('Leverancier toevoegen')
	})

	it('has the register work out the standing: the level, or expired once the qualification lapsed', () => {
		expect(supplier.version).toBe('1.3.0')
		const standing = supplier.configuration['x-openregister-calculations'].qualificationStanding
		expect(standing.materialise).toBe(true)
		expect(standing.expression.if[1]).toBe('expired')
		expect(standing.expression.if[2]).toEqual({ prop: 'qualificationLevel' })
		expect(supplier.properties.qualificationLevel.enum).toEqual(['unqualified', 'provisional', 'qualified', 'preferred', 'excluded'])
		expect(supplier.properties.qualificationStanding.enum).toContain('expired')
		expect(supplier.properties.status.enum).toContain('suspended')
	})

	it('gives three Zuiddrecht suppliers the board\'s standings: full, basic, and lapsed and barred', () => {
		const objects = readJson('lib', 'Settings', 'example-sets', 'zuiddrecht.json').objects
		const data = (key) => objects.find((o) => o.key === key).data
		expect(data('leverancier-conduction')).toMatchObject({ qualificationLevel: 'qualified', qualificationValidUntil: '{{date:300}}' })
		expect(data('leverancier-dijkveld-beveiliging')).toMatchObject({ qualificationLevel: 'provisional' })
		expect(data('leverancier-grachtzicht-juridisch')).toMatchObject({ status: 'suspended', qualificationValidUntil: '{{date:-40}}' })
	})
})
