/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqInspection: the day's inspections read "09:30 · <checklist>" with the
 * state as a toned word (Klaar green, Bezig blue, Gepland neutral), the outbox
 * says Wacht (amber) or Conflict (red), and the running checklist opens at its
 * first open question, keeping where each answer was given.
 *
 * @spec openspec/changes/archive/2026-10-30-screens-round12-field-inspection/tasks.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const nl = read('l10n/source/nl.json').translations
const en = read('l10n/source/en.json').translations
const page = read('src/manifest.d/72-field-inspection.json').pages[0]
const widget = (id) => page.config.widgets.find((entry) => entry.id === id)

describe('the field inspection board', () => {
	it('reads each inspection of today as its time and checklist', () => {
		const today = widget('inspections-today').content
		expect(today.meta.parts.slice(0, 2)).toEqual(['{scheduledAt|time}', '{checklistTemplateRef.name}'])
		expect(today.extend).toEqual(['caseRef', 'checklistTemplateRef'])
	})

	it.each([
		['inspections-today', { synced: ['Klaar', 'success'], in_progress: ['Bezig', 'info'], planned: ['Gepland', 'default'], conflict: ['Conflict', 'error'] }],
		['inspection-sync-queue', { pending: ['Wacht', 'warning'], syncing: ['Bezig', 'info'], conflict: ['Conflict', 'error'], failed: ['Mislukt', 'error'] }],
	])('names the states of %s in words, toned as the board', (id, states) => {
		const { pill } = widget(id).content
		for (const [value, [word, tone]] of Object.entries(states)) {
			expect(en[pill.labels[value]]).toBe(pill.labels[value])
			expect(nl[pill.labels[value]]).toBe(word)
			expect(pill.colorMap[value] ?? 'default').toBe(tone)
		}
	})

	it('names each outbox row by its label, with the technical name as the fallback', () => {
		expect(widget('inspection-sync-queue').content.title).toEqual(['{label}', '{targetEntity}'])
	})

	it('draws the outbox as cards, oldest first, each saying what it holds', () => {
		const { content } = widget('inspection-sync-queue')
		expect(content.presentation).toBe('cards')
		expect(content.sort).toEqual({ field: 'queuedAt', dir: 'asc' })
		expect(content.meta).toEqual(['{summary}', '{lastError}', '{operationType} · {queuedAt|datetime}'])
	})

	it('draws today\'s inspections as cards named by their location, else the case', () => {
		const { content } = widget('inspections-today')
		expect(content.presentation).toBe('cards')
		expect(content.title).toEqual(['{location}', '{caseRef.title}'])
	})

	it('draws the day and the outbox as compact cards, the boards\' small framed rows', () => {
		expect(widget('inspections-today').content.density).toBe('compact')
		expect(widget('inspection-sync-queue').content.density).toBe('compact')
	})

	it('says each day card\'s time, checklist and question count, dropping what is empty', () => {
		const meta = widget('inspections-today').content.meta
		expect(meta.parts).toEqual(['{scheduledAt|time}', '{checklistTemplateRef.name}', '{checklistTemplateRef.sections|count:items} questions'])
		const nl = JSON.parse(fs.readFileSync(path.join(__dirname, '../../l10n/source/nl.json'), 'utf8')).translations
		expect(nl[meta.parts[2]]).toBe('{checklistTemplateRef.sections|count:items} vragen')
	})

	it('warns in the outbox frame, while offline, how many changes wait', () => {
		const note = widget('inspection-outbox-offline-note')
		expect(note.content.connection).toBe('offline')
		expect(note.content.visibleWhen.source).toMatchObject({ register: 'dossiq', schema: 'syncQueue' })
		expect(note.content.visibleWhen.source.filter.status).toEqual(widget('inspection-sync-queue').content.filter.status)
		const nl = JSON.parse(fs.readFileSync(path.join(__dirname, '../../l10n/source/nl.json'), 'utf8')).translations
		expect(nl[note.content.text]).toBe('{value} wijzigingen wachten op bereik. Ze gaan vanzelf mee zodra u online bent.')
	})

	it('draws three 700px phones and the outbox cards with the pill beside the text', () => {
		expect(widget('inspection-frames').content.height).toBe(700)
		expect(widget('inspection-sync-queue').content.cardPillAside).toBe(true)
	})

	it('opens the running checklist where the inspector last answered', () => {
		expect(widget('checklist-run').content.startAt).toBe('lastAnswered')
	})

	it('titles the checklist frame by the inspection underway and dates the last synchronisation', () => {
		const frames = widget('inspection-frames').content
		const checklist = frames.frames.find((f) => f.key === 'checklist')
		expect(checklist.titleFrom).toEqual({ source: { register: 'dossiq', schema: 'fieldInspection', filter: { inspectorRef: '@me', status: 'in_progress' }, sort: { field: 'startedAt', dir: 'desc' } }, field: 'location' })
		expect(frames.status.syncedFrom).toEqual({ source: { register: 'dossiq', schema: 'syncQueue', filter: { status: 'synced' } }, field: 'lastAttemptAt' })
		const nl = JSON.parse(fs.readFileSync(path.join(__dirname, '../../l10n/source/nl.json'), 'utf8')).translations
		expect(nl[frames.status.offlineSyncedText]).toBe('Offline · gesynchroniseerd om {time}')
	})

	it('asks for a note only under an answer of no, as the board draws it', () => {
		const run = widget('checklist-run').content
		expect(run.noteWhen).toEqual({ answers: [run.choiceValues.no] })
	})

	it('keeps where each answer was given in a field the run schema declares, rough beyond 50 metres', () => {
		const run = widget('checklist-run').content
		const schema = read('lib/Settings/dossiq_register.json').components.schemas.inspectionChecklistRun
		const answer = schema.properties[run.answersPath].items.properties[run.captureLocation.field]

		expect(run.captureLocation).toEqual({ field: 'gpsAtAnswer', goodAccuracy: 50 })
		expect(Object.keys(answer.properties)).toEqual(['lat', 'lng', 'accuracy', 'at', 'low', 'address'])
	})
})
