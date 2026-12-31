/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-08 (CM-08a): the case page shows who is involved, each under the
 * label of their role, with a way to hand the case to another handler and a
 * way to add a participant.
 *
 * Where each clause lives on today's case page:
 * - the participants are the Parties tab (`case-party-roles`, the library's
 *   CnObjectPartiesWidget): one section per role, headed by the role's label,
 *   one row per party with its name. Three parties are linked through
 *   OpenRegister's party route as requester (initiator), authorised
 *   representative and interested party, each a role the case type declares,
 *   so each heading is a word and not a role code;
 * - the handler is the case's Assignee in the Core case data card, and its
 *   reassign action is that field's `Edit Assignee` button, which opens the
 *   user picker (the full reassign and its audit entry are CM-02c in
 *   case-edit-status-and-audit-trail.spec.ts);
 * - the Add participant button is the panel's own `Add party`, which opens
 *   the Add party form.
 *
 * The scenario's "Advisor" is not one of the roles the case type declares
 * (an `adviseur` link renders under its bare code), so the third role here is
 * the declared interested party; the bare-code heading is reported in the PR
 * rather than asserted.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCasePanel } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const ADMIN = process.env.ADMIN_USER ?? 'admin'

/** The parties, by the role code they are linked with and the label it shows. */
const PARTIES = [
	{
		role: 'aanvrager',
		label: /^(Requester|Aanvrager)$/,
		name: `${RUN_PREFIX} Petra Jansen (Acme Corp)`,
		kvk: '90000011',
	},
	{
		role: 'gemachtigde',
		label: /^(Authorised representative|Gemachtigde)$/,
		name: `${RUN_PREFIX} Dr. K. Bakker`,
		kvk: '90000012',
	},
	{
		role: 'belanghebbende',
		label: /^(Interested party|Belanghebbende)$/,
		name: `${RUN_PREFIX} Buurtvereniging Keizersgracht`,
		kvk: '90000013',
	},
] as const

let api: APIRequestContext
let token = ''
let caseId = ''

/**
 * Link a party to the case through OpenRegister's party route.
 *
 * @param partyUuid The party.
 * @param role      The role code.
 */
async function linkParty(partyUuid: string, role: string): Promise<void> {
	const res = await api.post(
		`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/parties`,
		{
			headers: {
				requesttoken: token,
				'OCS-APIRequest': 'true',
				'Content-Type': 'application/json',
			},
			data: { partyUuid, role },
		},
	)
	expect(res.status(), `link ${role}: ${await res.text()}`).toBe(201)
}

/**
 * Open the case's Parties panel.
 *
 * @param page The page.
 */
async function openParties(page: Page): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const panel = await openCasePanel(page, 'parties')
	await expect(
		panel.locator('[data-testid="cn-object-parties-party"]'),
	).toHaveCount(PARTIES.length, { timeout: 30_000 })
	return panel
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const sm = await seedStateMachine(api, token)
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Bouwvergunning Keizersgracht 100`,
			caseType: sm.caseTypeId,
			status: sm.statusInProgress,
			assignee: ADMIN,
		}),
	)
	for (const party of PARTIES) {
		const partyId = objectId(
			await createObject(api, token, 'kvkCompany', {
				tradeName: party.name,
				kvkNumber: party.kvk,
			}),
		)
		await linkParty(partyId, party.role)
	}
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-08: the participants panel', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-08a-display-participants
	test('each participant is listed under its role label, the handler can be reassigned and a participant added', async ({
		page,
	}) => {
		const panel = await openParties(page)

		// THEN each participant is shown with its role label and name: the
		// party's row sits in the section its role heads, and only there.
		for (const party of PARTIES) {
			const section = panel.locator(
				`[data-testid="cn-object-parties-role"][data-role="${party.role}"]`,
			)
			await expect(section).toHaveCount(1)
			await expect(
				section.locator('.cn-object-parties__role-label'),
			).toHaveText(party.label)
			await expect(
				page.getByRole('region', { name: party.label }),
			).toContainText(party.name)
			const rows = section.locator('[data-testid="cn-object-parties-party"]')
			await expect(rows).toHaveCount(1)
			await expect(rows).toContainText(party.name)
		}

		// AND an Add participant button is displayed, and it opens the form.
		const add = panel.getByRole('button', {
			name: /^(Add party|Betrokkene toevoegen)$/,
		})
		await expect(add).toBeVisible()
		await add.click()
		await expect(
			page.getByRole('dialog', { name: /^(Add party|Betrokkene toevoegen)$/ }),
		).toBeVisible({ timeout: 20_000 })
		await page.keyboard.press('Escape')

		// AND the handler has a reassign action: the Assignee names the
		// handler, and its edit opens the user picker.
		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const cell = page.locator('.cn-object-data-widget__cell').filter({
			has: page.locator('.cn-object-data-widget__label', {
				hasText: /^Assignee$/,
			}),
		})
		await expect(cell).toContainText(ADMIN, PAGE_LOAD)
		await page.getByRole('button', { name: 'Edit Assignee' }).click()
		await expect(cell.getByRole('combobox')).toBeVisible({ timeout: 20_000 })
	})
})
