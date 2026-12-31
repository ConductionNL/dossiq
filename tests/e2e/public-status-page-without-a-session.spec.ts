/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The public status page opens without a session (case-management, REQ-CM-84).
 *
 * `citizen-status-labels.spec.ts` reads the access link over HTTP, with no
 * session. It never opens the PAGE: a browser with no cookies that navigates to
 * `/apps/dossiq/public/status/{anchor}`. That is what a citizen does with the
 * link in their mail, and it crosses three things the HTTP read does not:
 *
 *   1. the manifest declares the route public (`config.mode: "public"`), so
 *      OpenRegister's AppHost serves the dossiq page instead of the login;
 *   2. `PublicStatusPage` resolves the anchor through the access-link surface
 *      first (`utils/publicStatusSource.js`), with no session to lean on;
 *   3. the status it shows is the label materialised on the case.
 *
 * Break any one and the citizen lands on a login form, or on "Status
 * unavailable", while every unit test stays green.
 *
 * The other half of the requirement is the boundary: a public route is one
 * declared route, not a prefix. A visitor with no session who opens any other
 * address under `/public/` is sent to the login page.
 */

import type { APIRequestContext, Browser } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedLinearLifecycle,
} from './helpers/fixtures.ts'

/** dossiq's own share surface, where a link is minted. */
const SHARES = '/index.php/apps/dossiq/api/shares'

/** Everything done to a link that already exists. */
const LINKS = '/index.php/apps/dossiq/api/access-links'

/** What the applicant is meant to read for the case's status. */
const LABEL = 'Wij beoordelen uw aanvraag'

/** The case title the citizen recognises their case by. */
const CASE_TITLE = `${RUN_PREFIX} Publieke statuspagina dakkapel`

let api: APIRequestContext
let token = ''
let caseId = ''
const links: Array<{ linkId: string; caseId: string }> = []

/**
 * A browser context with no cookies and no stored session: a citizen's browser.
 *
 * `browser.newContext()` alone inherits `use.storageState` from
 * playwright.config.ts, which is the admin's captured session. Passing an empty
 * state is what makes this context a stranger.
 *
 * @param browser The test's browser.
 * @param baseURL The instance under test.
 * @return A fresh context nobody is signed in to.
 */
async function citizenContext(browser: Browser, baseURL: string) {
	return browser.newContext({
		baseURL,
		storageState: { cookies: [], origins: [] },
	})
}

/**
 * Mint a share link for the case and return the anchor a holder opens.
 *
 * @param id The case to publish.
 * @return The link's anchor, the last path segment of its URL.
 */
async function mintLink(id: string): Promise<string> {
	const minted = await api.post(SHARES, {
		headers: { requesttoken: token },
		data: {
			caseId: id,
			shareType: 'link',
			label: `${RUN_PREFIX} volg uw zaak`,
			capabilities: ['read'],
		},
	})
	expect(minted.status(), await minted.text()).toBe(200)

	const body = await minted.json()
	expect(
		body.url,
		'a share with no address is a share nobody can use',
	).toBeTruthy()

	const linkId = String(body?.share?.accessLinkId ?? '')
	if (linkId !== '') {
		links.push({ linkId, caseId: id })
	}
	return (
		String(body.url)
			.split('/')
			.filter((part) => part !== '')
			.pop() ?? ''
	)
}

test.describe('The public status page opens without a session', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		test.setTimeout(180_000)
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		const caseType = objectId(
			await createObject(api, token, 'caseType', {
				title: `${RUN_PREFIX} Publieke statuspagina`,
				identifier: `${RUN_PREFIX.toLowerCase()}-psp`,
				description:
					'Throwaway caseType for public-status-page-without-a-session.',
				isDraft: false,
			}),
		)
		const status = objectId(
			await createObject(api, token, 'statusType', {
				name: `${RUN_PREFIX} In behandeling`,
				caseType,
				order: 1,
				isFinal: false,
				description: 'Interne omschrijving voor de behandelaar.',
				publicLabel: LABEL,
			}),
		)
		await seedLinearLifecycle(api, token, caseType, [status])

		caseId = objectId(
			await seedCase(api, token, {
				title: CASE_TITLE,
				caseType,
				status,
			}),
		)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		// Links first: revoking one needs its case to still be readable.
		for (const link of links) {
			await api
				.delete(
					`${LINKS}/${link.linkId}?caseId=${encodeURIComponent(link.caseId)}`,
					{
						headers: { requesttoken: token },
					},
				)
				.catch(() => undefined)
		}
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-management::a-citizen-with-a-link-and-no-account-reads-the-status
	test('a citizen with a link and no account reads the status', async ({
		browser,
		baseURL,
	}) => {
		const anchor = await mintLink(caseId)
		expect(anchor, 'the link URL should end in an anchor').not.toBe('')

		const citizen = await citizenContext(browser, String(baseURL))
		try {
			const page = await citizen.newPage()
			const linkRead = page.waitForResponse((response) =>
				response.url().includes(`/api/public/links/${anchor}`),
			)
			// A failure below closes the page; do not leave this waiter unhandled.
			linkRead.catch(() => undefined)
			await page.goto(`/index.php/apps/dossiq/public/status/${anchor}`)

			// The dossiq page, not the login: the URL stays put and no
			// password field is offered.
			await expect(page).toHaveURL(new RegExp(`/public/status/${anchor}$`))
			await expect(page.locator('input[type="password"]')).toHaveCount(0)

			// Read through the access link, the first source the page tries.
			expect(
				(await linkRead).status(),
				'the access link read should answer',
			).toBe(200)

			await expect(
				page.getByRole('heading', { level: 1, name: CASE_TITLE }),
			).toBeVisible({
				timeout: 30_000,
			})
			await expect(page.getByTestId('public-status-value')).toHaveText(LABEL)
			await expect(page.getByText('Status unavailable')).toHaveCount(0)
		} finally {
			await citizen.close()
		}
	})

	// @e2e case-management::other-pages-keep-the-login
	test('any other public address sends a visitor with no session to the login', async ({
		browser,
		baseURL,
	}) => {
		const visitor = await citizenContext(browser, String(baseURL))
		try {
			const page = await visitor.newPage()
			await page.goto('/index.php/apps/dossiq/public/anything-else')

			await expect(page).toHaveURL(/\/login(\?|$)/, { timeout: 30_000 })
			await expect(page.locator('input[type="password"]')).toBeVisible()
			await expect(page.getByTestId('public-status-value')).toHaveCount(0)
		} finally {
			await visitor.close()
		}
	})
})
