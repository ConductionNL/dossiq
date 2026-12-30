/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard's Stuck cases card (widget `stalled-cases`, board
 * DqDashboard "Stilstaande zaken"): an open case nobody worked on for a week
 * shows with its days of inactivity, a case worked on recently does not, the
 * longest-idle case comes first, a row opens the case, and a reader with
 * nothing stalled reads the empty text instead of an empty box.
 *
 * Inactivity is `lastActivityAt`, not `@self.updated` (the schema says why:
 * every system save moves the latter). CaseCreationActivityStampListener only
 * stamps it when the create leaves it out, so this run seeds it directly, far
 * enough in the past that no case on a CI-seeded instance is idler: the card
 * shows the five idlest, oldest first.
 *
 * The empty state is read by an account this spec provisions, which owns no
 * case and so has nothing stalled whatever the instance holds.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-v1-003-signalering-stalled-cases-widget-v1
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	captureStorageState,
	ensureUser,
	provisioningContext,
	storageStatePath,
} from './helpers/auth.ts'
import {
	cleanupRunObjects,
	createObject,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = `/apps/${REGISTER}/dashboard`
const DAY = 86_400_000

/** The seeded cases and how many days ago someone last worked on them. */
const CASES = {
	idlest: { title: `${RUN_PREFIX} Melding overlast`, idleDays: 400 },
	idle: { title: `${RUN_PREFIX} Klacht afval`, idleDays: 380 },
	recent: { title: `${RUN_PREFIX} Bezwaar omgevingsvergunning`, idleDays: 3 },
}

const EMPTY_USER = process.env.DOSSIQ_E2E_STALLED_USER ?? 'e2e-stalled-empty'
const EMPTY_PASSWORD = process.env.DOSSIQ_E2E_STALLED_PASSWORD ?? 'e2eStalled!2026'
const EMPTY_STATE = storageStatePath(EMPTY_USER)

let api: APIRequestContext
let token: string
let idlestId: string

/**
 * The Stuck cases card.
 *
 * @param page The page.
 * @return The grid item.
 */
function stalledCard(page: Page): Locator {
	return page.locator('.grid-stack-item').filter({
		has: page.getByText(/^(Stuck cases|Vastgelopen zaken|Stilstaande zaken)$/),
	})
}

/**
 * Open the Dashboard and wait for the Stuck cases card to have content.
 *
 * @param page The page.
 * @return The card.
 */
async function openStalled(page: Page): Promise<Locator> {
	await page.goto(DASHBOARD_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	const card = stalledCard(page)
	await expect(card).toHaveCount(1, { timeout: 30_000 })
	return card
}

test.describe('the Stuck cases card on the Dashboard', () => {
	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(180_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const caseType = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Stilstand`,
			identifier: `${RUN_PREFIX.toLowerCase()}-stilstand`,
			description: 'Case type seeded by the stalled cases e2e spec.',
			isDraft: false,
		})
		const caseTypeId = objectId(caseType)
		const status = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Open`,
			caseType: caseTypeId,
			order: 1,
			isFinal: false,
			description: 'Starting status seeded by the stalled cases e2e spec.',
		})
		await updateObject(api, token, 'caseType', caseTypeId, {
			initialStatus: objectId(status),
		})

		for (const [key, seed] of Object.entries(CASES)) {
			const stamp = new Date(Date.now() - seed.idleDays * DAY).toISOString()
			const created = await seedCase(api, token, {
				title: seed.title,
				caseType: caseTypeId,
				startDate: stamp.slice(0, 10),
				lastActivityAt: stamp,
			})
			if (key === 'idlest') {
				idlestId = objectId(created)
			}
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-003a-stalled-cases-identified-by-inactivity
	test('an idle case shows with its days inactive, a recent one does not, idlest first', async ({
		page,
	}) => {
		const card = await openStalled(page)
		const idlest = card.getByRole('row').filter({ hasText: CASES.idlest.title })
		await expect(idlest).toBeVisible({ timeout: 30_000 })
		const days = Number(
			((await idlest.innerText()).match(/(\d+)\s+(days|dagen)/) ?? [])[1],
		)
		expect(
			Math.abs(days - CASES.idlest.idleDays),
			`days inactive read ${days}`,
		).toBeLessThanOrEqual(1)

		await expect(
			card.getByRole('row').filter({ hasText: CASES.idle.title }),
		).toBeVisible()
		await expect(
			card.getByRole('row').filter({ hasText: CASES.recent.title }),
		).toHaveCount(0)

		const titles = await card.getByRole('row').allInnerTexts()
		const first = titles.findIndex((text) => text.includes(CASES.idlest.title))
		const second = titles.findIndex((text) => text.includes(CASES.idle.title))
		expect(first, `rows: ${titles.join(' | ')}`).toBeLessThan(second)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-003b-click-stalled-case-navigates-to-detail
	test('a stalled row opens the case', async ({ page }) => {
		const card = await openStalled(page)
		await card.getByRole('row').filter({ hasText: CASES.idlest.title }).click()
		await expect(page).toHaveURL(new RegExp(`/cases/${idlestId}`), {
			timeout: 30_000,
		})
		await expect(page.getByText(CASES.idlest.title).first()).toBeVisible({
			timeout: 30_000,
		})
	})

	test.describe('for a reader with nothing stalled', () => {
		test.use({ storageState: EMPTY_STATE })

		test.beforeAll(async ({ playwright, browser, baseURL }) => {
			const provisioning = await provisioningContext(
				playwright,
				String(baseURL),
			)
			try {
				await ensureUser(provisioning, '', EMPTY_USER, EMPTY_PASSWORD)
			} finally {
				await provisioning.dispose()
			}
			await captureStorageState(browser, {
				baseURL: String(baseURL),
				user: EMPTY_USER,
				password: EMPTY_PASSWORD,
				statePath: EMPTY_STATE,
			})
		})

		// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-003c-no-stalled-cases
		test('the card says every case is active instead of an empty box', async ({
			page,
		}) => {
			const card = await openStalled(page)
			await expect(card).toContainText(/All cases active|Alle zaken actief/, {
				timeout: 30_000,
			})
			await expect(
				card.getByRole('row').filter({ hasText: CASES.idlest.title }),
			).toHaveCount(0)
		})
	})
})
