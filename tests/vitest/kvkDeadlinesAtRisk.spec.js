/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The kvk set dates its cases so that "Termijnen in gevaar" (open cases with a
 * deadline within seven days) lists the six cases of board kvk/LpTeamLead.
 * A deadline is startDate plus the case type's processingDeadline.
 *
 * @spec openspec/changes/kvk-deadlines-at-risk-as-drawn/specs/example-sets/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const PACKAGES = path.join(ROOT, 'lib/Settings/packages')
const DAYS = { D: 1, W: 7, M: 365 / 12 }

const terms = {}
for (const dir of fs.readdirSync(PACKAGES)) {
	const file = path.join(PACKAGES, dir, 'case-type.json')
	if (!fs.existsSync(file)) continue
	for (const ct of [JSON.parse(fs.readFileSync(file, 'utf8')).caseType ?? []].flat()) {
		const m = /^P(\d+)([DWM])$/.exec(ct.processingDeadline ?? '')
		if (m) terms[ct.identifier] = Math.round(Number(m[1]) * DAYS[m[2]])
	}
}

const FINAL = ['Ingeschreven', 'Afgehandeld']
const cases = read('lib/Settings/example-sets/kvk.json').objects
	.filter((o) => /^HR-/.test(o.data?.identifier ?? ''))
	.map((o) => ({
		id: o.data.identifier,
		assignee: o.data.assignee ?? '',
		status: o.lookups[o.data.status.slice(9, -2)].where.name,
		deadline: Number(/\{\{date:(-?\d+)\}\}/.exec(o.data.startDate)[1]) + terms[o.lookups.caseType.where.identifier],
	}))
	.filter((c) => !FINAL.includes(c.status))
	.sort((a, b) => a.deadline - b.deadline || a.id.localeCompare(b.id))

describe('kvk deadlines at risk', () => {
	it('lists the six cases of board kvk/LpTeamLead, in its order', () => {
		expect(cases.filter((c) => c.deadline <= 7).map((c) => c.id))
			.toEqual(['HR-2026-0349', 'HR-2026-0409', 'HR-2026-0412', 'HR-2026-0380', 'HR-2026-0399', 'HR-2026-0410'])
	})

	it('has HR-2026-0349 22 days late', () => {
		expect(cases.find((c) => c.id === 'HR-2026-0349').deadline).toBe(-22)
	})

	it('gives Sanne two deadlines this week', () => {
		expect(cases.filter((c) => c.deadline >= 0 && c.deadline <= 7 && c.assignee.includes('sanneverhoeven')).map((c) => c.id))
			.toEqual(['HR-2026-0412', 'HR-2026-0380'])
	})
})
