/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqComplaints draws a complaint's side column as Termijn and Wie
 * (Klager, Behandelaar, Klachtencoördinator). The complaint case type lists
 * those two cards, and the Who card shows on any case whose type lists it,
 * not only on social-domain cases.
 *
 * @spec openspec/changes/complaints-are-a-case-type/tasks.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const readJson = (...parts) => JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
const caseDetail = readJson('src', 'menu-layout.simple.json').pages.find((page) => page.id === 'CaseDetail').config
const sideIds = caseDetail.sideColumn.map((entry) => (typeof entry === 'string' ? entry : entry.id))
const complaintType = readJson('lib', 'Settings', 'dossiq_register.json').components.objects
	.find((row) => row['@self']?.schema === 'caseType' && row.identifier === 'klacht-behandeling')

describe('DqComplaints side column', () => {
	it('lists Termijn and Wie for a complaint, both cards of the side column', () => {
		expect(complaintType.sideCards).toEqual(['case-tile-deadline', 'side-social-people'])
		complaintType.sideCards.forEach((id) => expect(sideIds).toContain(id))
	})

	it('shows Who on any case whose type lists it', () => {
		const who = caseDetail.sideColumn.find((entry) => typeof entry === 'object' && entry.id === 'side-social-people')
		expect(who.visibleWhen.any).toContainEqual({ field: '@context.caseType.sideCards', op: 'contains', value: 'side-social-people' })
	})
})
