/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case page shows the fields its case type adds. A case of the Issue case
 * type (package conduction-issues) that holds the tracker values a synced
 * issue carries shows each of them as a row in its case details card, after
 * the standard rows. A case whose case type defines no fields shows only the
 * standard rows.
 *
 * @spec openspec/changes/case-page-type-fields/specs/case-type-packages/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

/** The package's Issue case type (fixed id in its case-type.json). */
const ISSUE_CASE_TYPE = '0be24be1-2157-58fb-9e70-3757dbe32f61'

// 'Core case data' in the full structure profile, 'Case details' in the
// simple profile a fresh instance starts with.
const CASE_DATA_CARD = /^(Core case data|Case details)$/

/** What a synced issue writes into the case's properties, by name. */
const TRACKER_VALUES: Record<string, string> = {
	repository: 'example-org/example-repo',
	issueNummer: '42',
	issueUrl: 'https://github.com/example-org/example-repo/issues/42',
	trackerStatus: 'open',
}

let api: APIRequestContext
let token = ''

/**
 * Open a case page and return its case details card.
 *
 * @param page The page.
 * @param id   The case id.
 * @return The card.
 */
async function caseDataCard(page: Page, id: string): Promise<Locator> {
	await page.goto(`/index.php/apps/dossiq/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByText(CASE_DATA_CARD).first()).toBeVisible({
		timeout: 30_000,
	})
	return page.getByRole('region', { name: CASE_DATA_CARD })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	const installed = await occRun(['dossiq:package:install', 'conduction-issues'])
	expect(installed.code, installed.output).toBe(0)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

// @e2e case-type-packages::a-case-shows-its-case-types-own-fields
test('a case shows its case type\'s own fields after the standard rows', async ({
	page,
}) => {
	test.setTimeout(120_000)
	// The installed definitions of the Issue case type, by name: each answer
	// names the definition it answers, as the case schema asks.
	const definitions = await listObjects(api, 'propertyDefinition', {
		caseType: ISSUE_CASE_TYPE,
	})
	const definitionId = (name: string): string => {
		const found = definitions.find((d) => d.name === name)
		expect(found, `the Issue case type defines ${name}`).toBeTruthy()
		return objectId(found)
	}
	const created = await seedCase(api, token, {
		title: `${RUN_PREFIX} synced issue`,
		caseType: ISSUE_CASE_TYPE,
		properties: Object.entries(TRACKER_VALUES).map(([name, value]) => ({
			propertyDefinition: definitionId(name),
			name,
			value,
		})),
	})
	const card = await caseDataCard(page, objectId(created))

	// The standard rows are there, and the case type's fields follow them.
	await expect(card).toContainText(/Case number|Zaaknummer/)
	for (const value of [
		'example-org/example-repo',
		'42',
		'open',
	]) {
		await expect(card, `the card shows ${value}`).toContainText(value, {
			timeout: 15_000,
		})
	}
	// The labels come from the property definitions, not from free text.
	for (const label of [/Repository|repository/, /Issue nummer|Issuenummer|issueNummer/]) {
		await expect(card.getByText(label)).toHaveCount(1)
	}
	// The tracker URL is shown as its stored value.
	await expect(card).toContainText(TRACKER_VALUES.issueUrl)
})

// @e2e case-type-packages::a-case-type-without-own-fields-shows-nothing-extra
test('a case type without own fields shows only the standard rows', async ({
	page,
}) => {
	test.setTimeout(120_000)
	// A fresh case type, so no package has given it property definitions.
	const caseType = await createObject(api, token, 'caseType', {
		title: `${RUN_PREFIX} type without fields`,
		identifier: `${RUN_PREFIX.toLowerCase()}-type-without-fields`,
		isDraft: false,
	})
	const created = await seedCase(api, token, {
		title: `${RUN_PREFIX} plain case`,
		caseType: objectId(caseType),
	})
	const card = await caseDataCard(page, objectId(created))

	await expect(card).toContainText(/Case number|Zaaknummer/)
	await expect(card).not.toContainText('Details of the')
	await expect(card).not.toContainText(/Repository|Issuenummer/)
})
