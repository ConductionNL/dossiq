/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case linked to nothing (case-management REQ-HINGE-02, "a case linked to
 * nothing").
 *
 * The Object column on the case's Objects list is a lens: it reads the linked
 * record's name through `objectUrl`. When the reader may not open that record
 * the column says the value is withheld. When the link resolves to NO record
 * at all there is nothing to withhold, and the column must be empty, not a
 * "withheld" notice that sends a handler to ask for access to a record that
 * does not exist.
 *
 * A control row in the same table links to a real object, so the test also
 * proves the column reads the lens: an Object column that is always blank
 * would otherwise pass the empty half.
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from './base-url.ts'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

const OBJECTS = `/index.php/apps/openregister/api/objects/${REGISTER}`

/** A dossiq schema whose `name` the caseObject lens reads (see case-objects-hinge). */
const TARGET_SCHEMA = 'inspectionChecklistForm'

/** A uuid no record carries. */
const NOBODY = '00000000-0000-4000-8000-00000000dead'

const MISSING_ID = '0363010000009998'
const PRESENT_ID = '0363010000009997'
const PRESENT_NAME = `${RUN_PREFIX} Pand Molenstraat 3`

let caseId = ''
let token = ''

/**
 * The text of the Object column in the Objects table row that carries an
 * identification.
 *
 * @param page           The case page, on its Related tab.
 * @param identification The row's identification.
 * @return The cell locator.
 */
async function objectCell(page: Page, identification: string): Promise<Locator> {
	const table = page.locator('table').filter({
		has: page.getByRole('columnheader', { name: 'Identification' }),
	})
	await expect(table).toBeVisible(PAGE_LOAD)
	const headers = await table.getByRole('columnheader').allInnerTexts()
	const column = headers.findIndex((header) => header.trim() === 'Object')
	expect(
		column,
		`no Object column among ${headers.join(' | ')}`,
	).toBeGreaterThanOrEqual(0)

	const row = table.getByRole('row').filter({ hasText: identification })
	await expect(row).toHaveCount(1, PAGE_LOAD)
	return row.getByRole('cell').nth(column)
}

test.describe('A case linked to nothing', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ request }) => {
		token = await getRequestToken(request)
		const caseType = await ensureCaseType(request, token)

		const present = objectId(
			await createObject(request, token, TARGET_SCHEMA, {
				name: PRESENT_NAME,
				caseType: caseType.id,
				status: 'draft',
			}),
		)

		caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Gekoppeld aan niets`,
				caseType: caseType.id,
			}),
		)

		await createObject(request, token, 'caseObject', {
			case: caseId,
			objectType: 'pand',
			objectIdentification: MISSING_ID,
			objectUrl: `${BASE_URL}${OBJECTS}/${TARGET_SCHEMA}/${NOBODY}`,
		})
		await createObject(request, token, 'caseObject', {
			case: caseId,
			objectType: 'pand',
			objectIdentification: PRESENT_ID,
			objectUrl: `${BASE_URL}${OBJECTS}/${TARGET_SCHEMA}/${present}`,
		})
	})

	test.afterAll(async ({ request }) => {
		await cleanupRunObjects(request, token)
	})

	// @e2e case-management::a-case-linked-to-nothing
	test('the Object column is empty for a link that resolves to no record, and never says withheld', async ({
		page,
	}) => {
		await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await openCaseTab(page, /^Related$/)

		// Control: the same column shows a real linked record's name.
		await expect(await objectCell(page, PRESENT_ID)).toHaveText(PRESENT_NAME)

		const missing = await objectCell(page, MISSING_ID)
		const text = (await missing.innerText()).trim()
		expect(['', '—'], `the Object column read "${text}"`).toContain(text)
		await expect(missing).not.toContainText(
			/withheld|afgeschermd|niet zichtbaar/i,
		)
		await expect(
			page.getByRole('row').filter({ hasText: MISSING_ID }),
		).not.toContainText(/withheld/i)
	})
})
