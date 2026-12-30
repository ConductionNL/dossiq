/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-SDC-05, in the browser: the case-type editor's Rules tab lists the rules
 * OpenRegister holds for the case schema in the order the engine evaluates
 * them, labels a kind it has never seen with the vocabulary's own words, and
 * lets an administrator try a rule against one case without writing to it.
 *
 * The inventory and the dry run are OpenRegister's (case-types-declare-field-
 * rules.spec.ts asserts them over the API); what is asserted here is what the
 * tab makes of them on screen.
 *
 * Seeded names carry RUN_PREFIX and are removed afterwards.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const ADMIN = process.env.ADMIN_USER ?? 'admin'
const INVENTORY = /\/apps\/openregister\/api\/(v1\/)?schemas\/[^/?]+\/rules(\?|$)/
const VOCABULARY = /\/apps\/openregister\/api\/(v1\/)?rules\/vocabulary(\?|$)/

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'
let caseTypeId = ''
let statusInProgress = ''
let caseId = ''

/**
 * Open the Rules tab of the seeded case type.
 *
 * @param page The page.
 * @return The tab panel.
 */
async function openRulesTab(page: Page): Promise<Locator> {
	await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const more = page.getByRole('tab', { name: /^(More|Meer)$/ })
	await expect(more).toBeVisible({ timeout: 60_000 })
	await more.click()
	await page.getByRole('menuitem', { name: /^(Rules|Regels)\b/ }).click()
	const panel = page.getByRole('tabpanel', { name: /^(Rules|Regels)/ })
	await expect(panel.getByTestId('rules-row').first()).toBeVisible({
		timeout: 60_000,
	})
	return panel
}

/**
 * The inventory OpenRegister answers for the case schema of this case type.
 *
 * @return The rules, in the engine's order.
 */
async function inventory(): Promise<Array<any>> {
	const res = await api.get(
		`/index.php/apps/openregister/api/schemas/case/rules?caseType=${caseTypeId}`,
		{ headers: { requesttoken: token } },
	)
	expect(res.ok(), `inventory -> ${res.status()}`).toBeTruthy()
	return (await res.json()).rules ?? []
}

