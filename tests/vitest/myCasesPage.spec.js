/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Mijn zaken is configuration over existing widgets: the reader's own cases,
 * status tabs with counts, the team card and today's tasks beside the list,
 * and a board header. These tests pin the manifest fragment that draws it.
 *
 * @spec openspec/changes/my-cases-page/specs/my-cases/spec.md
 */

import { describe, expect, it } from 'vitest'
import fragment from '../../src/manifest.d/90-my-cases.json'

const page = fragment.pages.find((p) => p.id === 'MyCases')
const config = page.config
const tab = (label) => config.quickFilters.find((q) => q.label === label)
const card = (type) => config.sidePanel.find((c) => c.type === type)

describe('Mijn zaken', () => {
	it("lists only the signed-in reader's cases in five columns", () => {
		expect(page).toMatchObject({ route: '/my-cases', type: 'index' })
		expect(config).toMatchObject({ register: 'dossiq', schema: 'case' })
		expect(config.filter.assignee).toBe('@me')
		expect(config.columns.map((c) => c.key)).toEqual([
			'title',
			'initiatorDisplayName',
			'status',
			'deadline',
			'assignee',
		])
		expect(config.columns[0].secondary).toBe('identifier')
	})

	it('offers four status tabs that each show their count', () => {
		expect(config.quickFilters.map((q) => q.label)).toEqual([
			'Open cases',
			'Waiting on the applicant',
			'Finished',
			'All',
		])
		config.quickFilters.forEach((q) => expect(q.showCount).toBe(true))
		expect(tab('Open cases')).toMatchObject({
			default: true,
			filter: { isFinalStatus: false, waitingOnApplicant: false },
		})
		expect(tab('Waiting on the applicant').filter).toEqual({
			waitingOnApplicant: true,
			isFinalStatus: false,
		})
		expect(tab('Finished').filter).toEqual({ isFinalStatus: true })
		expect(tab('All').filter).toEqual({})
	})

	it('shows the team card with open and overdue cases per member', () => {
		const team = card('team-workload')
		expect(team.content.source).toMatchObject({
			url: '/apps/dossiq/api/work-queue/workload',
			countField: 'openCaseCount',
			overdueField: 'overdueCount',
		})
	})

	it("shows the reader's tasks, and an empty card that links to the work board", () => {
		const tasks = card('tasks')
		expect(tasks.content.scope).toBe('assigned')
		expect(tasks.content.emptyText).toMatch(/^No tasks for today/)
		expect(tasks.content.viewAllRoute).toEqual({
			name: 'Cases',
			query: { _view: 'board' },
		})
	})

	it('draws the board header: eyebrow, title, counted subtitle and buttons', () => {
		expect(page.title).toBe('My cases')
		expect(config.showTitle).toBe(true)
		expect(config.showTitleIcon).toBe(false)
		expect(config.selectable).toBe(false)
		expect(config.eyebrow).toBeTruthy()
		expect(config.headerMeta).toContain('{total}')
		expect(config.headerButtons.map((b) => b.action)).toEqual(['export', 'add'])
		expect(config.headerButtons[1].variant).toBe('primary')
	})
})
