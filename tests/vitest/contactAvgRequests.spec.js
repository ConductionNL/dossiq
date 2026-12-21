/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqContact "Verwijderen en AVG-verzoeken": the access export and the
 * erasure request sit under Meer and each files an AVG-verzoek case for the
 * contact with its request kind set; the case runs the platform's preview,
 * approval, erasure or export (DataSubjectRequestTab).
 *
 * @spec openspec/specs/party-pages/spec.md#requirement-deleting-a-contact-and-the-avg-requests-sit-under-meer
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const actions = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
).pages.find((page) => page.id === 'ContactDetail').config.headerActions
const kinds = JSON.parse(
	fs.readFileSync(
		path.join(ROOT, 'lib/Settings/register.d/54-data-subject-request.json'),
		'utf8',
	),
).components.schemas.case.properties.dataSubjectRequestType.enum

describe('DqContact AVG requests under Meer', () => {
	it.each([
		['contact-avg-export', 'inzage'],
		['contact-avg-erasure', 'verwijdering'],
	])('%s files a %s case for this contact', (id, kind) => {
		const action = actions.find((entry) => entry.id === id)
		expect(action).toMatchObject({
			type: 'open-form',
			register: 'dossiq',
			schema: 'case',
		})
		expect(action.props).toMatchObject({
			requester: '@objectId',
			dataSubjectRequestType: kind,
		})
		expect(kinds).toContain(kind)
		expect(action.includeFields).toEqual(
			expect.arrayContaining(['caseType', 'dataSubject']),
		)
	})

	it('shows the AVG actions only to whoever may file a case', () => {
		for (const id of ['contact-avg-export', 'contact-avg-erasure']) {
			expect(actions.find((entry) => entry.id === id).requires).toEqual({
				action: 'create',
				whenDenied: 'hide',
			})
		}
	})
})
