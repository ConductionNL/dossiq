/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An overview section's actions follow its record: the complaint's Oordeel
 * card offers 'Oordeel goedkeuren' while a recorded verdict waits, and
 * 'Antwoordbrief maken' once it is approved, until the letter is made.
 *
 * @spec openspec/specs/complaint-reply-letter/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import {
	actionsOf,
	resolveOverviewSections,
} from '../../src/utils/caseOverviewSections.js'

function read(...parts) {
	return JSON.parse(
		fs.readFileSync(path.join(__dirname, '../..', ...parts), 'utf8'),
	)
}

/**
 * The shipped complaint type.
 *
 * @return {object} The case type.
 */
function complaintType() {
	let found = null
	const walk = (node) => {
		if (found || !node || typeof node !== 'object') {
			return
		}
		if (node['@self']?.slug === 'klacht-behandeling') {
			found = node
			return
		}
		Object.values(node).forEach(walk)
	}
	walk(read('lib', 'Settings', 'dossiq_register.json'))
	return found
}

function oordeel() {
	return complaintType().overviewSections.find(
		(section) => section.id === 'oordeel',
	)
}
function byId(actions) {
	return Object.fromEntries(actions.map((action) => [action.id, action]))
}

describe('actionsOf on the complaint Oordeel card', () => {
	it('draws only a disabled reply-letter button while no verdict is recorded', () => {
		const actions = byId(actionsOf(oordeel(), {}, 'case-1'))
		expect(Object.keys(actions)).toEqual(['reply-letter'])
		expect(actions['reply-letter'].enabled).toBe(false)
		expect(actions['reply-letter'].label).toBe('Write reply letter')
	})

	it('offers approval for a recorded verdict and keeps the letter waiting', () => {
		const actions = byId(
			actionsOf(
				oordeel(),
				{ id: 'f-1', recordedAt: '2026-12-07T08:00:00+00:00' },
				'case-1',
			),
		)
		expect(actions['approve-verdict'].enabled).toBe(true)
		expect(actions['approve-verdict'].path).toBe(
			'/api/cases/case-1/findings/f-1/approve',
		)
		expect(actions['reply-letter'].enabled).toBe(false)
	})

	it('enables the letter once approved, and drops both once the letter is made', () => {
		const approved = {
			id: 'f-1',
			recordedAt: '2026-12-07T08:00:00+00:00',
			approvedAt: '2026-12-07T09:00:00+00:00',
		}
		const actions = byId(actionsOf(oordeel(), approved, 'case-1'))
		expect(actions['approve-verdict']).toBeUndefined()
		expect(actions['reply-letter'].enabled).toBe(true)
		expect(actions['reply-letter'].path).toBe(
			'/api/cases/case-1/findings/f-1/letter',
		)

		expect(
			actionsOf(
				oordeel(),
				{ ...approved, letterAt: '2026-12-07T10:00:00+00:00' },
				'case-1',
			),
		).toEqual([])
	})

	it('is resolved onto the section with the case id', () => {
		const [section] = resolveOverviewSections(
			[oordeel()],
			{ uuid: 'case-1' },
			{ finding: { id: 'f-1', recordedAt: '2026-12-07T08:00:00+00:00' } },
			{},
			{},
			complaintType(),
		)
		expect(section.actions.map((action) => action.id)).toEqual([
			'approve-verdict',
			'reply-letter',
		])
	})
})

describe('actionsOf guards', () => {
	it('draws no action whose path is not a case endpoint', () => {
		const section = {
			actions: [
				{ id: 'away', label: 'Away', path: 'https://example.org/x' },
				{ id: 'admin', label: 'Admin', path: '/api/settings/x' },
				{ id: 'ok', label: 'Ok', path: '/api/cases/{caseId}/findings' },
			],
		}
		expect(actionsOf(section, {}, 'case-1').map((action) => action.id)).toEqual([
			'ok',
		])
	})

	it('keeps an action that needs a record disabled without one', () => {
		const section = {
			actions: [
				{
					id: 'a',
					label: 'A',
					path: '/api/cases/{caseId}/findings/{recordId}/approve',
				},
			],
		}
		expect(actionsOf(section, {}, 'case-1')[0].enabled).toBe(false)
		expect(actionsOf(section, { id: 'f-1' }, '')[0].enabled).toBe(false)
		expect(actionsOf(section, { id: 'f-1' }, 'case-1')[0].enabled).toBe(true)
	})

	it('reads a section without actions as none', () => {
		expect(actionsOf({}, {}, 'case-1')).toEqual([])
	})
})
