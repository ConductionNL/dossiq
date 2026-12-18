/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board rijkshuisstijl/DqNota draws a policy note's side column as Termijn,
 * Gekoppeld, Taken and Verloop. The beleidsnota case type lists those cards;
 * Taken and Verloop are generic side cards any case type can list, and the
 * Voorbeeldzaken set gives the Wdto note the tasks and the course the board
 * shows.
 *
 * @spec openspec/changes/archive/2026-12-05-voorbeeldzaken-nota-board/tasks.md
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
).config
const sideIds = caseDetail.sideColumn.map((entry) =>
	typeof entry === 'string' ? entry : entry.id,
)
function sideCard(id) {
	return caseDetail.sideColumn.find(
		(entry) => typeof entry === 'object' && entry.id === id,
	)
}
const noteType = readJson(
	'lib',
	'Settings',
	'packages',
	'beleidsnota',
	'case-type.json',
).caseType[0]
const set = readJson('lib', 'Settings', 'example-sets', 'voorbeeldzaken.json')
const NOTE = '{{object:mvz-nota-wdto.id}}'

describe('DqNota side column', () => {
	it('lists Termijn, Gekoppeld, Taken and Verloop, all cards of the side column', () => {
		expect(noteType.sideCards).toEqual([
			'case-banner-stack',
			'case-tile-deadline',
			'side-related-cases',
			'side-case-tasks',
			'side-case-course',
		])
		noteType.sideCards.forEach((id) => expect(sideIds).toContain(id))
	})

	it('shows Taken and Verloop only on a case whose type lists them', () => {
		for (const id of ['side-case-tasks', 'side-case-course']) {
			expect(sideCard(id).visibleWhen).toEqual({
				field: '@context.caseType.sideCards',
				op: 'contains',
				value: id,
			})
		}
	})

	it('draws Taken as the checkbox list of every task on the case, finished ones too', () => {
		const tasks = sideCard('side-case-tasks')
		expect(tasks.type).toBe('tasks')
		expect(tasks.content).toMatchObject({
			variant: 'list',
			objectUuid: '@objectId',
			includeDone: true,
		})
	})

	it('draws Verloop as one line per timeline entry: what, then when and who', () => {
		const course = sideCard('side-case-course')
		expect(course.type).toBe('record-list')
		expect(course.content.endpointSource.url).toBe(
			'/apps/openregister/api/objects/dossiq/case/@objectId/timeline',
		)
		expect(course.content.title).toBe('{message}')
		expect(course.content.meta.parts).toEqual([
			'{created|date}',
			'{author|user}',
		])
	})

	it("gives the Wdto note the board's three tasks, two of them finished", () => {
		const tasks = set.tasks.filter((task) => task.data.objectUuid === NOTE)
		const byTitle = Object.fromEntries(
			tasks.map((task) => [task.data.title, task.data]),
		)
		expect(byTitle['Wetgevingstoets afronden']).toMatchObject({
			state: 'completed',
			assignee: '{{cast:daan.uid}}',
		})
		expect(byTitle['Advies toezichthouder verwerken']).toMatchObject({
			state: 'completed',
			assignee: '{{cast:wouter.uid}}',
		})
		expect(byTitle['Paraaf directeur op de hoofdlijnennota Wdto']).toMatchObject(
			{ state: 'active', assignee: '{{cast:annemiek.uid}}' },
		)
	})

	it("gives the Wdto note the board's course, each entry of a kind dossiq declares", () => {
		const entries = set.timelineEntries.filter(
			(entry) => entry.data.object === NOTE,
		)
		expect(entries.map((entry) => entry.data.message)).toEqual([
			'Nota aangemaakt in dossier Wdto',
			'Advies toezichthouder ontvangen en gekoppeld',
			'Versie 2 na afstemming met Femke de Wit',
			'Route gestart: medeparaaf, directeur, DG, minister',
			'Termijn verankerd aan de ministerstaf van donderdag',
			'Versie 3 toegevoegd: advies toezichthouder verwerkt',
			'Paraaf met opmerking: Daan Mulder',
		])
		const declared = [
			'statuswijziging',
			'document',
			'termijngebeurtenis',
			'taak',
		]
		entries.forEach((entry) => expect(declared).toContain(entry.data.kind))
		// Internal: the note is not on any portal.
		entries.forEach((entry) => expect(entry.data.visibility).toBeUndefined())
	})
})
