/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case page's "What now?" card keeps a case type's own texts
 * (case-page, "A case type keeps its own What now? texts"), on the default
 * case layout: a case type of this spec's own that declares `nextStep` for
 * its review stage shows that text on its case, while a case type without
 * it, on the same stage, still shows the page's "What now? Decide". The
 * Bezwaar case type does not declare one today, so the wording comes from a
 * throwaway case type and the scenario is proven on the mechanism the
 * requirement names (nextStep.stagesFrom).
 *
 * The What now? card is drawn by the simple structure profile (a fresh
 * install's own, menu-layout.simple.json); the full one draws none. The
 * suite's baseline is full, so the spec pins simple and puts the instance's
 * own profile back afterwards.
 *
 * NOT HERE: "An objection after the committee's advice". On a fresh
 * instance with the bezwaar-beroep package an objection cannot be moved
 * off Ontvangen (7 Dec 2026): the transitions endpoint offers a move whose
 * id the case's OpenRegister lifecycle then refuses as not declared, and
 * the free-form move refuses the package's status as unknown to the
 * lifecycle. The test goes in once the package's case can walk its edges.
 *
 * @spec openspec/specs/case-page/spec.md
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
	seedCase,
	seedLinearLifecycle,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`

/** The page's own text for the review stage (menu-layout nextStep.stages.review). */
const PAGE_REVIEW = 'What now? Decide'

/** The throwaway case type's own text for the review stage. */
const OWN_REVIEW = 'What now? Weigh the objection against the advice'

let api: APIRequestContext
let token = ''
let ownWordingId = ''
let pageWordingId = ''
let menuBefore: 'full' | 'simple' = 'full'

/**
 * The What now? card, by its title.
 *
 * @param page  The page.
 * @param title The card's title.
 * @return The card's region.
 */
function whatNow(page: Page, title: string) {
	return page.getByRole('region', { name: title, exact: true })
}

/**
 * A case type of this spec's own with an intake and a review status.
 *
 * @param label    A label after the run prefix.
 * @param nextStep The case type's own What now? texts, or none.
 * @return The case type id and its review status id.
 */
async function reviewCaseType(
	label: string,
	nextStep?: object,
): Promise<{ type: string; review: string }> {
	const type = objectId(
		await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} ${label}`,
			identifier: `${RUN_PREFIX.toLowerCase()}-${label.toLowerCase().replace(/[^a-z]+/g, '-')}`,
			description: 'Throwaway case type for the What now? review stage e2e.',
			isDraft: false,
			...(nextStep ? { nextStep } : {}),
		}),
	)
	const intake = objectId(
		await createObject(api, token, 'statusType', {
			name: 'Ontvangen',
			caseType: type,
			order: 1,
			isFinal: false,
			role: 'intake',
		}),
	)
	const review = objectId(
		await createObject(api, token, 'statusType', {
			name: 'Advies uitgebracht',
			caseType: type,
			order: 2,
			isFinal: false,
			role: 'review',
		}),
	)
	await seedLinearLifecycle(api, token, type, [intake, review])
	return { type, review }
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	menuBefore = await pinMenuStructure(api, token, 'simple')

	// The case type's own wording, and a permit-like type without it.
	const own = await reviewCaseType('Bezwaar eigen tekst', {
		stages: {
			review: {
				title: OWN_REVIEW,
				checklist: [{ label: 'Read the committee advice' }],
				after: 'Then: the decision on the objection',
			},
		},
	})
	const plain = await reviewCaseType('Vergunning paginatekst')
	ownWordingId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Bezwaar met eigen tekst`,
			caseType: own.type,
			assignee: 'admin',
			status: own.review,
		}),
	)
	pageWordingId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Vergunning met paginatekst`,
			caseType: plain.type,
			assignee: 'admin',
			status: plain.review,
		}),
	)
})

test.afterAll(async () => {
	await saveMenuStructure(api, token, menuBefore)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('the What now? card on the review stage', () => {
	test.setTimeout(180_000)

	// @e2e case-page::an-objection-with-its-own-wording
	test('a case type with its own wording shows it, another keeps the page text', async ({
		page,
	}) => {
		await page.goto(`${APP_URL}cases/${ownWordingId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const own = whatNow(page, OWN_REVIEW)
		await expect(own).toBeVisible({ timeout: 60_000 })
		await expect(own).toContainText('Read the committee advice')
		await expect(own).toContainText('Then: the decision on the objection')
		await expect(whatNow(page, PAGE_REVIEW)).toHaveCount(0)

		await page.goto(`${APP_URL}cases/${pageWordingId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(whatNow(page, PAGE_REVIEW)).toBeVisible({ timeout: 60_000 })
		await expect(whatNow(page, OWN_REVIEW)).toHaveCount(0)
	})
})
