/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Handelsregister case pages as drawn: counter registrations count five
 * steps and guard on the ID check, the annual accounts walk the board's five
 * steps with no decision step, and the demo cases carry what their next move needs.
 *
 * @spec openspec/specs/case-type-packages/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const pkg = (id) => read(`lib/Settings/packages/${id}/case-type.json`)
function caseType(id, identifier) {
	const all = pkg(id)
	const row = all.caseType.find((ct) => ct.identifier === identifier)
	return { row, statuses: all.statusTypes.filter((s) => s.caseType === row.id) }
}
function flow(id, identifier) {
	const row = read(`lib/Settings/packages/${id}/flows/${identifier}.json`)
	return { steps: JSON.parse(row.steps), transitions: JSON.parse(row.transitions) }
}
function mainPath(statuses) {
	return statuses
		.filter((s) => !s.offPath)
		.sort((a, b) => a.order - b.order)
		.map((s) => s.name)
}
const seed = read('lib/Settings/example-sets/kvk.json')
const seeded = (key) => seed.objects.find((o) => o.key === key)

describe('counter registration', () => {
	const { statuses } = caseType(
		'handelsregister-inschrijving',
		'kvk-inschrijving-eenmanszaak',
	)

	it('counts five main steps, with the waits on the applicant as side statuses', () => {
		expect(mainPath(statuses)).toEqual([
			'Ontvangen',
			'Identiteit vastgesteld',
			'In behandeling',
			'Beoordeling',
			'Ingeschreven',
		])
	})

	it("draws Weigeren (Hrb 5) as the board's error outline on every registration (kvk/DqCaseSoleProprietorship)", () => {
		const registrations = pkg('handelsregister-inschrijving').caseType.filter(
			(ct) => Array.isArray(ct.transitionActions),
		)
		expect(registrations.length).toBe(5)
		for (const ct of registrations) {
			const byId = Object.fromEntries(
				ct.transitionActions.map((action) => [action.id, action]),
			)
			expect(byId.refuse.variant).toBe('error-outline')
			// The other two moves keep the page's own styling: confirm is the primary action, ask-supplement secondary.
			expect(byId['ask-supplement'].variant).toBeUndefined()
			expect(byId['confirm-registration'].variant).toBeUndefined()
		}
		const declared = read(
			'lib/Settings/register.d/92-case-type-transition-actions.json',
		).components.schemas.caseType
		expect(
			declared.properties.transitionActions.items.properties.variant.enum,
		).toContain('error-outline')
	})

	it('confirms on the ID check date, not on a kept copy of the ID', () => {
		const ids = Object.fromEntries(statuses.map((s) => [s.id, s.name]))
		const confirm = flow(
			'handelsregister-inschrijving',
			'kvk-inschrijving-eenmanszaak',
		).transitions.find(
			(t) =>
				ids[t.fromStatus] === 'Beoordeling'
				&& ids[t.toStatus] === 'Ingeschreven',
		)
		expect(confirm.guards).toContainEqual({
			type: 'requiredField',
			field: 'datumIdentiteitscontrole',
		})
		expect(
			confirm.guards.some((g) => g.documentType === 'Identiteitsbewijs'),
		).toBe(false)
	})

	it('seeds HR-2026-0412 with every field its confirmation asks for', () => {
		const names = seeded('kvk-goudenkorst-inschrijving').data.properties.map(
			(p) => p.name,
		)
		expect(names).toEqual(
			expect.arrayContaining([
				'kvkNummer',
				'datumInschrijving',
				'datumIdentiteitscontrole',
			]),
		)
	})
})

describe('annual accounts', () => {
	const { row, statuses } = caseType(
		'handelsregister-mutaties',
		'kvk-deponering-jaarrekening',
	)

	it('walks the five steps of the board', () => {
		expect(mainPath(statuses)).toEqual([
			'Wacht op deponering',
			'Ontvangen',
			'Te laat gesignaleerd',
			'Te laat',
			'Afgehandeld',
		])
		expect(
			flow(
				'handelsregister-mutaties',
				'kvk-deponering-jaarrekening',
			).steps.map((s) => s.title),
		).toEqual([
			'Termijn bewaken',
			'Deponering',
			'Te laat gesignaleerd',
			'Signaal aan het OM',
			'Afgesloten',
		])
	})

	it('names no decision step in its next-step texts', () => {
		const stages = row.nextStep.stages
		expect(stages['in-progress'].title).toBe(
			'Wat nu? Signaal aan het OM verzenden',
		)
		for (const stage of Object.values(stages)) {
			expect(stage.after).not.toMatch(/stap 3|naar .*besluit/i)
		}
	})

	it('seeds HR-2026-0349 through the late signal, with lookups the package answers', () => {
		const late = seeded('kvk-kwakkel-jaarrekening')
		const names = new Set(statuses.map((s) => s.name))
		for (const lookup of Object.values(late.lookups).filter(
			(l) => l.schema === 'statusType',
		)) {
			expect(names.has(lookup.where.name), lookup.where.name).toBe(true)
		}
		expect(late.data.statusHistory.map((h) => h.status)).toEqual([
			'{{lookup:status-wacht-op-deponering}}',
			'{{lookup:status-te-laat-gesignaleerd}}',
			'{{lookup:status-te-laat}}',
		])
	})
})

describe('demo case titles', () => {
	it('names the board cases as their headers do, without the case type', () => {
		expect(seeded('kvk-goudenkorst-inschrijving').data.title).toBe(
			'{{cast:goudenkorst.name}}',
		)
		expect(seeded('kvk-kwakkel-jaarrekening').data.title).toBe(
			'{{cast:kwakkel.name}}, boekjaar 2025',
		)
	})
})
