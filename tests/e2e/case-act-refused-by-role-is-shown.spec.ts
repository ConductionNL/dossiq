/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-LIFE-10 from a handler's chair: an act they may not perform is shown,
 * disabled, with the role it needs. It is never simply missing.
 *
 * The case type names an archiving group the handler is not in, and the case
 * has ended, so the only thing standing between the handler and Archive is
 * the role. An administrator passes every role gate, which is why the menu is
 * opened by a second, ordinary user who handles the case.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	captureStorageState,
	ensureUser,
	provisioningContext,
	storageStatePath,
} from './helpers/auth.ts'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import {
	caseActOption,
	caseActReason,
	clickHeaderAction,
	dismissSupportDialog,
	PAGE_LOAD,
} from './helpers/nav.ts'

const HANDLER = 'e2e-role-handler'
const PASSWORD = 'e2e-Role-handler-2026!'
const ARCHIVISTS = 'e2e-archivists'
const STAFF_GROUP = 'dossiq-medewerkers'

let api: APIRequestContext
let token: string
let caseId = ''

test.describe('an act refused by role is shown with the role it needs', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const provisioning = await provisioningContext(playwright, String(baseURL))
		await ensureUser(provisioning, '', HANDLER, PASSWORD)
		// A handler is staff: the case type is readable to dossiq-medewerkers,
		// and the role gate reads the case type as the handler. The handler is
		// NOT put in the archiving group, which is the point.
		await provisioning.post('/ocs/v2.php/cloud/groups?format=json', {
			form: { groupid: STAFF_GROUP },
		})
		const joined = await provisioning.post(
			`/ocs/v2.php/cloud/users/${HANDLER}/groups?format=json`,
			{ form: { groupid: STAFF_GROUP } },
		)
		expect(
			joined.ok(),
			`the handler joins ${STAFF_GROUP}: ${await joined.text()}`,
		).toBeTruthy()
		await provisioning.dispose()

		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const machine = await seedStateMachine(api, token)
		await updateObject(api, token, 'caseType', machine.caseTypeId, {
			archivingRole: ARCHIVISTS,
		})

		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} rol archiveren`,
				caseType: machine.caseTypeId,
				description: 'Seeded for the role-refusal e2e.',
				assignee: HANDLER,
			}),
		)
		await updateObject(api, token, 'case', caseId, {
			status: machine.statusInProgress,
		})

		// Ended, so "only once the case is finished" is not the reason.
		const ended = await api.post(
			`/index.php/apps/dossiq/api/case/${caseId}/abort`,
			{
				headers: {
					'Content-Type': 'application/json',
					requesttoken: token,
					'OCS-APIRequest': 'true',
				},
				data: { reason: 'Ingetrokken door aanvrager' },
			},
		)
		expect(ended.status(), await ended.text()).toBe(200)
		expect((await showObject(api, 'case', caseId)).endingAct).toBe('abort')
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-management::an-act-a-handler-may-not-perform-is-not-simply-missing
	test('a handler without the archiving role sees Archive disabled, naming the group', async ({
		browser,
		baseURL,
	}) => {
		const statePath = storageStatePath(HANDLER)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: HANDLER,
			password: PASSWORD,
			statePath,
		})
		const context = await browser.newContext({
			baseURL,
			storageState: statePath,
		})
		const page = await context.newPage()

		await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
		await expect(page.getByTestId('case-acts-list')).toBeVisible({
			timeout: 25_000,
		})

		await expect(
			caseActReason(page, 'archive'),
			'Archive is listed',
		).toBeVisible({ timeout: 25_000 })
		await expect(caseActOption(page, 'archive')).toBeDisabled()
		await expect(caseActReason(page, 'archive')).toContainText(ARCHIVISTS)
		await context.close()
	})
})
