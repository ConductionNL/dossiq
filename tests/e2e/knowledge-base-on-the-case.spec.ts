/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The work instruction for this kind of case, next to the case.
 *
 * A handler who meets an unusual bezwaar has nowhere to read how this
 * municipality handles it. Collectives is the wiki, its pages live in a
 * Nextcloud team, and that team is what makes visibility per role. dossiq
 * declares which leaves a case carries and which page a case type points at,
 * and stores no article text of its own.
 *
 * 🔴 THE DECLARATION IS ASSERTED AGAINST THE LIVE SCHEMA, NOT THE FILE.
 * `knowledgeBasePage` has to be a declared property of `caseType` or
 * OpenRegister's magic mapper drops the value on the way in: the save answers
 * 200, the field comes back empty, and the page then reads exactly like a
 * case type nobody filled in. Reading the register file would report green on
 * precisely that, so the schema is read back from OpenRegister and the value
 * is written and read back through the API.
 *
 * 🔴 THE TAB IS ABSENT WITHOUT THE APP, AND THAT IS NOT A FAILURE. A leaf
 * whose `requiredApp` is not installed is never registered, so on an instance
 * without Collectives there is no Knowledge tab at all. The first test says
 * which of the two worlds this instance is in, so a later absence is read as
 * the declared behaviour rather than as a broken tab.
 *
 * THE CASE IS ADDRESSED BY ITS RUN PREFIX, NEVER BY POSITION. The Cases index
 * is a shared list on a shared instance and another session's fixtures land in
 * it while this one runs.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	seedCase,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const SCHEMAS = `/index.php/apps/openregister/api/schemas`

/**
 * A page that exists nowhere, so a reader outside the team reads nothing. Written as the
 * page path the work-instruction card takes (team/page), which it opens under Collectives.
 */
const INSTRUCTION_URL = 'handhaving/werkinstructie-bezwaar'

let api: APIRequestContext
let token: string
let caseTypeId = ''
let caseId = ''
let collectivesInstalled = false

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseType = await ensureCaseType(api, token)
	caseTypeId = caseType.id
	const seeded = await seedCase(api, token, {
		title: 'Knowledge base on the case',
		caseType: caseTypeId,
	})
	caseId = objectId(seeded)

	// Whether Collectives is installed, from the capabilities it publishes when enabled. OpenRegister's
	// integration list names Collectives whether or not the app is there, so it cannot answer this.
	const capabilities = await api.get(
		'/ocs/v2.php/cloud/capabilities?format=json',
		{
			headers: { 'OCS-APIRequest': 'true' },
		},
	)
	if (capabilities.ok()) {
		const body = await capabilities.json()
		collectivesInstalled =
			body?.ocs?.data?.capabilities?.collectives !== undefined
	}
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('the case type carries its work instruction', () => {
	// @e2e openspec/specs/case-knowledge-base/spec.md#every-case-of-a-type-shows-its-instruction
	test('the caseType schema on this instance declares knowledgeBasePage', async () => {
		// Read by slug, not found in the first 200 of a list. This instance
		// carries some 390 schemas once the sibling apps are installed, so
		// `caseType` is not in the first page and the list said it was absent.
		const res = await api.get(`${SCHEMAS}/caseType`, {
			headers: { requesttoken: token },
		})
		const caseType = res.ok() ? await res.json() : undefined

		expect(caseType, 'this instance has no caseType schema').toBeTruthy()
		expect(
			(caseType.properties || {}).knowledgeBasePage,
			'the caseType schema does not declare knowledgeBasePage, so every value written to it is dropped in silence and the field reads as one nobody filled',
		).toBeTruthy()
	})

	// @e2e openspec/specs/case-knowledge-base/spec.md#every-case-of-a-type-shows-its-instruction
	test('a work instruction written on the case type comes back from the register', async () => {
		await updateObject(api, token, 'caseType', caseTypeId, {
			knowledgeBasePage: INSTRUCTION_URL,
		})
		const stored = await showObject(api, 'caseType', caseTypeId)
		expect(
			stored.knowledgeBasePage,
			'the work instruction did not survive the write, which is what an undeclared property looks like',
		).toBe(INSTRUCTION_URL)
	})

	// @e2e openspec/specs/case-knowledge-base/spec.md#every-case-of-a-type-shows-its-instruction
	test('the case type page offers the field to the person who authors the type', async ({
		page,
	}) => {
		await page.goto(
			`/apps/${REGISTER}/settings/case-types/${caseTypeId}`,
			PAGE_LOAD,
		)
		await dismissSupportDialog(page)

		// Exact: the data widget also carries a visually hidden 'Edit Work
		// instruction' hint for the field's edit control.
		await expect(
			page.getByText('Work instruction', { exact: true }),
		).toBeVisible()
	})

	// @e2e openspec/specs/case-knowledge-base/spec.md#every-case-of-a-type-shows-its-instruction
	test('every case of the type shows the instruction, with nobody linking it', async ({
		page,
	}) => {
		await updateObject(api, token, 'caseType', caseTypeId, {
			knowledgeBasePage: INSTRUCTION_URL,
		})

		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await openCaseTab(page, /^Knowledge$/)

		// The CASE links nothing. The link below is the case TYPE's, followed
		// one reference by CaseWorkInstructionPanel, which is the whole of
		// REQ-CKB-01 and the half a declared widget could not reach.
		const link = page
			.getByTestId('cn-section-case-work-instruction')
			.getByTestId('cn-facts-link')
		await expect(
			link,
			'the case shows no work instruction although its type names one',
		).toBeVisible()
		await expect(link).toHaveAttribute(
			'href',
			new RegExp(`/apps/collectives/${INSTRUCTION_URL}$`),
		)
	})

	// @e2e openspec/specs/case-knowledge-base/spec.md#a-case-type-without-an-instruction-shows-the-cases-own-links
	test('a case type with no instruction draws no instruction', async ({
		page,
	}) => {
		await updateObject(api, token, 'caseType', caseTypeId, {
			knowledgeBasePage: '',
		})

		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await openCaseTab(page, /^Knowledge$/)

		await expect(
			page
				.getByTestId('cn-section-case-work-instruction')
				.getByTestId('cn-facts-link'),
			'a case type that names no page drew a link anyway, which points a handler at nothing',
		).toHaveCount(0)
	})
})

