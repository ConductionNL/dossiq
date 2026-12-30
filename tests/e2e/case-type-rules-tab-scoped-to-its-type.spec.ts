/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Rules tab of a case type lists that type's own rules and the case
 * schema's calculations, and none of another case type's rules (case-types
 * "The rule inventory can be asked for one case type's rules", scenario
 * "Two case types").
 *
 * Two run case types each declare a rule with a task title of its own and are
 * published, so both rules are projected onto the one case schema. The Rules
 * tab of the first asks OpenRegister's inventory for its own case type
 * (`?scope[caseType]=<id>`), lists its rule, the schema-wide calculated fields, and
 * nothing of the second type's rule.
 *
 * Hermetic: both case types and their state machines carry the run prefix and
 * are removed afterwards; the menu structure is restored.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	RUN_PREFIX,
	seedStateMachine,
	updateObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const TASK_A = `${RUN_PREFIX} Toets door constructeur`
const TASK_B = `${RUN_PREFIX} Controleer de parkeerplaats`

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'

/**
 * Give a case type what publishing asks, one rule that adds a task, and publish it.
 *
 * @param caseTypeId The case type.
 * @param ruleId     The rule's id.
 * @param task       The title of the task the rule adds.
 */
async function publishWithRule(
	caseTypeId: string,
	ruleId: string,
	task: string,
): Promise<void> {
	await updateObject(api, token, 'caseType', caseTypeId, {
		purpose: 'Een aanvraag beoordelen.',
		trigger: 'Aanvraag van een inwoner.',
		subject: 'Aanvraag',
		processingDeadline: 'P56D',
		origin: 'aanvragen',
		confidentiality: 'openbaar',
		responsibleUnit: 'Team Vergunningen',
		rules: [
			{
				id: ruleId,
				enabled: true,
				when: { event: 'saved' },
				conditions: [{ kind: 'fieldPresent', field: 'description' }],
				actions: [{ action: 'addTask', title: task }],
			},
		],
	})
	const published = await api.post(
		`/index.php/apps/dossiq/api/case-types/${caseTypeId}/publish`,
		{
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { changeNote: 'rules tab scope e2e' },
		},
	)
	expect(
		published.ok(),
		`publish ${caseTypeId} -> ${published.status()} ${await published.text()}`,
	).toBeTruthy()
}

/**
 * Open a case type's page on its Rules tab.
 *
 * @param page       The page.
 * @param caseTypeId The case type.
 * @return The caseType parameter of every inventory request the page made.
 */
async function openRulesTab(page: Page, caseTypeId: string): Promise<string[]> {
	const asked: string[] = []
	page.on('request', (request) => {
		// OpenRegister's rule inventory, at /api/schemas and, from nextcloud-vue 2.248, /api/v1/schemas.
		if (
			/\/apps\/openregister\/api\/(v1\/)?schemas\/[^/]+\/rules(\?|$)/.test(
				request.url(),
			)
		) {
			asked.push(
				new URL(request.url()).searchParams.get('scope[caseType]') ?? '',
			)
		}
	})
	await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	// The Overview carries a summary of the rules; the full tab sits under More.
	const more = page.getByRole('tab', { name: /^(More|Meer)$/i })
	await expect(more).toBeVisible({ timeout: 30_000 })
	await more.click()
	await page.getByRole('menuitem', { name: /^(Rules|Regels)\b/i }).click()
	await expect
		.poll(() => asked.length, {
			timeout: 60_000,
			message: 'the tab reads the rule inventory',
		})
		.toBeGreaterThan(0)
	page.removeAllListeners('request')
	return asked
}

test.describe("The Rules tab lists its own case type's rules", () => {
	test.describe.configure({ mode: 'serial' })

	let typeA = ''
	let typeB = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: process.env.ADMIN_USER ?? 'admin',
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)
		structureBefore = await pinMenuStructure(api, token, 'simple')
		typeA = (await seedStateMachine(api, token)).caseTypeId
		typeB = (await seedStateMachine(api, token)).caseTypeId
		await publishWithRule(typeA, 'constructeur', TASK_A)
		await publishWithRule(typeB, 'parkeerplaats', TASK_B)
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::two-case-types
	test("each type's Rules tab asks for its own rules, lists them with the calculations, and none of the other type's", async ({
		page,
	}) => {
		test.setTimeout(180_000)

		for (const [own, ownTask, otherTask] of [
			[typeA, TASK_A, TASK_B],
			[typeB, TASK_B, TASK_A],
		]) {
			const asked = await openRulesTab(page, own)
			expect(asked, 'every inventory read asks for this case type').toEqual(
				asked.map(() => own),
			)

			// The Overview's summary card keeps its own (hidden) copy of the list; read the tab's.
			const rules = page
				.getByTestId('case-rules-list')
				.filter({ visible: true })
			await expect(rules).toBeVisible({ timeout: 30_000 })
			await expect(rules.getByTestId('case-rule-row')).toHaveCount(1)
			await expect(rules.getByTestId('case-rule-row')).toContainText(ownTask)
			await expect(rules.getByTestId('case-rule-pill')).toHaveText(
				/^(On|Aan)$/,
			)

			// The schema-wide calculations stand beside the type's own rule.
			const inventory = page
				.getByTestId('rules-list')
				.filter({ visible: true })
			await expect(inventory).toBeVisible({ timeout: 30_000 })
			await expect(
				inventory
					.getByTestId('rules-pill')
					.filter({ hasText: /^(Calculated|Berekend)$/ })
					.first(),
			).toBeVisible()

			// Nothing of the other case type's rule, in either list.
			await expect(page.getByText(otherTask)).toHaveCount(0)
		}
	})
})