test.describe('The rules of a case type are listed and tried in the editor', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(240_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: ADMIN,
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)
		structureBefore = await pinMenuStructure(api, token, 'simple')
		const machine = await seedStateMachine(api, token)
		caseTypeId = machine.caseTypeId
		statusInProgress = machine.statusInProgress

		await updateObject(api, token, 'statusType', statusInProgress, {
			fieldRules: [{ rule: 'hidden', field: 'description' }],
		})
		// What publishing asks of every case type (PublicationChecks::REQUIRED_FIELDS).
		await updateObject(api, token, 'caseType', caseTypeId, {
			purpose: 'Een vergunning beoordelen.',
			trigger: 'Aanvraag van een inwoner.',
			subject: 'Vergunning',
			processingDeadline: 'P56D',
			origin: 'aanvragen',
			confidentiality: 'openbaar',
			responsibleUnit: 'Team Vergunningen',
		})
		const published = await api.post(
			`/index.php/apps/dossiq/api/case-types/${caseTypeId}/publish`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: { changeNote: 'rules tab e2e' },
			},
		)
		expect(
			published.ok(),
			`publish -> ${published.status()} ${await published.text()}`,
		).toBeTruthy()

		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} rule trial in the tab`,
			caseType: caseTypeId,
			status: machine.statusReceived,
			description: 'What this case is about.',
		})
		caseId = objectId(seeded)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e status-transition-engine::the-rules-of-the-case-schema-are-listed
	test('the tab lists every rule of the case schema, in the order the engine evaluates them', async ({
		page,
	}) => {
		const rules = await inventory()
		const stateRule = `stateFieldRule:case:${statusInProgress}`
		const at = rules.findIndex((rule) => String(rule.id) === stateRule)
		expect(
			at,
			'the published status rule is in the inventory',
		).toBeGreaterThanOrEqual(0)

		// Each row is tagged with the rule it renders, so the order on screen
		// can be compared with the inventory's by id rather than by title.
		const ids: string[] = []
		await page.route(INVENTORY, async (route) => {
			const res = await route.fetch()
			const body = await res.json()
			for (const rule of body.rules ?? []) {
				ids.push(String(rule.id))
			}
			await route.fulfill({ response: res, json: body })
		})
		const panel = await openRulesTab(page)
		const rows = panel.getByTestId('rules-row')
		await expect(rows).toHaveCount(ids.length)
		expect(ids).toEqual(rules.map((rule) => String(rule.id)))

		// The status rule sits where the engine evaluates it: after every
		// calculation (kind order 1) and at its own index. A tab that sorted
		// its rows by title or kind moves it, and so does one that reversed them.
		const vocabulary = await (
			await api.get('/index.php/apps/openregister/api/rules/vocabulary', {
				headers: { requesttoken: token },
			})
		).json()
		const stateKind = (vocabulary.kinds ?? []).find(
			(entry: any) => entry.kind === 'stateFieldRule',
		)
		expect(
			stateKind?.description,
			'the vocabulary describes the status rule kind',
		).toBeTruthy()
		await expect(rows.nth(at)).toContainText(stateKind.description)
		const titles = await rows.locator('.rules-tab__title').allInnerTexts()
		expect(
			titles.filter((title) => title.trim() === ''),
			'every row has a title',
		).toEqual([])
		// Every status rule row stands exactly where the inventory puts a status rule.
		const lines = await rows.allInnerTexts()
		const onScreen = lines
			.map((line, i) => (line.includes(stateKind.description) ? i : -1))
			.filter((i) => i >= 0)
		const inInventory = rules
			.map((rule, i) => (rule.kind === 'stateFieldRule' ? i : -1))
			.filter((i) => i >= 0)
		expect(onScreen, 'status rules sit where the engine evaluates them').toEqual(
			inInventory,
		)
		const lastCalculation = rules
			.map((rule) => rule.kind)
			.lastIndexOf('calculation')
		expect(lastCalculation).toBeLessThan(at)
	})

	// @e2e status-transition-engine::a-kind-dossiq-has-never-seen-still-renders
	test('a rule of a kind this release predates renders the kind the vocabulary published', async ({
		page,
	}) => {
		const kind = 'quorumCheck'
		const description = 'Counts the members present before a decision is taken.'
		await page.route(VOCABULARY, async (route) => {
			const res = await route.fetch()
			const body = await res.json()
			const kinds = Array.isArray(body.kinds) ? body.kinds : []
			kinds.push({ kind, description, label: 'Quorum check' })
			await route.fulfill({ response: res, json: { ...body, kinds } })
		})
		await page.route(INVENTORY, async (route) => {
			const res = await route.fetch()
			const body = await res.json()
			const rules = Array.isArray(body.rules) ? body.rules : []
			rules.push({
				id: `${kind}:case:e2e`,
				kind,
				key: 'quorum',
				enabled: true,
			})
			await route.fulfill({ response: res, json: { ...body, rules } })
		})

		const panel = await openRulesTab(page)
		const row = panel.getByTestId('rules-row').filter({ hasText: /quorum/i })
		await expect(row).toHaveCount(1)
		await expect(row).toContainText(description)
	})

	// @e2e status-transition-engine::trying-a-rule-says-what-decided
	test('trying a rule against a case shows the verdict and what it read, and writes nothing', async ({
		page,
	}) => {
		const before = await showObject(api, 'case', caseId)
		const panel = await openRulesTab(page)

		await panel
			.getByText(/^(Try a rule against a case|Probeer een regel op een zaak)$/)
			.click()
		const pick = panel.getByTestId('rules-pick')
		await pick.click()
		await page
			.locator('.vs__dropdown-option')
			.filter({ hasText: /statutory|termijn/i })
			.first()
			.click()
		await panel
			.getByLabel(
				/^(Case to try a rule against|Zaak om een regel op te proberen)/,
			)
			.fill(caseId)

		const evaluated = page.waitForResponse((res) =>
			/\/rules\/[^/]+\/evaluate/.test(res.url()),
		)
		await panel.getByTestId('rules-try').click()
		const answer = await evaluated
		expect(answer.ok(), `evaluate -> ${answer.status()}`).toBeTruthy()
		const trace = (await answer.json()).trace ?? {}

		const shown = panel.getByTestId('rules-trace')
		await expect(shown).toBeVisible({ timeout: 30_000 })
		await expect(shown.locator('.rules-tab__verdict')).not.toHaveText('')
		if (trace.operand) {
			await expect(panel.getByTestId('rules-operand')).toContainText(
				String(trace.operand),
			)
		}

		const after = await showObject(api, 'case', caseId)
		expect(after.title).toBe(before.title)
		expect(after.statutoryTerm ?? null).toBe(before.statutoryTerm ?? null)
	})
})