test.describe('the pages render through the leaf, or the tab is absent', () => {
	// @e2e openspec/specs/case-knowledge-base/spec.md#no-collectives-no-page-list
	test('the Knowledge tab is present exactly when Collectives is', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		// Knowledge folds into the strip's overflow menu (menu-layout.simple.json, `overflow: true`).
		await openCaseTab(page, /^Knowledge$/)

		// 🔴 THE TAB IS NOT THE THING THAT GOES MISSING, and this test used to
		// say it was. Measured 2026-09-20 in the installed 3.4.0:
		// CnTabsWidget.resolvedTabs renders a CnTab for every configured entry
		// that names a widget definition, and CnDetailWidgetHost renders
		// nothing for an integration the registry does not answer rather than
		// removing itself. What actually disappears is the SECTION, heading
		// and all, because the sections widget drops the heading of a section
		// that drew nothing. The tab stays because its other section, the case
		// type's work instruction, is a dossiq surface that needs no
		// Collectives.
		const pages = page.getByText('Pages linked to this case')
		if (collectivesInstalled) {
			await expect(
				pages,
				'Collectives is installed but the linked pages section is not drawn',
			).toBeVisible()
		} else {
			await expect(
				pages,
				'Collectives is not installed, so the linked pages section must be absent rather than empty',
			).toHaveCount(0)
		}
	})

	// @e2e openspec/specs/case-knowledge-base/spec.md#a-handler-outside-the-team-does-not-read-the-page
	test('dossiq shows no page body of its own', async ({ page }) => {
		test.skip(
			!collectivesInstalled,
			'no Collectives on this instance, so there is no leaf to read',
		)

		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await openCaseTab(page, /^Knowledge$/)

		// The case links no page, and the case type's instruction lives in a
		// collective this account is not in. A tab that rendered body text here
		// would be dossiq holding a copy, which is the one thing it must not do.
		const body = await page.locator('.cn-collectives-tab').innerText()
		expect(
			body,
			'the Knowledge tab rendered page content for a page this account cannot open in Collectives',
		).not.toContain('werkinstructie')
	})
})
