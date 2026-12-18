// SPDX-FileCopyrightText: 2026 Conduction B.V.
// SPDX-License-Identifier: EUPL-1.2

/**
 * The policy note's header buttons (board rijkshuisstijl/DqNota): Terug naar
 * opsteller, Paraaf met opmerking and Paraaf zetten are the case page's
 * generic sign-off route acts. They show only to the signer on turn and
 * record that signer's act in decidiq; the note keeps its status.
 *
 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-notes-header-offers-the-paraaf-buttons-in-the-readers-language
 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-signer-on-turn-acts-from-the-notes-header
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '..', '..')
function read(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}
const caseType = read('lib', 'Settings', 'packages', 'beleidsnota', 'case-type.json')
	.caseType[0]
const caseDetail = read('src', 'manifest.json').pages.find(
	(page) => page.id === 'CaseDetail',
)
const actions = Object.fromEntries(
	caseDetail.config.headerActions.map((action) => [action.id, action]),
)
const nl = read('l10n', 'source', 'nl.json').translations
const ACTS_URL = '/apps/dossiq/api/cases/@objectId/approval-route/actions'
const ON_TURN = {
	endpoint: '/apps/dossiq/api/cases/@objectId/approval-route',
	field: 'yourTurn',
	op: 'eq',
	value: true,
}

describe('beleidsnota paraaf buttons', () => {
	it('places paraaf as the primary action and the other two in the header', () => {
		expect(caseType.primaryAction).toBe('route-sign')
		expect(caseType.headerActions).toEqual([
			'request-information',
			'route-return',
			'route-sign-with-remark',
		])
	})

	it('declares no paraaf status moves: a paraaf does not move the note', () => {
		expect(caseType.transitionActions).toEqual([])
	})

	it('shows the three acts only to the signer on turn', () => {
		for (const id of ['route-sign', 'route-sign-with-remark', 'route-return']) {
			expect(actions[id], id).toBeTruthy()
			expect(actions[id].visibleWhen, id).toEqual(ON_TURN)
		}
	})

	it('initials at once, and asks a remark before initialling with one or sending back', () => {
		expect(actions['route-sign']).toMatchObject({
			type: 'api-call',
			method: 'POST',
			url: ACTS_URL,
			payload: { act: 'sign' },
		})
		const remark = actions['route-sign-with-remark'].props.config
		expect(actions['route-sign-with-remark'].target).toBe('CnActionDialog')
		expect(remark.reason).toMatchObject({ field: 'comment', required: true })
		expect(remark.confirm.request).toEqual({
			method: 'POST',
			url: ACTS_URL,
			body: { act: 'sign' },
		})
		const back = actions['route-return'].props.config
		expect(back.reason).toMatchObject({ field: 'comment', required: true })
		expect(back.confirm.request).toEqual({
			method: 'POST',
			url: ACTS_URL,
			body: { act: 'return' },
		})
	})

	it("reads the board's Dutch labels", () => {
		expect(
			['Initial', 'Initial with a remark', 'Back to the writer'].map(
				(label) => nl[label],
			),
		).toEqual(['Paraaf zetten', 'Paraaf met opmerking', 'Terug naar opsteller'])
	})
})
