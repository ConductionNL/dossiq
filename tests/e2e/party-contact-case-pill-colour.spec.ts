/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A contact page's case pill takes the colour of the case's status type.
 *
 * @spec openspec/specs/party-pages/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	patchObject,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let sm: StateMachine
let contactId = ''
let orgId = ''
const OPEN_TITLE = `${RUN_PREFIX} Kapvergunning open`
const ORG_OPEN = `${RUN_PREFIX} Collecte open`
const ORG_DONE = `${RUN_PREFIX} Collecte afgehandeld`
const DONE_TITLE = `${RUN_PREFIX} Kapvergunning afgehandeld`

test.describe('case pills on a contact page', () => {
	test.setTimeout(180_000)
	test.use({ viewport: { width: 1440, height: 1000 } })

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		test.setTimeout(240_000)
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		sm = await seedStateMachine(api, token)
		await patchObject(api, token, 'statusType', sm.statusDone, {
			colour: 'green',
		})
		await patchObject(api, token, 'statusType', sm.statusInProgress, {
			colour: 'teal',
		})
		const resultType = objectId(
			await createObject(api, token, 'resultType', {
				name: `${RUN_PREFIX} Verleend`,
				caseType: sm.caseTypeId,
				archivalAction: 'blijvend_bewaren',
				archivalPeriod: 'P20Y',
			}),
		)
		contactId = objectId(
			await createObject(api, token, 'brpPerson', {
				citizenServiceNumber: '999991255',
				name: { givenNames: 'Sanne', surname: `Pillen ${RUN_PREFIX}` },
				displayName: `Sanne Pillen ${RUN_PREFIX}`,
				description: `Seeded by party-contact-case-pill-colour.spec.ts (${RUN_PREFIX}).`,
			}),
		)
		await seedCase(api, token, {
			title: OPEN_TITLE,
			caseType: sm.caseTypeId,
			initiatorType: 'person',
			requester: contactId,
			status: sm.statusInProgress,
		})
		await seedCase(api, token, {
			title: DONE_TITLE,
			caseType: sm.caseTypeId,
			initiatorType: 'person',
			requester: contactId,
			status: sm.statusDone,
			resultTypeId: resultType,
		})
		orgId = objectId(
			await createObject(api, token, 'kvkCompany', {
				kvkNumber: '90004931',
				tradeName: `Buurtvereniging Pillen ${RUN_PREFIX}`,
				legalForm: 'Vereniging',
				description: `Seeded by party-contact-case-pill-colour.spec.ts (${RUN_PREFIX}).`,
			}),
		)
		const company = {
			caseType: sm.caseTypeId,
			initiatorType: 'company',
			requester: orgId,
		}
		await seedCase(api, token, {
			...company,
			title: ORG_OPEN,
			status: sm.statusInProgress,
		})
		await seedCase(api, token, {
			...company,
			title: ORG_DONE,
			status: sm.statusDone,
			resultTypeId: resultType,
		})
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api?.dispose()
	})

	// @e2e party-pages::dqcontact-finished-case-pill-is-green
	test('the finished case pill is green', async ({ page }) => {
		await page.goto(`/apps/${REGISTER}/contacts/${contactId}`)
		await dismissSupportDialog(page)
		const card = page.getByTestId('cn-tabs-widget-stack-contact-open-cases')
		await expect(card).toBeVisible({ timeout: 30_000 })
		const pill = (title: string) =>
			card
				.getByTestId('cn-record-list-item')
				.filter({ hasText: title })
				.locator('.cn-status-badge')
		await expect(pill(DONE_TITLE)).toHaveClass(/cn-status-badge--success/)
		// The control: the pill follows the status type, it is not always green.
		await expect(pill(OPEN_TITLE)).toHaveClass(/cn-status-badge--teal/)
	})

	// @e2e party-pages::dqorganisation-case-status-pill-colours
	test('an organisation page colours its case pills by status type', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/organisations/${orgId}`)
		await dismissSupportDialog(page)
		const rows = page.getByTestId('cn-record-list-item')
		const pill = (title: string) =>
			rows.filter({ hasText: title }).locator('.cn-status-badge').first()
		await expect(pill(ORG_DONE)).toHaveClass(/cn-status-badge--success/, {
			timeout: 30_000,
		})
		await expect(pill(ORG_OPEN)).toHaveClass(/cn-status-badge--teal/)
	})
})
