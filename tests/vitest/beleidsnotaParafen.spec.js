/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board rijkshuisstijl/DqNota Parafen: the route the note travels for
 * sign-off, one row per signer in order, with when they signed or since when
 * the step waits, the state as a toned word and the signer's remark. dossiq
 * reads the route decidiq holds (GET /api/cases/{id}/approval-route); the card
 * is generic, shown on a case whose type lists it.
 *
 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}
const caseDetail = readJson('src', 'menu-layout.simple.json').pages.find(
	(page) => page.id === 'CaseDetail',
)
const card = caseDetail.configAppend.widgets.find(
	(widget) => widget.id === 'case-approval-route',
)
const noteType = readJson(
	'lib',
	'Settings',
	'packages',
	'beleidsnota',
	'case-type.json',
).caseType[0]
const set = readJson('lib', 'Settings', 'example-sets', 'voorbeeldzaken.json')
const NOTE = '{{object:mvz-nota-wdto.id}}'

describe('DqNota Parafen', () => {
	it('is an Overview card the policy note lists between its sections and its documents', () => {
		expect(noteType.overviewCards).toEqual([
			'case-overview-sections',
			'case-approval-route',
			'case-documents-list',
		])
	})

	it('shows only on a case whose type lists it', () => {
		expect(card.visibleWhen).toEqual({
			field: '@context.caseType.overviewCards',
			op: 'contains',
			value: 'case-approval-route',
		})
	})

	it('reads the route decidiq holds for the case, one row per step', () => {
		expect(card.type).toBe('record-list')
		expect(card.content.endpointSource).toEqual({
			url: '/apps/dossiq/api/cases/@objectId/approval-route',
			responsePath: 'steps',
		})
		expect(card.content.avatar).toBe('{name}')
		expect(card.content.title).toEqual(['{name}'])
		expect(card.content.meta.parts).toEqual([
			'{role}',
			'{at|relative}',
			'{waitingSince|relative}',
		])
		expect(card.content.text).toBe('{comment}')
		expect(card.content.headerNote).toBe('{count:signed=yes} of {total} signed')
	})

	it('names every state the endpoint answers, and tones the signed and the waiting ones', () => {
		expect(Object.keys(card.content.pill.labels).sort()).toEqual([
			'active',
			'approved',
			'approvedWithRemark',
			'pending',
			'returned',
			'skipped',
			'submitted',
			'yours',
		])
		expect(card.content.pill.colorMap).toMatchObject({
			approved: 'success',
			approvedWithRemark: 'success',
			submitted: 'success',
			yours: 'primary',
			active: 'primary',
			returned: 'warning',
		})
	})
})

describe("DqNota Parafen: the Wdto note's route in the set", () => {
	const decidiq = set.objects.filter((object) => object.register === 'decidiq')

	it('is optional, so an instance without decidiq installs the set without it', () => {
		expect(decidiq.length).toBe(8)
		for (const object of decidiq) {
			expect(object.optional, object.key).toBe(true)
		}
	})

	it("holds the board's five steps: two signed, the director on turn, the DG and the minister after", () => {
		const stages = decidiq
			.filter((object) => object.schema === 'decision-stage')
			.map((object) => object.data)
		expect(
			stages.map((stage) => [stage.sequence, stage.label, stage.status]),
		).toEqual([
			[1, 'opsteller', 'decided'],
			[2, 'medeparaaf, juridisch adviseur', 'decided'],
			[3, 'directeur Beleid', 'active'],
			[4, 'De directeur-generaal', 'pending'],
			[5, 'De minister', 'pending'],
		])
		for (const stage of stages) {
			expect(stage.decision).toBe(NOTE)
			expect(stage.route).toBe('{{object:mvz-nota-wdto-route.id}}')
		}
	})

	it("records Daan's co-signature with the board's remark", () => {
		const actions = decidiq
			.filter((object) => object.schema === 'approval-action')
			.map((object) => object.data)
		expect(
			actions.map((action) => [action.step, action.actor, action.action]),
		).toEqual([
			[1, '{{cast:wouter.uid}}', 'approved'],
			[2, '{{cast:daan.uid}}', 'endorsed'],
		])
		expect(actions[1].comment).toMatch(/^Artikel 4, tweede lid/)
		for (const action of actions) {
			expect(action.subject).toBe(NOTE)
		}
	})
})
