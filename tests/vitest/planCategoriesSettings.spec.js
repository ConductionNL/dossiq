/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The supervision plan's editor on the VTH admin tab (board DqVthSettings,
 * card Toezichtplan), and the plan page's link to it: the figures and the
 * frequency words the card draws, the plan it opens on, and the header link.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */

import { describe, expect, it } from 'vitest'
import nl from '../../l10n/source/nl.json'
import fragment from '../../src/manifest.d/99-supervision-plan.json'
import {
	demandOf,
	frequencyWords,
	initialPlan,
	planFigures,
	riskFrequencyLine,
} from '../../src/views/settings/planCategoryRows.js'

const NL = nl.translations
function fill(text, vars) {
	return Object.entries(vars || {}).reduce(
		(s, [k, v]) => s.replace('{' + k + '}', v),
		text,
	)
}
const t = (app, text, vars) => fill(NL[text] ?? text, vars)
function n(app, one, other, count, vars) {
	return fill(
		(NL[count === 1 ? one : other] ?? (count === 1 ? one : other)).replace(
			'%n',
			count,
		),
		vars,
	)
}

const horeca = {
	name: 'Horeca',
	planned: 40,
	hoursPerInspection: 8,
	riskFrequency: [
		{ profile: 'medium', objects: 20, visitsPerYear: 1 },
		{ profile: 'high', objects: 10, visitsPerYear: 2 },
	],
}
const bouw = {
	name: 'Bouw',
	planned: 60,
	hoursPerInspection: 12,
	riskFrequency: [
		{ profile: 'high', objects: 15, visitsPerYear: 2 },
		{ profile: 'medium', objects: 30, visitsPerYear: 1 },
	],
}
const milieu = {
	name: 'Milieu',
	planned: 50,
	hoursPerInspection: 10,
	riskFrequency: [
		{ profile: 'high', objects: 10, visitsPerYear: 2 },
		{ profile: 'medium', objects: 20, visitsPerYear: 1 },
		{ profile: 'low', objects: 20, visitsPerYear: 0.5 },
	],
}

describe('the supervision plan card on the VTH tab', () => {
	it("shows the board's figures for the 2026 example plan: 1.600 capacity, 1.540 demand, 150 planned", () => {
		expect(planFigures({ capacityHours: 1600 }, [horeca, bouw, milieu])).toEqual(
			{ capacityHours: 1600, demandHours: 1540, planned: 150 },
		)
	})

	it('counts a category without risk rows by its planned inspections', () => {
		expect(demandOf({ planned: 12 })).toBe(12)
		expect(demandOf(milieu)).toBe(50)
	})

	it('words the frequency by risk high first, as the board draws Milieu', () => {
		expect(riskFrequencyLine({ t, n }, milieu.riskFrequency)).toBe(
			'Hoog: 10 objecten, 2 keer per jaar · Gemiddeld: 20 objecten, jaarlijks · Laag: 20 objecten, elke 2 jaar',
		)
		expect(riskFrequencyLine({ t, n }, horeca.riskFrequency)).toBe(
			'Hoog: 10 objecten, 2 keer per jaar · Gemiddeld: 20 objecten, jaarlijks',
		)
		expect(frequencyWords({ t, n }, 0)).toBe('niet bezocht')
		expect(
			riskFrequencyLine({ t, n }, [
				{ profile: 'low', objects: -3, visitsPerYear: 1 },
			]),
		).toBe(
			riskFrequencyLine({ t, n }, [
				{ profile: 'low', objects: 0, visitsPerYear: 1 },
			]),
		)
	})

	it("opens on this year's plan, else the latest one", () => {
		const plans = [{ year: 2025 }, { year: 2027 }, { year: 2026 }]
		expect(initialPlan(plans, 2026).year).toBe(2026)
		expect(initialPlan(plans, 2030).year).toBe(2027)
		expect(initialPlan([], 2026)).toBeNull()
	})

	it('is reached from the plan page header, as board DqSupervisionPlan links it', () => {
		const page = fragment.pages.find((p) => p.id === 'SupervisionPlan')
		const link = page.config.headerActions.find(
			(a) => a.id === 'supervision-plan-settings',
		)
		expect(link.href).toBe(
			'/index.php/settings/admin/dossiq?tab=vth#section-supervision-plan',
		)
		expect(NL[link.label]).toBe('Categorieën en capaciteit instellen')
	})
})
