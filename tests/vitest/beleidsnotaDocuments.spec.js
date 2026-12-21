/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board rijkshuisstijl/DqNota lists a policy note's documents in the body,
 * under the decision requested: the file name, when and by whom, a note, and
 * the document type as a chip, with Document toevoegen in the card's header.
 * The card is generic (any case type that lists it in its overviewCards) and
 * reads the same dossier listing as the Files tab.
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
)
const card = caseDetail.configAppend.widgets.find(
	(widget) => widget.id === 'case-documents-list',
)
const overviewTab = JSON.stringify(caseDetail)
const noteType = readJson(
	'lib',
	'Settings',
	'packages',
	'beleidsnota',
	'case-type.json',
).caseType[0]
const set = readJson('lib', 'Settings', 'example-sets', 'voorbeeldzaken.json')
const NOTE = '{{object:mvz-nota-wdto.id}}'

describe('DqNota Documenten', () => {
	it('is an Overview card the policy note lists after its sections and its sign-offs', () => {
		expect(noteType.overviewCards).toEqual([
			'case-overview-sections',
			'case-approval-route',
			'case-documents-list',
		])
		expect(overviewTab).toContain(
			'"case-overview-sections","case-approval-route","case-documents-list"',
		)
	})

	it('shows only on a case whose type lists it', () => {
		expect(card.visibleWhen).toEqual({
			field: '@context.caseType.overviewCards',
			op: 'contains',
			value: 'case-documents-list',
		})
	})

	it('reads the dossier listing the Files tab reads, one row per document', () => {
		expect(card.type).toBe('record-list')
		expect(card.content.endpointSource).toEqual({
			url: '/apps/dossiq/api/cases/@objectId/dossier',
			responsePath: 'informatieobjecten',
		})
		expect(card.content.title).toEqual(['{fileName}', '{title}'])
		expect(card.content.meta.parts).toEqual([
			'{creatiedatum|relative}',
			'{sender}',
			'{description}',
		])
		expect(card.content.pill.field).toBe('informatieobjecttype')
	})

	it('offers Add document in its header, which opens the Files tab', () => {
		expect(card.headerActions).toHaveLength(1)
		expect(card.headerActions[0]).toMatchObject({
			label: 'Add document',
			action: { type: 'open-tab', tab: 'case-files' },
		})
	})

	it("gives the Wdto note the board's four documents, each with its file", () => {
		const joined = set.objects
			.filter(
				(object) =>
					object.schema === 'zaakinformatieobject'
					&& object.data.case === NOTE,
			)
			.map((join) =>
				join.data.informatieobject
					.replace('{{object:', '')
					.replace('.id}}', ''),
			)
		const docs = joined.map((key) =>
			set.objects.find((object) => object.key === key),
		)
		expect(
			docs.map((doc) => [doc.data.fileName, doc.data.informatieobjecttype]),
		).toEqual([
			['Nota hoofdlijnen Wdto v3.docx', 'Nota'],
			['Brief aan de Tweede Kamer, concept.docx', 'Brief'],
			['Advies toezichthouder over de Wdto.pdf', 'Advies'],
			['Consultatieverslag Wdto, concept.docx', 'Verslag'],
		])
		for (const doc of docs) {
			expect(
				fs.existsSync(
					path.join(
						ROOT,
						'lib',
						'Settings',
						'example-sets',
						doc.files[0].path,
					),
				),
			).toBe(true)
			expect(
				set.changes.find((change) => change.object === doc.key)?.set.fileId,
			).toBe(`{{file:${doc.key}.0}}`)
		}
	})
})

describe('DqNota Documenten: who may read them', () => {
	it("clears the ministry's case staff for the note's vertrouwelijk documents, and no one else", () => {
		const entry = set.appConfig.find(
			(config) => config.key === 'dossier_clearance_group_map',
		)
		expect(entry.value).toBe('dossiq-medewerkers:vertrouwelijk')
		const staff = set.groups.find(
			(group) => group.group === 'dossiq-medewerkers',
		).members
		expect(staff).toEqual(
			expect.arrayContaining(['wouter', 'daan', 'annemiek', 'hans']),
		)
		expect(staff).not.toContain('esther')
	})
})
