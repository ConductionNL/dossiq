/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * advice-onto-task 1.1: the case advice card pinned before its read moves to
 * the task store (4.3). adviceRequestsRows.spec.js pins the rows, pill,
 * reminder and footnote; a mutation pass left the order, the row lines, the
 * page size and the empty line free. These tests fail when any of them change.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const simple = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'menu-layout.simple.json'), 'utf8'),
)
const nl = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n', 'source', 'nl.json'), 'utf8'),
).translations
const caseDetail = simple.pages.find((entry) => entry.id === 'CaseDetail')
const advice = caseDetail.configAppend.widgets.find(
	(widget) => widget.id === 'case-advice-requests',
)

describe('the case advice card, pinned for advice-onto-task', () => {
	it('lists up to 25 requests in the order the case advice route answers them (newest first, advice-onto-task 4.3)', () => {
		expect(advice.content.endpointSource).toEqual({
			url: '/apps/dossiq/api/cases/@objectId/advice-requests',
		})
		expect(advice.content).not.toHaveProperty('sort')
		expect(advice.content.limit).toBe(25)
	})

	it('titles a row with subject and advisor, falling back to whichever is there', () => {
		expect(advice.content.title).toEqual([
			'{subject}, {advisor}',
			'{subject}',
			'{advisor}',
		])
	})

	it('says when it was asked, then when the answer came in or is due', () => {
		expect(advice.content.meta).toEqual([
			'Requested {requestedAt|date} · received {receivedAt|date}',
			'Requested {requestedAt|date} · answer by {deadline|date}',
			'Answer by {deadline|date}',
		])
		expect(nl[advice.content.meta[0]]).toBe(
			'Gevraagd {requestedAt|date} · ontvangen {receivedAt|date}',
		)
		expect(nl[advice.content.meta[1]]).toBe(
			'Gevraagd {requestedAt|date} · antwoord uiterlijk {deadline|date}',
		)
		expect(nl[advice.content.meta[2]]).toBe('Antwoord uiterlijk {deadline|date}')
	})

	it('shows a withdrawn request (the task store answers it) as withdrawn, quiet and without a reminder', () => {
		expect(advice.content.pill.labels.withdrawn).toBe('Withdrawn')
		expect(nl[advice.content.pill.labels.withdrawn]).toBe('Ingetrokken')
		expect(advice.content.pill.colorMap.withdrawn).toBe('default')
		expect(advice.content.rowAction.labels.map.withdrawn).toBe('')
	})

	it('says so when no advice was asked yet', () => {
		expect(advice.content.emptyText).toBe('No advice requested on this case yet')
		expect(nl[advice.content.emptyText]).toBe(
			'Nog geen advies gevraagd op deze zaak',
		)
	})
})
