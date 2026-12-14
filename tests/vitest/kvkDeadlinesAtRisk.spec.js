/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The kvk set dates its cases so that "Termijnen in gevaar" (open cases with a
 * deadline within seven days) lists the six cases of board kvk/LpTeamLead.
 * A deadline is startDate plus the case type's processingDeadline, unless the
 * case type declares a deadlineRule: then its term is the anchor property's
 * date plus the offset (CaseAnchoredDeadlineListener; eenmanszaak: datumIngang
 * plus seven days, Hrw 20).
 *
 * @spec openspec/changes/archive/2026-12-01-kvk-deadlines-at-risk-as-drawn/specs/example-sets/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const PACKAGES = path.join(ROOT, 'lib/Settings/packages')
const DAYS = { D: 1, W: 7, M: 365 / 12 }

const terms = {}
const rules = {}
for (const dir of fs.readdirSync(PACKAGES)) {
	const file = path.join(PACKAGES, dir, 'case-type.json')
	if (!fs.existsSync(file)) continue
	for (const ct of [
		JSON.parse(fs.readFileSync(file, 'utf8')).caseType ?? [],
	].flat()) {
		const m = /^P(\d+)([DWM])$/.exec(ct.processingDeadline ?? '')
		if (m) terms[ct.identifier] = Math.round(Number(m[1]) * DAYS[m[2]])
		const term = ct.deadlineRule?.terms?.[0]
		if (term)
			rules[ct.identifier] = {
				anchor: term.anchor,
				days: Number(/^P(\d+)D$/.exec(term.offset)[1]),
			}
	}
}

// `{{date:-26@fri}}` (the closed cases of #7746) is the first such weekday at or
// after the offset; those cases are closed and filtered out below, so the
// plain offset is enough here.
function offset(value) {
	return Number(/\{\{date:(-?\d+)(?:@[a-z]{3})?\}\}/.exec(value)[1])
}

function deadlineOf(o) {
	const rule = rules[o.lookups.caseType.where.identifier]
	const anchor =
		rule && (o.data.properties ?? []).find((p) => p.name === rule.anchor)
	if (anchor) return offset(anchor.value) + rule.days
	return offset(o.data.startDate) + terms[o.lookups.caseType.where.identifier]
}

const FINAL = ['Ingeschreven', 'Afgehandeld']
const objects = read('lib/Settings/example-sets/kvk.json').objects
const cases = objects
	.filter((o) => /^HR-/.test(o.data?.identifier ?? ''))
	.map((o) => ({
		id: o.data.identifier,
		data: o.data,
		assignee: o.data.assignee ?? '',
		status: o.lookups[o.data.status.slice(9, -2)].where.name,
		deadline: deadlineOf(o),
	}))
	.filter((c) => !c.data.endDate && !FINAL.includes(c.status))
	.sort((a, b) => a.deadline - b.deadline || a.id.localeCompare(b.id))

describe('kvk deadlines at risk', () => {
	it('lists the six cases of board kvk/LpTeamLead, by deadline', () => {
		expect(cases.filter((c) => c.deadline <= 7).map((c) => c.id)).toEqual([
			'HR-2026-0349',
			'HR-2026-0410',
			'HR-2026-0409',
			'HR-2026-0412',
			'HR-2026-0380',
			'HR-2026-0399',
		])
	})

	it("has two of them past their deadline, one of them Iris Brouwer's paused UBO-opgave", () => {
		expect(cases.filter((c) => c.deadline < 0).map((c) => c.id)).toEqual([
			'HR-2026-0349',
			'HR-2026-0410',
		])
		expect(
			cases
				.filter((c) => c.deadline < 0 && c.assignee.includes('iris'))
				.map((c) => c.id),
		).toEqual(['HR-2026-0410'])
	})

	it('has HR-2026-0349 22 days late', () => {
		expect(cases.find((c) => c.id === 'HR-2026-0349').deadline).toBe(-22)
	})

	it('has HR-2026-0412 due today through its anchored term (datumIngang plus seven days)', () => {
		expect(cases.find((c) => c.id === 'HR-2026-0412').deadline).toBe(0)
	})

	it('gives Sanne two deadlines this week', () => {
		expect(
			cases
				.filter(
					(c) =>
						c.deadline >= 0
						&& c.deadline <= 7
						&& c.assignee.includes('sanneverhoeven'),
				)
				.map((c) => c.id),
		).toEqual(['HR-2026-0412', 'HR-2026-0380'])
	})

	it('names a company and its KVK number on every case at risk (board column Onderneming, KVK-nummer)', () => {
		const companies = Object.fromEntries(
			objects
				.filter((o) => o.schema === 'kvkCompany')
				.map((o) => [`{{object:${o.key}.id}}`, o.data]),
		)
		for (const c of cases.filter((c) => c.deadline <= 7)) {
			const company = companies[c.data.requester]
			expect(company, c.id).toBeDefined()
			expect(c.data.initiatorType, c.id).toBe('company')
			expect(c.data.initiatorDisplayName, c.id).toBe(company.tradeName)
			expect(c.data.initiatorSourceId, c.id).toBe(company.kvkNumber)
		}
	})
})
