/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A person that integriq's synchronisation owns shows the Source card and no
 * delete. A person made in dossiq keeps the delete.
 *
 * What only a browser can show: that the contact page reads
 * GET /api/parties/{id}/ownership for both its Source card and its "Delete
 * contact" header action, and that the two follow the answer. The answer
 * itself is PartyOwnershipTest's and PartyOwnershipControllerTest's.
 *
 * NEEDS INTEGRIQ. Without it the whole describe is skipped: ownership is then
 * always local, so the page shows the delete for everyone, and that was
 * checked live by switching integriq off (retention of that check: the PR
 * that added this file).
 *
 * The synchronisation is integriq's own `synchronization` object, declared
 * `ownershipMode: source`, and the person is tied to it by a
 * `synchronization_contract` whose `targetId` is the person. Teardown removes
 * the contract first: integriq refuses the delete of a source-owned record.
 *
 * @spec openspec/specs/party-pages/spec.md#requirement-a-party-says-which-source-owns-it-and-a-source-owned-party-offers-no-plain-delete
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const INTEGRIQ_OBJECTS = '/index.php/apps/openregister/api/objects/integriq'
const INTEGRIQ_ABSENT =
	'integriq is not enabled on this instance, so every party is local'

/**
 * The source the synchronisation names. Unique to the run but WITHOUT the
 * fixture prefix: these rows live in integriq's register, which the fixture
 * ledger does not cover, so a prefixed row in the trash after this spec's own
 * teardown would be reported as somebody else's residue.
 */
const SOURCE = `party-ownership-source-${Date.now().toString(36)}`

let api: APIRequestContext
let token = ''
let syncedId = ''
let localId = ''
let synchronizationId = ''
let contractId = ''

/**
 * JSON write headers for OpenRegister's object API.
 *
 * @param requestToken CSRF request-token.
 * @return The headers.
 */
function writeHeaders(requestToken: string): Record<string, string> {
	return {
		requesttoken: requestToken,
		'OCS-APIRequest': 'true',
		'Content-Type': 'application/json',
	}
}

/**
 * Whether an app is enabled on the instance under test.
 *
 * @param context Authenticated request context.
 * @param appId   The app id.
 * @return Whether it is enabled.
 */
async function appEnabled(
	context: APIRequestContext,
	appId: string,
): Promise<boolean> {
	const res = await context.get(
		'/ocs/v2.php/cloud/apps?filter=enabled&format=json',
		{
			headers: { 'OCS-APIRequest': 'true' },
		},
	)
	expect(res.ok(), `The enabled-apps list answered ${res.status()}.`).toBeTruthy()
	const apps = ((await res.json())?.ocs?.data?.apps ?? []) as string[]
	return apps.includes(appId)
}

/**
 * Create one integriq object and return its id.
 *
 * @param schema The integriq schema slug.
 * @param data   The object.
 * @return The id.
 */
async function createIntegriqObject(
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const res = await api.post(`${INTEGRIQ_OBJECTS}/${schema}`, {
		headers: writeHeaders(token),
		data,
	})
	expect(
		res.ok(),
		`create integriq ${schema} -> ${res.status()} ${await res.text()}`,
	).toBeTruthy()
	const body = await res.json()
	return String(body?.['@self']?.id ?? body?.id ?? '')
}

/**
 * Seed one brpPerson row with a fictitious, 11-proef valid BSN.
 *
 * @param surname The surname, unique to this run.
 * @param bsn     A checksum-valid citizen service number.
 * @return The id.
 */
async function seedPerson(surname: string, bsn: string): Promise<string> {
	const created = await createObject(api, token, 'brpPerson', {
		citizenServiceNumber: bsn,
		name: { givenNames: 'Test', surname },
		displayName: surname,
		description: `Seeded by party-ownership-source.spec.ts (${RUN_PREFIX}).`,
	})
	return objectId(created)
}

/**
 * Open a contact page and the header's More menu.
 *
 * @param page The page.
 * @param id   The person's id.
 */
async function openContactMenu(page: Page, id: string): Promise<void> {
	await page.goto(`/apps/${REGISTER}/contacts/${id}`)
	await dismissSupportDialog(page)
	await expect(page.locator('.cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await page.getByRole('button', { name: /^More$/ }).click()
	await expect(page.getByRole('menuitem', { name: /Refresh/i })).toBeVisible()
}

test.describe('A source-owned person', () => {
	test.setTimeout(120_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		if (!(await appEnabled(api, 'integriq'))) return
		token = await getRequestToken(api)

		syncedId = await seedPerson(`${RUN_PREFIX} Bron`, '999993653')
		localId = await seedPerson(`${RUN_PREFIX} Lokaal`, '999990019')
		synchronizationId = await createIntegriqObject('synchronization', {
			name: `${SOURCE} BRP personen`,
			sourceId: SOURCE,
			sourceType: 'api',
			sourceConfig: { ownershipMode: 'source' },
			targetType: 'register/schema',
		})
		contractId = await createIntegriqObject('synchronization_contract', {
			synchronizationId,
			originId: '999993653',
			targetId: syncedId,
			sourceLastSeen: new Date().toISOString(),
		})
	})

	test.afterAll(async () => {
		if (token !== '') {
			for (const [schema, id] of [
				['synchronization_contract', contractId],
				['synchronization', synchronizationId],
			]) {
				if (id !== '') {
					await api.delete(`${INTEGRIQ_OBJECTS}/${schema}/${id}`, {
						headers: writeHeaders(token),
					})
				}
			}
			await cleanupRunObjects(api, token, ['brpPerson'])
		}
		await api.dispose()
	})

	test('shows the Source card and offers no delete', async ({ page }) => {
		test.skip(token === '', INTEGRIQ_ABSENT)

		const answer = await api.get(
			`/index.php/apps/dossiq/api/parties/${syncedId}/ownership?schema=brpPerson`,
			{
				headers: { 'OCS-APIRequest': 'true' },
			},
		)
		expect(answer.ok(), `ownership -> ${answer.status()}`).toBeTruthy()
		expect(await answer.json()).toMatchObject({
			mode: 'source',
			sourceOwned: true,
		})

		await openContactMenu(page, syncedId)
		await expect(
			page.getByRole('menuitem', { name: 'Delete contact' }),
		).toHaveCount(0)
		await page.keyboard.press('Escape')
		await expect(page.getByText('Maintained by')).toBeVisible()
		await expect(page.getByText(SOURCE, { exact: true })).toBeVisible()
	})

	test('a person made in dossiq keeps the delete and has no Source card', async ({
		page,
	}) => {
		test.skip(token === '', INTEGRIQ_ABSENT)

		await openContactMenu(page, localId)
		await expect(
			page.getByRole('menuitem', { name: 'Delete contact' }),
		).toBeVisible()
		await page.keyboard.press('Escape')
		await expect(page.getByText('Maintained by')).toHaveCount(0)
	})
})
