/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board rijkshuisstijl/DqDossier draws a policy dossier as Kerngegevens and
 * Documenten on its Overview, with the dossier's notes and questions, who is
 * involved and its course beside them. The beleidsdossier case type lists
 * those cards; the Voorbeeldzaken set gives DOS-2026-014 its owner, two
 * documents and its course.
 *
 * @spec openspec/changes/archive/2026-12-05-policy-dossier-case-type/tasks.md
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
const dossierType = readJson(
	'lib',
	'Settings',
	'packages',
	'beleidsdossier',
	'case-type.json',
).caseType[0]
const fields = readJson(
	'lib',
	'Settings',
	'packages',
	'beleidsdossier',
	'case-type.json',
).propertyDefinitions.map((field) => field.name)
const set = readJson('lib', 'Settings', 'example-sets', 'voorbeeldzaken.json')
const DOSSIER = '{{object:mvz-dossier-wdto.id}}'

describe('DqDossier', () => {
	it("shows Kerngegevens and the dossier's documents on its Overview, cards the case page has", () => {
		expect(dossierType.overviewCards).toEqual([
			'case-overview-sections',
			'case-documents-list',
		])
		const ids = JSON.stringify(caseDetail)
		dossierType.overviewCards.forEach((id) => expect(ids).toContain(`"${id}"`))
	})

	it('reads every Kerngegevens row from the case or a field the type declares', () => {
		const rows = dossierType.overviewSections.find(
			(section) => section.id === 'kerngegevens',
		).rows
		expect(rows.map((row) => row.field)).toEqual([
			'identifier',
			'beleidsterrein',
			'assignedGroupPublicName',
			'opdrachtgever',
			'beoogdeInwerkingtreding',
			'rubricering',
		])
		rows.filter(
			(row) => !['identifier', 'assignedGroupPublicName'].includes(row.field),
		).forEach((row) => expect(fields).toContain(row.field))
	})

	it('lists the related notes and questions, who is involved and the course in its side column', () => {
		expect(dossierType.sideCards).toEqual([
			'side-related-cases',
			'side-social-people',
			'side-case-course',
		])
		const side = caseDetail.config.sideColumn.map((entry) =>
			typeof entry === 'string' ? entry : entry.id,
		)
		dossierType.sideCards.forEach((id) => expect(side).toContain(id))
	})

	it('gives DOS-2026-014 its owner, two documents and four course entries', () => {
		const owner = set.objects.find(
			(object) => object.key === 'mvz-dossier-wdto-eigenaar',
		)
		expect(owner.lookups.roleType.where.name).toBe('Eigenaar')
		expect(owner.data).toMatchObject({
			case: DOSSIER,
			name: '{{cast:wouter.displayName}}',
		})
		const keys = set.objects.map((object) => object.key)
		const joins = set.objects.filter(
			(object) =>
				object.schema === 'zaakinformatieobject'
				&& object.data.case === DOSSIER,
		)
		expect(joins.map((join) => join.data.informatieobject)).toEqual([
			'{{object:mvz-nota-wdto-doc-advies.id}}',
			'{{object:mvz-nota-wdto-doc-verslag.id}}',
		])
		// A join names the dossier, so it comes after the dossier in the set.
		joins.forEach((join) =>
			expect(keys.indexOf(join.key)).toBeGreaterThan(
				keys.indexOf('mvz-dossier-wdto'),
			),
		)
		const course = set.timelineEntries.filter(
			(entry) => entry.data.object === DOSSIER,
		)
		expect(course).toHaveLength(4)
		course.forEach((entry) =>
			expect(['statuswijziging', 'document']).toContain(entry.data.kind),
		)
	})
})
