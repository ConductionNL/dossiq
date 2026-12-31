/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CGP-07 on screen: a grant confined to one register names that register
 * on its row of the case's Access tab, and a grant that names no area does
 * not carry the sentence.
 *
 * The grant is a real rule on the case schema's authorization block, written
 * through OpenRegister's schema endpoint, read back by the panel from
 * OpenRegister's access set for one case and rendered by CaseAccessTab.
 * Nothing is stubbed. The block is put back as it was afterwards.
 *
 * WHY THE VERB IS readGrants AND NOT manage. The scenario's delegate holds a
 * manage grant, but `manage` on a schema names its administrators, and
 * OpenRegister refuses an edit that takes that rule back to naming nobody
 * (LastAdministratorGuard). A manage rule written by this test could never be
 * removed again, so the instance would keep a test group as an administrator
 * of every case. The area sentence is drawn from the rule's `scopedTo`, the
 * same for every verb (CaseAccessTab.areaHint), so readGrants, the right to
 * review who holds access, proves the row without that side effect.
 *
 * @spec openspec/specs/case-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseSidebar } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const SCHEMAS = '/index.php/apps/openregister/api/schemas'

/** The verb the confined grant is written for. */
const VERB = 'readGrants'

/** The group the confined grant is written to. */
const DELEGATE = 'dossiq-e2e-delegates'

/** The group holding the same verb with no area, as the control. */
const UNCONFINED = 'dossiq-e2e-everywhere'

let api: APIRequestContext
let token = ''
let caseId = ''
let schemaId = ''
let original: Record<string, unknown> | null = null

/**
 * Write the case schema's authorization block.
 *
 * @param block The block.
 */
async function writeSchemaAuthorization(
	block: Record<string, unknown>,
): Promise<void> {
	const res = await api.patch(`${SCHEMAS}/${schemaId}`, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { authorization: block },
	})
	expect(
		res.ok(),
		`patch schema ${schemaId} -> ${res.status()} ${await res.text()}`,
	).toBeTruthy()
}

/**
 * The Access tab's rows for one holder and verb.
 *
 * @param page      The page.
 * @param principal The holder.
 * @param action    The verb.
 */
function rowsOf(page: Page, principal: string, action: string) {
	return page
		.locator('.case-access-tab__row')
		.filter({
			has: page.locator('td').first().getByText(principal, { exact: true }),
		})
		.filter({
			has: page
				.locator('.case-access-tab__right')
				.getByText(action, { exact: true }),
		})
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} access area`,
			caseType: caseTypeId,
		}),
	)

	const listed = await api.get(`${SCHEMAS}?_limit=1000`)
	expect(listed.ok(), `list schemas -> ${listed.status()}`).toBeTruthy()
	const schema = ((await listed.json()).results || []).find(
		(row: any) => row.slug === 'case',
	)
	expect(schema, 'the case schema is installed').toBeTruthy()
	schemaId = String(schema.id)
	original = schema.authorization || {}

	await writeSchemaAuthorization({
		...original,
		[VERB]: [
			...((original as any)[VERB] || []),
			{ group: DELEGATE, scopedTo: { registers: [REGISTER] } },
			UNCONFINED,
		],
	})
})

test.afterAll(async () => {
	if (schemaId !== '' && original !== null) {
		await writeSchemaAuthorization(original)
	}
	await cleanupRunObjects(api, token)
	await api.dispose()
})

// @e2e case-management::a-delegated-administrators-area-is-on-the-row
test('a grant confined to one register names that register on its row', async ({
	page,
}) => {
	test.setTimeout(120_000)

	await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const sidebar = await openCaseSidebar(page)
	await sidebar.locator('#tab-button-access').click({ timeout: 15_000 })
	await expect(page.locator('.case-access-tab__row').first()).toBeVisible({
		timeout: 30_000,
	})

	const confined = rowsOf(page, DELEGATE, VERB)
	await expect(confined.first()).toBeVisible()
	await expect(confined.first()).toContainText(`Only in ${REGISTER}`)

	// The control: the same verb written without an area carries no area
	// sentence, so the sentence above cannot come from every row alike.
	const everywhere = rowsOf(page, UNCONFINED, VERB)
	await expect(everywhere.first()).toBeVisible()
	await expect(everywhere.first()).not.toContainText('Only in')
})
